<?php

namespace Tests\Feature\PatientServices;

use App\Models\PatientMessage;
use App\Services\PatientExtras\VoiceMessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\Support\M10Fixtures;
use Tests\TestCase;

class VoiceMessageTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function wav(int $samples = 800): string
    {
        $data = str_repeat("\0\0", $samples);

        return 'RIFF'.pack('V', 36 + strlen($data)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', strlen($data)).$data;
    }

    private function upload(array $w, ?UploadedFile $file = null, array $over = [])
    {
        return $this->asPatient($w['patient'])->post(route('patient.voice.store'), $over + ['appointment_id' => $w['appt']->id, 'duration' => 12,
            'audio' => $file ?? UploadedFile::fake()->createWithContent('note.wav', $this->wav())]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_a_valid_recording_is_stored_privately_with_safe_metadata_and_the_doctor_is_told(): void
    {
        $w = M10Fixtures::world();
        $this->upload($w, UploadedFile::fake()->createWithContent('../../evil name.WAV', $this->wav()))->assertRedirect(route('patient.voice.index'));

        $m = PatientMessage::firstOrFail();
        $this->assertSame('audio', $m->message_type);
        $this->assertSame(12, $m->audio_duration_seconds);
        $this->assertMatchesRegularExpression('#^voice/'.$w['patient']->id.'/[0-9a-f-]{36}\.wav$#', $m->audio_path, 'server-generated name, client name ignored');
        Storage::disk('local')->assertExists($m->audio_path);
        $this->assertFalse(Storage::disk('public')->exists($m->audio_path));
        $this->assertDatabaseHas('audit_logs', ['action' => 'VOICE_MESSAGE_UPLOADED']);
        $this->assertDatabaseHas('notifications', ['user_id' => $w['doctor']->user_id, 'type' => 'voice_message']);
    }

    public function test_invalid_uploads_are_rejected_by_content_size_duration_and_appointment(): void
    {
        $w = M10Fixtures::world();
        $r = $this->upload($w, UploadedFile::fake()->createWithContent('a.wav', "<?php echo 'x';"));
        $this->assertTrue($r->getSession()->has('errors'), 'status '.$r->getStatusCode().' loc '.$r->headers->get('Location'));
        $r->assertSessionHasErrors('audio');
        $this->upload($w, UploadedFile::fake()->createWithContent('a.mp3', 'just text pretending to be audio'))->assertSessionHasErrors('audio');
        $this->upload($w, UploadedFile::fake()->createWithContent('a.wav', ''))->assertSessionHasErrors('audio');
        config(['clinicconnect.patient_extras.voice_max_bytes' => 1000]);
        $this->upload($w, UploadedFile::fake()->createWithContent('a.wav', $this->wav(2000)))->assertSessionHasErrors('audio');
        config(['clinicconnect.patient_extras.voice_max_bytes' => 5 * 1024 * 1024]);
        $r = $this->upload($w, null, ['duration' => 0]); $this->assertTrue($r->getSession()->has('errors'), 'duration0 '.$r->getStatusCode());
        $this->upload($w, null, ['duration' => 301])->assertSessionHasErrors('audio');
        $this->upload($w, null, ['appointment_id' => M10Fixtures::world()['appt']->id])->assertNotFound();
        $this->assertDatabaseCount('patient_messages', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_only_the_owner_and_the_appointments_doctor_in_that_clinic_can_play_it(): void
    {
        $w = M10Fixtures::world();
        $this->upload($w);
        $m = PatientMessage::firstOrFail();
        $url = route('voice.stream', $m);

        $r = $this->asPatient($w['patient'])->get($url)->assertOk();
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->asDoctor($w['doctor'], $w['clinic'])->get($url)->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'VOICE_MESSAGE_PLAYED']);

        $this->asPatient(Fixtures::patient())->get($url)->assertNotFound();
        $this->asDoctor(Fixtures::doctor($w['clinic']), $w['clinic'])->get($url)->assertNotFound();           // a colleague
        $this->assertNotSame(200, $this->asDoctor($w['doctor'], Fixtures::clinic())->get($url)->getStatusCode());   // right doctor, wrong clinic session
        $this->asReceptionist(Fixtures::receptionist($w['clinic']))->get($url)->assertNotFound();
        $this->asPatient($w['patient'])->get(route('voice.stream', 999999))->assertNotFound();
    }

    public function test_guests_cannot_stream(): void
    {
        $w = M10Fixtures::world();
        $this->upload($w);
        $this->freshRequest(true);
        $this->app['auth']->forgetGuards();
        $this->get(route('voice.stream', PatientMessage::firstOrFail()))->assertRedirect();
    }

    public function test_only_the_sender_can_delete_and_deletion_removes_the_file(): void
    {
        $w = M10Fixtures::world();
        $this->upload($w);
        $m = PatientMessage::firstOrFail();
        $path = $m->audio_path;

        $this->asPatient(Fixtures::patient())->delete(route('patient.voice.destroy', $m))->assertForbidden();
        $this->asDoctor($w['doctor'], $w['clinic'])->delete(route('patient.voice.destroy', $m))->assertForbidden();
        Storage::disk('local')->assertExists($path);

        $this->asPatient($w['patient'])->delete(route('patient.voice.destroy', $m))->assertRedirect();
        Storage::disk('local')->assertMissing($path);
        $this->assertNotNull($m->refresh()->audio_deleted_at);
        $this->assertNull($m->audio_path);
        $this->asPatient($w['patient'])->get(route('voice.stream', $m))->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'VOICE_MESSAGE_DELETED']);
    }

    public function test_retention_prunes_old_recordings_only(): void
    {
        $w = M10Fixtures::world();
        $this->upload($w);
        $this->upload($w);
        [$old, $new] = [PatientMessage::orderBy('id')->first(), PatientMessage::orderByDesc('id')->first()];
        $old->forceFill(['created_at' => now()->subDays(400)])->save();

        $this->assertSame(1, app(VoiceMessageService::class)->prune());
        Storage::disk('local')->assertExists($new->audio_path);
        $this->assertNotNull($old->refresh()->audio_deleted_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'VOICE_MESSAGE_RETENTION_DELETED']);
    }

    public function test_pages_render_and_offer_an_upload_fallback_and_privacy_notice(): void
    {
        $w = M10Fixtures::world();
        $this->upload($w);
        $this->asPatient($w['patient'])->get(route('patient.voice.index'))->assertOk()->assertSee('Start recording')->assertSee('name="audio"', false)->assertSee('not transcribed');
        $this->asDoctor($w['doctor'], $w['clinic'])->get(route('doctor.voice.index'))->assertOk()->assertSee($w['patient']->full_name);
        $this->asDoctor(Fixtures::doctor($w['clinic']), $w['clinic'])->get(route('doctor.voice.index'))->assertOk()->assertDontSee($w['patient']->full_name);
    }
}

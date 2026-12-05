<?php

namespace Tests\Feature\Integrations;

use App\Mail\IdRecoveryMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ActsAsRoles;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Milestone 11 internationalization (Tier 1: layout/nav, auth, errors, dashboards, validation, new M11 screens). */
class LocaleTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    /** Groups whose keys must exist in all three locales. */
    private const TIER1 = ['nav', 'common', 'auth', 'dashboard', 'errors', 'home', 'clinics', 'account', 'mail', 'recovery', 'video', 'pwa'];

    private function lines(string $loc, string $group): array
    {
        return require base_path("lang/$loc/$group.php");
    }

    public function test_every_tier1_key_exists_in_en_hi_and_gu_with_matching_placeholders_and_no_blanks(): void
    {
        foreach (self::TIER1 as $g) {
            $en = $this->lines('en', $g);
            foreach (['hi', 'gu'] as $loc) {
                $tr = $this->lines($loc, $g);
                $this->assertSame([], array_diff(array_keys($en), array_keys($tr)), "$loc/$g is missing keys");
                $this->assertSame([], array_diff(array_keys($tr), array_keys($en)), "$loc/$g has keys unknown to en");
                foreach ($en as $k => $v) {
                    $this->assertNotSame('', trim($tr[$k]), "$loc/$g.$k is blank");
                    preg_match_all('/:[a-z_]+/', $v, $a);
                    preg_match_all('/:[a-z_]+/', $tr[$k], $b);
                    $this->assertEqualsCanonicalizing($a[0], $b[0], "$loc/$g.$k placeholders differ");
                    if ($k !== 'failed') {
                        // a translated string should not just be the English one (except brand/acronym-only values)
                        if (preg_match('/[A-Za-z]{4,}/', preg_replace('/:[a-z_]+|ClinicConnect|SOS|OTP|ID/', '', $v))) {
                            $this->assertNotSame($v, $tr[$k], "$loc/$g.$k is still English");
                        }
                    }
                }
            }
        }
    }

    public function test_validation_translations_are_a_subset_of_en_and_hi_gu_use_their_own_script(): void
    {
        $en = $this->lines('en', 'validation');
        foreach (['hi' => '/\p{Devanagari}/u', 'gu' => '/\p{Gujarati}/u'] as $loc => $script) {
            $tr = $this->lines($loc, 'validation');
            foreach ($tr as $k => $v) {
                $this->assertArrayHasKey($k, $en, "$loc validation key $k unknown");
            }
            $this->assertSame(1, preg_match($script, $tr['required']));
        }
    }

    public function test_guest_can_choose_a_language_and_it_is_applied(): void
    {
        $this->post(route('locale.update'), ['locale' => 'hi'])->assertRedirect();
        $this->get(route('login.show', 'patient'))->assertOk()->assertSee('<html lang="hi"', false);
        $this->post(route('locale.update'), ['locale' => 'gu'])->assertRedirect();
        $this->get(route('login.show', 'patient'))->assertSee('<html lang="gu"', false);
        $this->post(route('locale.update'), ['locale' => 'en']);
        $this->get(route('login.show', 'patient'))->assertSee('<html lang="en"', false);
    }

    public function test_unsupported_and_malformed_locales_are_rejected_and_nothing_changes(): void
    {
        foreach (['fr', 'HI', '../etc', '', 'en-IN', 'hi;gu'] as $bad) {
            $this->post(route('locale.update'), ['locale' => $bad])->assertSessionHasErrors('locale');
        }
        $this->post(route('locale.update'), ['locale' => ['hi']])->assertSessionHasErrors('locale');
        $this->post(route('locale.update'), [])->assertSessionHasErrors('locale');
        $this->get(route('login.show', 'patient'))->assertSee('<html lang="en"', false);
    }

    public function test_a_tampered_session_value_falls_back_to_english(): void
    {
        $this->withSession(['locale' => 'xx'])->get(route('login.show', 'patient'))->assertSee('<html lang="en"', false);
    }

    public function test_signed_in_users_preference_is_saved_and_wins_over_the_session(): void
    {
        $p = Fixtures::patient();
        $this->asPatient($p)->post(route('locale.update'), ['locale' => 'gu'])->assertRedirect();
        $this->assertSame('gu', $p->user->fresh()->preferred_language);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $p->user_id, 'action' => 'LANGUAGE_CHANGED']);

        // a different session value must not override the stored preference
        $this->asPatient($p->refresh())->withSession(['locale' => 'hi'])->get(route('dashboard'))->assertRedirect();
        $this->asPatient($p)->withSession(['locale' => 'hi'])->get(route('patient.dashboard'))->assertOk()->assertSee('<html lang="gu"', false)->assertSee('દર્દી ડેશબોર્ડ');
    }

    public function test_preference_persists_across_a_new_login_session(): void
    {
        $p = Fixtures::patient(['preferred_language' => 'hi']);
        $this->asPatient($p)->get(route('patient.dashboard'))->assertSee('<html lang="hi"', false)->assertSee('मरीज़ डैशबोर्ड');
    }

    public function test_locale_endpoint_reports_supported_languages(): void
    {
        $this->get(route('locale.show'))->assertOk()->assertJsonPath('locale', 'en')->assertJsonPath('supported.gu', 'ગુજરાતી');
    }

    public function test_locale_change_is_rate_limited(): void
    {
        $last = null;
        for ($i = 0; $i < 32; $i++) {
            $last = $this->post(route('locale.update'), ['locale' => 'hi'])->getStatusCode();
        }
        $this->assertSame(429, $last);
    }

    public function test_missing_translations_fall_back_to_english_never_to_a_raw_key_for_existing_strings(): void
    {
        app()->setLocale('hi');
        $this->assertSame('The :attribute field must be an array of at most 3 items', __('The :attribute field must be an array of at most 3 items'));
        // hi/gu validation is deliberately partial: an untranslated rule uses the English text from lang/en
        $en = $this->lines('en', 'validation');
        $this->assertArrayNotHasKey('alpha_dash', $this->lines('hi', 'validation'));
        $this->assertSame($en['alpha_dash'], __('validation.alpha_dash'));
        $this->assertSame('does.not.exist', __('does.not.exist'));
    }

    public function test_validation_errors_are_shown_in_the_chosen_language_and_rules_do_not_change(): void
    {
        foreach (['en', 'hi', 'gu'] as $loc) {
            $this->freshRequest(true);
            $this->withSession(['locale' => $loc]);
            $r = $this->post(route('recovery.send', 'doctor'), ['email' => 'not-an-email']);
            $r->assertSessionHasErrors('email');   // same rule, same outcome in every language
            $msg = session('errors')->first('email');
            if ($loc === 'hi') {
                $this->assertMatchesRegularExpression('/\p{Devanagari}/u', $msg);
            }
            if ($loc === 'gu') {
                $this->assertMatchesRegularExpression('/\p{Gujarati}/u', $msg);
            }
            if ($loc === 'en') {
                $this->assertStringContainsString('valid email', $msg);
            }
        }
    }

    public function test_unicode_survives_storage_and_rendering(): void
    {
        $p = Fixtures::patient();
        $p->full_name = 'રમેશ पटेल Ramesh';
        $p->save();
        $this->asPatient($p->refresh())->withSession(['locale' => 'gu'])->get(route('patient.dashboard'))->assertSee('રમેશ पटेल Ramesh', false);
        $this->assertSame('રમેશ पटेल Ramesh', $p->fresh()->full_name);
    }

    public function test_tier1_public_pages_render_in_every_language_without_raw_keys(): void
    {
        $keys = [];
        foreach (self::TIER1 as $g) {
            foreach (array_keys($this->lines('en', $g)) as $k) {
                $keys[] = "$g.$k";
            }
        }
        $clinic = Fixtures::clinic();
        $urls = [route('home'), route('login.show', 'patient'), route('login.show', 'patient'), route('login.show', 'doctor'), route('login.show', 'receptionist'), route('login.show', 'admin'),
            route('register'), route('password.request'), route('recovery.request', 'doctor'), route('recovery.request', 'receptionist'), route('recovery.request', 'clinic'),
            route('clinics.index'), route('clinics.show', $clinic->id), route('recovery.show', 'sometoken'), '/definitely-missing-page'];
        foreach (['en', 'hi', 'gu'] as $loc) {
            foreach ($urls as $u) {
                $this->freshRequest(true);
                $html = $this->withSession(['locale' => $loc])->get($u)->getContent();
                $this->assertStringContainsString("<html lang=\"$loc\"", $html, "$u [$loc]");
                foreach ($keys as $k) {
                    $this->assertStringNotContainsString(">$k<", $html, "$u [$loc] shows raw key $k");
                    $this->assertStringNotContainsString(" $k ", $html, "$u [$loc] shows raw key $k");
                }
            }
        }
    }

    public function test_dashboards_of_all_four_roles_render_translated_in_hi_and_gu(): void
    {
        $clinic = Fixtures::clinic();
        $title = ['patient' => 'dashboard.patient_title', 'doctor' => 'dashboard.doctor_title', 'receptionist' => 'dashboard.receptionist_title', 'admin' => 'dashboard.admin_title'];
        foreach (['hi', 'gu'] as $loc) {
            $actors = [
                'patient' => fn () => $this->asPatient(Fixtures::patient(['preferred_language' => $loc])),
                'doctor' => fn () => $this->asDoctor(Fixtures::doctor($clinic, [], ['preferred_language' => $loc]), $clinic),
                'receptionist' => fn () => $this->asReceptionist(Fixtures::receptionist($clinic, [], ['preferred_language' => $loc])),
                'admin' => fn () => $this->actingAs(Fixtures::user('admin', ['preferred_language' => $loc])),
            ];
            foreach ($actors as $role => $make) {
                $this->freshRequest(true);
                $make();
                $res = $this->get(route($role.'.dashboard'));
                $res->assertOk()->assertSee(trans($title[$role], [], $loc))->assertSee('<html lang="'.$loc.'"', false);
                $this->assertStringNotContainsString('>nav.', $res->getContent());
            }
        }
    }

    public function test_changing_language_does_not_change_authorization(): void
    {
        $clinic = Fixtures::clinic();
        foreach (['en', 'hi', 'gu'] as $loc) {
            $this->freshRequest(true);
            $this->asPatient(Fixtures::patient())->withSession(['locale' => $loc])->get(route('admin.audit.index'))->assertForbidden();
            $this->freshRequest(true);
            $this->withSession(['locale' => $loc])->get(route('patient.dashboard'))->assertRedirectContains('/login');
        }
    }

    public function test_error_pages_are_translated(): void
    {
        $this->withSession(['locale' => 'hi'])->get('/definitely-missing-page')->assertNotFound()->assertSee('पृष्ठ नहीं मिला');
        $this->withSession(['locale' => 'gu'])->get('/definitely-missing-page')->assertNotFound()->assertSee('પૃષ્ઠ મળ્યું નથી');
    }

    public function test_recovery_mail_uses_the_recipients_language(): void
    {
        Mail::fake();
        $doc = Fixtures::doctor(Fixtures::clinic(), [], ['preferred_language' => 'gu']);
        $this->post(route('recovery.send', 'doctor'), ['email' => $doc->user->email]);
        Mail::assertSent(IdRecoveryMail::class, function (IdRecoveryMail $m) {
            return str_contains($m->render(), 'એક-વાર-વપરાશની') && $m->envelope()->subject !== null;
        });
    }

    public function test_login_failure_messages_are_translated_but_stay_equally_vague(): void
    {
        $user = Fixtures::patient()->user;
        foreach (['en' => 'Invalid credentials', 'hi' => 'अमान्य क्रेडेंशियल', 'gu' => 'અમાન્ય ઓળખપત્રો'] as $loc => $text) {
            $this->freshRequest(true);
            $known = $this->withSession(['locale' => $loc])->post(route('login.patient'), ['email' => $user->email, 'password' => 'wrong-password']);
            $known->assertSessionHasErrors(['email' => $text]);
            $this->freshRequest(true);
            $unknown = $this->withSession(['locale' => $loc])->post(route('login.patient'), ['email' => 'nobody@example.test', 'password' => 'wrong-password']);
            $unknown->assertSessionHasErrors(['email' => $text]);   // unknown account reads exactly like a wrong password
        }
    }
}

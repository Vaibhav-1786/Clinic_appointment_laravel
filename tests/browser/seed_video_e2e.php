<?php
// Seeds a throw-away database for the Chromium check. Prints JSON with the credentials.
require '/home/claude/work/proj/vendor/autoload.php';
$app = require '/home/claude/work/proj/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
use Tests\Support\Fixtures;
$c = Fixtures::clinic(); $d = Fixtures::doctor($c); $p = Fixtures::patient();
$a = Fixtures::appointment($p, $d, $c, now()->toDateString(), now()->format('H:i:00'), 'CONFIRMED');
$a->forceFill(['consultation_mode' => 'ONLINE'])->save();
$pu = App\Models\User::find($p->user_id); $du = App\Models\User::find($d->user_id);
echo json_encode(['appt' => $a->id, 'patient_email' => $pu->email, 'doctor_code' => $d->doctor_code, 'clinic_code' => $c->clinic_code, 'clinic_id' => $c->id, 'pw' => 'Password#12345']);

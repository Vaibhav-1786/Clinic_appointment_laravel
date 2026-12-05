<?php

/**
 * Worker process for ConcurrentBookingTest. Runs ONE booking operation in its own PHP process with its
 * own MySQL connection, after waiting for a shared start time, and prints a JSON result.
 * Test-only: it refuses to run unless the database name ends in "_test".
 */

use App\Models\Appointment;
use App\Models\AppointmentRequest;
use App\Models\AppointmentWaitlistEntry;
use App\Models\Patient;
use App\Services\Appointments\PhoneBookingService;
use App\Models\Receptionist;
use App\Models\User;
use App\Services\Appointments\BookingException;
use App\Services\Appointments\BookingService;

require __DIR__.'/../../vendor/autoload.php';

$job = json_decode(base64_decode($argv[1] ?? ''), true);
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = (string) config('database.connections.mysql.database');
if (! str_ends_with($db, '_test') || $app->environment() !== 'testing') {
    fwrite(STDOUT, json_encode(['ok' => false, 'fatal' => "refusing to run against [$db]"]));
    exit(2);
}

// Widen the race window: pause INSIDE the transaction between "checked" and "written".
// Without a correct lock this makes double-booking near-certain, so a passing test is meaningful.
$pauseUs = (int) ($job['pause_ms'] ?? 200) * 1000;
Appointment::creating(function () use ($pauseUs) { usleep($pauseUs); });
Appointment::updating(function () use ($pauseUs) { usleep($pauseUs); });
\App\Models\Prescription::updating(function () use ($pauseUs) { usleep($pauseUs); });
\App\Models\Invoice::updating(function () use ($pauseUs) { usleep($pauseUs); });   // Milestone 7: widen the payment/void/settle window
\App\Models\Payment::creating(function () use ($pauseUs) { usleep($pauseUs); });   // Milestone 6: widen the finalize/cancel window
\App\Models\PatientVisibleNote::updating(function () use ($pauseUs) { usleep($pauseUs); });   // M6 completion: publish/withdraw window
\App\Models\CareChecklistItem::updating(function () use ($pauseUs) { usleep($pauseUs); });     // M6 completion: checklist window
\App\Models\Medicine::creating(function () use ($pauseUs) { usleep($pauseUs); });             // M6 completion: duplicate-entry window

\App\Models\OpdQueueEntry::creating(function () use ($pauseUs) { usleep($pauseUs); });            // Milestone 8: widen the token-numbering window
\App\Models\NotificationDelivery::creating(function () use ($pauseUs) { usleep($pauseUs); });     // Milestone 8: widen the duplicate-delivery window
\App\Models\AdminAlert::creating(function () use ($pauseUs) { usleep($pauseUs); });                // Milestone 9: widen the duplicate-alert window
\App\Models\ClinicDoctor::creating(function () use ($pauseUs) { usleep($pauseUs); });              // Milestone 9: widen the duplicate clinic-doctor association window
if (isset($job['now'])) {
    \Illuminate\Support\Carbon::setTestNow(\Carbon\CarbonImmutable::parse($job['now'], 'Asia/Kolkata'));
}

// Barrier: every worker boots first, then all start at the same wall-clock instant.
while (microtime(true) < $job['start_at']) {
    usleep(500);
}

$svc = $app->make(BookingService::class);
$out = ['op' => $job['op'], 'ok' => false];
try {
    $actor = User::findOrFail($job['actor_user_id']);
    switch ($job['op']) {
        case 'approve':
            $a = $svc->approveRequest(AppointmentRequest::findOrFail($job['request_id']), $actor, (int) $job['receptionist_id']);
            $out += ['appointment_id' => $a->id];
            break;
        case 'reschedule':
            $a = $svc->reschedule(Appointment::findOrFail($job['appointment_id']), $job['date'], $job['time'], $actor);
            $out += ['appointment_id' => $a->id];
            break;
        case 'cancel':
            $svc->cancel(Appointment::findOrFail($job['appointment_id']), $actor, 'race test');
            break;
        case 'claim':
            $a = $svc->bookFromWaitlist(AppointmentWaitlistEntry::findOrFail($job['entry_id']), $actor);
            $out += ['appointment_id' => $a?->id, 'taken' => $a === null];
            break;
        case 'phone_book':
            $res = $app->make(PhoneBookingService::class)->book($actor, Receptionist::findOrFail($job['receptionist_id']), (int) $job['clinic_id'], Patient::findOrFail($job['patient_id']),
                ['doctor_id' => $job['doctor_id'], 'requested_date' => $job['date'], 'requested_time' => $job['time'], 'reason' => 'race'], (bool) $job['confirm'], 'phone');
            $out += ['appointment_id' => $res['appointment']?->id, 'request_id' => $res['request']?->id];
            break;
        case 'rx_finalize':
            $rx = $app->make(\App\Services\Clinical\PrescriptionService::class)->finalize(\App\Models\Prescription::findOrFail($job['prescription_id']), \App\Models\Doctor::findOrFail($job['doctor_id']), $actor);
            $out += ['prescription_id' => $rx->id, 'hash' => $rx->content_hash];
            break;
        case 'rx_cancel':
            $rx = $app->make(\App\Services\Clinical\PrescriptionService::class)->cancel(\App\Models\Prescription::findOrFail($job['prescription_id']), \App\Models\Doctor::findOrFail($job['doctor_id']), $actor, 'race test cancel');
            $out += ['prescription_id' => $rx->id];
            break;
        case 'rx_draft':
            $rx = $app->make(\App\Services\Clinical\PrescriptionService::class)->draftFor(Appointment::findOrFail($job['appointment_id']), \App\Models\Doctor::findOrFail($job['doctor_id']), $actor);
            $out += ['prescription_id' => $rx->id];
            break;
        case 'rx_add_item':
            $it = $app->make(\App\Services\Clinical\PrescriptionService::class)->addItem(\App\Models\Prescription::findOrFail($job['prescription_id']), \App\Models\Doctor::findOrFail($job['doctor_id']), $actor, ['medicine_name' => $job['name']]);
            $out += ['item_id' => $it->id];
            break;
        case 'note_save':
            $n = $app->make(\App\Services\Clinical\ConsultationNoteService::class)->saveDraft(Appointment::findOrFail($job['appointment_id']), \App\Models\Doctor::findOrFail($job['doctor_id']), $actor, ['chief_complaint' => $job['text']]);
            $out += ['note_id' => $n->id];
            break;
        case 'bill_create':
            [$inv, $created] = $app->make(\App\Services\Billing\InvoiceService::class)->createDraft(Appointment::findOrFail($job['appointment_id']), $actor);
            $out += ['invoice_id' => $inv->id, 'invoice_number' => $inv->invoice_number, 'created' => $created];
            break;
        case 'bill_pay':
            [$p, $dup] = $app->make(\App\Services\Billing\PaymentService::class)->record(\App\Models\Invoice::findOrFail($job['invoice_id']), $actor, ['amount' => $job['amount'], 'method' => $job['method'] ?? 'Cash', 'idempotency_key' => $job['key']]);
            $out += ['payment_id' => $p->id, 'duplicate' => $dup];
            break;
        case 'bill_decide':
            $a = $app->make(\App\Services\Billing\ApprovalService::class)->decide(\App\Models\BillingApproval::findOrFail($job['approval_id']), $actor, (bool) $job['approve'], $job['reason'] ?? 'race test');
            $out += ['approval_status' => $a->status];
            break;
        case 'bill_refund_request':
            $a = $app->make(\App\Services\Billing\PaymentService::class)->requestRefund(\App\Models\Payment::findOrFail($job['payment_id']), $actor, $job['amount'], 'race test refund');
            $out += ['approval_status' => $a->status];
            break;
        case 'bill_receipt':
            $out += ['receipt_number' => $app->make(\App\Services\Billing\ReceiptService::class)->ensureNumber(\App\Models\Payment::findOrFail($job['payment_id']))->receipt_number];
            break;
        case 'opd_checkin':
            $e = $app->make(\App\Services\Queue\OpdQueueService::class)->checkIn(Appointment::findOrFail($job['appointment_id']), $actor);
            $out += ['entry_id' => $e->id, 'token' => $e->number()];
            break;
        case 'opd_walkin':
            $r = $app->make(\App\Services\Queue\OpdQueueService::class)->registerWalkIn($actor, $actor->receptionist, (int) $job['clinic_id'], ['patient_id' => $job['patient_id'] ?? null, 'doctor_id' => $job['doctor_id'], 'walk_in_name' => $job['name'] ?? null, 'allow_unbooked' => true, 'confirm_new_person' => true]);
            $out += ['entry_id' => $r['entry']->id, 'token' => $r['entry']->number(), 'booked' => $r['booked']];
            break;
        case 'opd_call_next':
            $e = $app->make(\App\Services\Queue\OpdQueueService::class)->callNext(\App\Models\Doctor::findOrFail($job['doctor_id']), (int) $job['clinic_id'], $actor);
            $out += ['entry_id' => $e->id, 'token' => $e->number()];
            break;
        case 'reminder_escalate':
            $out += $app->make(\App\Services\Reminders\ReminderService::class)->escalateDue();
            break;
        case 'deliver':
            $r = $app->make(\App\Services\Notifications\NotificationDispatcher::class)->deliver(['user_id' => $job['user_id'], 'clinic_id' => null, 'category' => 'appointment', 'type' => 'race_test', 'title' => 'Race', 'lines' => ['x'], 'subject' => ['race', (int) $job['subject_id']]]);
            $out += ['result' => $r];
            break;
        case 'alert_raise':
            $a = $app->make(\App\Services\Admin\AlertService::class)->raise('ATTENTION', $job['alert_type'], 'Race test alert', null, $job['entity_type'], (int) $job['entity_id']);
            $out += ['alert_id' => $a?->id, 'created' => $a !== null];
            break;
        case 'application_approve':
            $r = $app->make(\App\Services\Admin\ApplicationReviewService::class)->approve(\App\Models\DoctorApplication::findOrFail($job['application_id']), $actor);
            $out += ['clinic_id' => $r['clinic']->id, 'doctor_id' => $r['doctor']->id];
            break;
        case 'med_create':          // M6 completion: catalogue duplicate prevention
            $m = $app->make(\App\Services\Clinical\MedicineCatalogueService::class)->create($actor, ['name' => $job['name'], 'strength' => '500 mg', 'dosage_form' => 'tablet']);
            $out += ['medicine_id' => $m->id];
            break;
        case 'pvn_publish':         // M6 completion: patient-visible note approval
            $n = $app->make(\App\Services\Clinical\PatientVisibleNoteService::class)->publish(\App\Models\PatientVisibleNote::findOrFail($job['note_id']), \App\Models\Doctor::findOrFail($job['doctor_id']), $actor, true);
            $out += ['version' => $n->published_version];
            break;
        case 'pvn_withdraw':
            $n = $app->make(\App\Services\Clinical\PatientVisibleNoteService::class)->withdraw(\App\Models\PatientVisibleNote::findOrFail($job['note_id']), \App\Models\Doctor::findOrFail($job['doctor_id']), $actor, 'concurrency test');
            $out += ['status' => $n->status];
            break;
        case 'chk_status':          // M6 completion: checklist transitions
            $i = $app->make(\App\Services\Clinical\CareChecklistService::class)->setStatus(\App\Models\CareChecklistItem::findOrFail($job['item_id']), $actor, $job['to'], $job['reason'] ?? null);
            $out += ['status' => $i->status];
            break;
        default:
            throw new RuntimeException('unknown op');
    }
    $out['ok'] = true;
} catch (BookingException $e) {
    $out += ['error' => $e->getMessage(), 'status' => $e->status, 'skipped' => 0];
} catch (\Illuminate\Validation\ValidationException $e) {
    // Milestone 9: a service-level guard (duplicate application/association/document decision) correctly
    // rejected this worker's attempt under contention. That is the intended, non-fatal losing outcome of a race.
    $out += ['error' => 'validation', 'message' => $e->getMessage()];
} catch (\Illuminate\Database\QueryException $e) {
    // A genuine MySQL deadlock (SQLSTATE 40001) or a unique-constraint hit (1062) racing two transactions
    // against the same row(s) is an expected, non-fatal outcome of real concurrency, not a code defect —
    // the loser simply did not get to commit. Anything else is still treated as a crash.
    $sqlState = $e->errorInfo[0] ?? null;
    $errorCode = (int) ($e->errorInfo[1] ?? 0);
    if ($sqlState === '40001' || $errorCode === 1213 || $errorCode === 1062) {
        $out += ['error' => 'deadlock_or_duplicate', 'message' => substr($e->getMessage(), 0, 300)];
    } else {
        $out += ['fatal' => get_class($e), 'message' => substr($e->getMessage(), 0, 300)];
    }
} catch (Throwable $e) {
    $out += ['fatal' => get_class($e), 'message' => substr($e->getMessage(), 0, 300)];
}
fwrite(STDOUT, json_encode($out));

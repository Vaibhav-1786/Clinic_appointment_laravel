<?php

namespace Tests\Feature\Billing;

use App\Models\BillingApproval;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Support\BillingFixtures as B;
use Tests\Support\Fixtures;
use Tests\TestCase;

/**
 * Real concurrency for billing: every operation runs in its OWN PHP process with its OWN database connection, released together by a start
 * barrier. A pause inside the transaction (on invoice update and payment insert) makes a missing lock fail reliably. Assertions read the
 * committed database rows, not HTTP responses. Commits real rows, then truncates the test database. Group: concurrency.
 * NOTE: run on MariaDB 10.11 in development; row-lock behaviour (SELECT ... FOR UPDATE) should be re-run on the MySQL version used in production.
 */
#[\PHPUnit\Framework\Attributes\Group('concurrency')]
class ConcurrentBillingTest extends TestCase
{
    use DatabaseTruncation;

    /** Migration-seeded reference data must survive truncation: RefreshDatabase migrates only once per process. */
    protected array $exceptTables = ['permissions', 'role_permissions', 'tax_categories'];

    protected function tearDown(): void
    {
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    private function runWorkers(array $jobs, float $startIn = 6.0, int $pauseMs = 250): array
    {
        $db = config('database.connections.mysql');
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => (string) $db['password'], 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'LOG_CHANNEL' => 'stderr', 'LOG_LEVEL' => 'critical',
        ]);
        $startAt = microtime(true) + $startIn;
        $procs = [];
        foreach ($jobs as $i => $job) {
            $job += ['start_at' => $startAt, 'pause_ms' => $pauseMs];
            $p = proc_open([PHP_BINARY, base_path('tests/Support/concurrent_worker.php'), base64_encode(json_encode($job))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($p);
            $procs[$i] = [$p, $pipes];
        }
        $out = [];
        foreach ($procs as $i => [$p, $pipes]) {
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($p);
            $d = json_decode($stdout, true);
            $this->assertIsArray($d, "worker $i: no JSON. stdout=[$stdout] stderr=[".substr($stderr, 0, 400).']');
            $this->assertArrayNotHasKey('fatal', $d, "worker $i crashed: ".json_encode($d));
            $out[$i] = $d;
        }

        return $out;
    }

    private function pay(int $invoiceId, int $actor, string $amount, ?string $key = null): array
    {
        return ['op' => 'bill_pay', 'actor_user_id' => $actor, 'invoice_id' => $invoiceId, 'amount' => $amount, 'key' => $key ?? B::key()];
    }

    public function test_two_simultaneous_full_payments_take_the_money_once(): void
    {
        $w = B::world();
        $inv = B::issued($w);   // 600.00
        $r = $this->runWorkers([$this->pay($inv->id, $w['rec']->user->id, '600.00'), $this->pay($inv->id, $w['rec']->user->id, '600.00')]);
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $failed = array_values(array_filter($r, fn ($x) => ! $x['ok']))[0];
        $this->assertSame(409, $failed['status']);
        $this->assertSame(1, Payment::query()->where('invoice_id', $inv->id)->count());
        $inv->refresh();
        $this->assertSame('PAID', $inv->status);
        $this->assertSame('600.00', $inv->amount_paid);
        $this->assertSame('0.00', $inv->balance_due);
    }

    public function test_simultaneous_partial_payments_that_fit_are_all_recorded_with_no_lost_update(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $r = $this->runWorkers([$this->pay($inv->id, $w['rec']->user->id, '200.00'), $this->pay($inv->id, $w['rec']->user->id, '150.00'), $this->pay($inv->id, $w['rec']->user->id, '250.00')]);
        $this->assertSame(3, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $inv->refresh();
        $this->assertSame('600.00', $inv->amount_paid, 'a lost update would leave less');
        $this->assertSame('PAID', $inv->status);
        $this->assertSame('600.00', number_format((float) Payment::query()->where('invoice_id', $inv->id)->sum('amount'), 2, '.', ''));
        $this->assertSame(3, Payment::query()->where('invoice_id', $inv->id)->distinct()->count('receipt_number'));
    }

    public function test_simultaneous_payments_that_do_not_fit_never_overpay(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $r = $this->runWorkers([$this->pay($inv->id, $w['rec']->user->id, '400.00'), $this->pay($inv->id, $w['rec']->user->id, '400.00'), $this->pay($inv->id, $w['rec']->user->id, '400.00')]);
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $inv->refresh();
        $this->assertSame('400.00', $inv->amount_paid);
        $this->assertSame('200.00', $inv->balance_due);
        $this->assertSame('PARTIALLY_PAID', $inv->status);
    }

    public function test_the_same_submission_sent_five_times_at_once_creates_one_payment(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $key = B::key();
        $r = $this->runWorkers(array_fill(0, 5, $this->pay($inv->id, $w['rec']->user->id, '100.00', $key)));
        $this->assertSame(5, count(array_filter($r, fn ($x) => $x['ok'])), 'every duplicate is answered with the original: '.json_encode($r));
        $this->assertSame(4, count(array_filter($r, fn ($x) => $x['duplicate'])));
        $this->assertSame(1, Payment::query()->where('invoice_id', $inv->id)->count());
        $this->assertSame('500.00', $inv->refresh()->balance_due);
    }

    public function test_duplicate_invoice_creation_requests_make_one_invoice(): void
    {
        $w = B::world();
        $job = ['op' => 'bill_create', 'actor_user_id' => $w['rec']->user->id, 'appointment_id' => $w['appt']->id];
        $r = $this->runWorkers(array_fill(0, 4, $job));
        $this->assertSame(4, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['created'])));
        $this->assertSame(1, Invoice::query()->where('appointment_id', $w['appt']->id)->count());
        $this->assertCount(1, array_unique(array_column($r, 'invoice_id')));
    }

    public function test_simultaneous_invoices_for_different_visits_get_distinct_numbers(): void
    {
        $w = B::world();
        $appts = [$w['appt']];
        for ($i = 2; $i <= 5; $i++) {
            $appts[] = Fixtures::appointment($w['patient'], $w['doctor'], $w['clinic'], '2030-03-0'.$i, '10:00:00', 'COMPLETED');
        }
        $r = $this->runWorkers(array_map(fn ($a) => ['op' => 'bill_create', 'actor_user_id' => $w['rec']->user->id, 'appointment_id' => $a->id], $appts));
        $this->assertSame(5, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $nums = Invoice::query()->pluck('invoice_number')->all();
        $this->assertCount(5, $nums);
        $this->assertCount(5, array_unique($nums));
    }

    public function test_a_payment_racing_an_approved_void_leaves_a_consistent_invoice(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $approval = app(InvoiceService::class)->requestVoid($inv, $w['rec']->user, 'Race: void vs payment');
        $r = $this->runWorkers([$this->pay($inv->id, $w['rec']->user->id, '600.00'),
            ['op' => 'bill_decide', 'actor_user_id' => $w['admin']->id, 'approval_id' => $approval->id, 'approve' => true]]);
        $inv->refresh();
        $payments = Payment::query()->where('invoice_id', $inv->id)->count();
        if ($inv->status === 'VOID') {
            $this->assertSame(0, $payments, 'a voided invoice must hold no payments: '.json_encode($r));
            $this->assertSame('0.00', $inv->amount_paid);
        } else {
            $this->assertSame('PAID', $inv->status, json_encode($r));
            $this->assertSame(1, $payments);
            $this->assertSame('PENDING', $approval->fresh()->status, 'the void must not have been applied');
        }
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])), 'exactly one of the two operations wins: '.json_encode($r));
    }

    public function test_two_simultaneous_refund_approvals_refund_once(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $p = B::pay($inv, $w['rec']->user, '600.00');
        $req = app(PaymentService::class)->requestRefund($p, $w['rec']->user, '600.00', 'Race: double approval');
        $r = $this->runWorkers(array_fill(0, 2, ['op' => 'bill_decide', 'actor_user_id' => $w['admin']->id, 'approval_id' => $req->id, 'approve' => true]));
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $this->assertSame(1, Payment::query()->where('kind', 'REFUND')->count());
        $inv->refresh();
        $this->assertSame('600.00', $inv->amount_refunded);
        $this->assertSame('ISSUED', $inv->status);
        $this->assertSame('APPROVED', BillingApproval::query()->findOrFail($req->id)->status);
    }

    public function test_simultaneous_refund_requests_for_one_payment_open_one_request(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $p = B::pay($inv, $w['rec']->user, '600.00');
        $r = $this->runWorkers(array_fill(0, 3, ['op' => 'bill_refund_request', 'actor_user_id' => $w['rec']->user->id, 'payment_id' => $p->id, 'amount' => '100.00']));
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $this->assertSame(1, BillingApproval::query()->where('type', 'REFUND')->count());
    }

    public function test_repeated_simultaneous_receipt_generation_yields_one_number(): void
    {
        $w = B::world();
        $inv = B::issued($w);
        $id = DB::table('payments')->insertGetId(['payment_id' => 'LEGACY-C', 'invoice_id' => $inv->id, 'amount' => '100.00', 'method' => 'Cash', 'status' => 'Paid', 'verification' => 'LEGACY_UNVERIFIED']);
        $r = $this->runWorkers(array_fill(0, 5, ['op' => 'bill_receipt', 'actor_user_id' => $w['rec']->user->id, 'payment_id' => $id]));
        $this->assertSame(5, count(array_filter($r, fn ($x) => $x['ok'])), json_encode($r));
        $this->assertCount(1, array_unique(array_column($r, 'receipt_number')));
        $this->assertSame($r[0]['receipt_number'], DB::table('payments')->where('id', $id)->value('receipt_number'));
    }
}

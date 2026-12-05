<?php

namespace Tests\Feature\Billing;

use App\Services\Billing\InsuranceService;
use App\Services\Billing\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ActsAsRoles;
use Tests\Support\BillingFixtures as B;
use Tests\TestCase;

/**
 * STATIC accessibility checks on the rendered billing pages (labels, table captions, unique ids, button names, status text).
 * These are markup checks, NOT a substitute for a browser / screen-reader audit (none was run in this environment).
 */
class BillingMarkupTest extends TestCase
{
    use ActsAsRoles, RefreshDatabase;

    private function audit(string $html, string $page): void
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $x = new \DOMXPath($dom);
        $ids = [];
        foreach ($x->query('//*[@id]') as $n) {
            $id = $n->getAttribute('id');
            $this->assertArrayNotHasKey($id, $ids, "$page: duplicate id [$id]");
            $ids[$id] = true;
        }
        foreach ($x->query('//input[not(@type="hidden") and not(@type="submit")]|//select|//textarea') as $n) {
            $named = $n->getAttribute('aria-label') !== '' || $n->getAttribute('aria-labelledby') !== '' || ($n->getAttribute('id') !== '' && $x->query('//label[@for="'.$n->getAttribute('id').'"]')->length > 0)
                || $x->query('ancestor::label', $n)->length > 0;
            $this->assertTrue($named, "$page: control [".$n->getAttribute('name').'] has no accessible name');
        }
        foreach ($x->query('//button') as $n) {
            $this->assertNotSame('', trim($n->textContent).$n->getAttribute('aria-label'), "$page: button without a name");
        }
        foreach ($x->query('//table') as $t) {
            $this->assertGreaterThan(0, $x->query('.//caption', $t)->length, "$page: table without a caption");
            $this->assertGreaterThan(0, $x->query('.//th[@scope]', $t)->length, "$page: table without scoped headers");
        }
        $this->assertSame(1, $x->query('//h1')->length, "$page: expected exactly one h1");
        foreach ($x->query('//*[contains(@class,"badge")]') as $b) {
            $this->assertNotSame('', trim($b->textContent), "$page: a status badge has no text (colour alone is not enough)");
        }
    }

    public function test_billing_pages_meet_basic_markup_accessibility_rules(): void
    {
        $w = B::world();
        B::gst($w['clinic']);
        $draft = B::draft($w, [['Consultation', '1', '500.00']]);
        $this->audit($this->asReceptionist($w['rec'])->get(route('invoices.show', $draft))->assertOk()->getContent(), 'draft invoice');
        app(InvoiceService::class)->finalize($draft, $w['rec']->user);
        $p = B::pay($draft->refresh(), $w['rec']->user, '100.00');
        $this->audit($this->asReceptionist($w['rec'])->get(route('invoices.show', $draft))->assertOk()->getContent(), 'issued invoice with payment');
        foreach (['receptionist.billing.dashboard', 'receptionist.billing.invoices.index', 'receptionist.billing.invoices.create', 'receptionist.billing.payments.index'] as $r) {
            $this->audit($this->asReceptionist($w['rec'])->get(route($r))->assertOk()->getContent(), $r);
        }
        $this->audit($this->asReceptionist($w['rec'])->get(route('payments.receipt', $p))->assertOk()->getContent(), 'receipt');
        $this->audit($this->asReceptionist($w['rec'])->get(route('invoices.print', $draft))->assertOk()->getContent(), 'invoice print');
        foreach (['patient.billing.invoices', 'patient.billing.payments', 'patient.insurance.index', 'patient.insurance.create'] as $r) {
            $this->audit($this->asPatient($w['patient'])->get(route($r))->assertOk()->getContent(), $r);
        }
        app(InsuranceService::class)->create($w['patient'], $w['patient']->user, ['provider' => 'X Cover', 'policy_number' => 'ABC-1234', 'policy_type' => 'Individual']);
        $this->audit($this->asPatient($w['patient'])->get(route('patient.insurance.index'))->assertOk()->getContent(), 'insurance list');
        $this->audit($this->asDoctor($w['doctor'], $w['clinic'])->get(route('doctor.billing.index'))->assertOk()->getContent(), 'doctor billing');
        $this->freshRequest(true);
        foreach (['admin.billing.overview', 'admin.billing.invoices', 'admin.billing.approvals', 'admin.billing.events'] as $r) {
            $this->freshRequest(true);
            $this->audit($this->actingAs($w['admin'])->get(route($r))->assertOk()->getContent(), $r);
        }
    }

    public function test_pages_show_empty_states_instead_of_blank_tables(): void
    {
        $w = B::world();
        $this->asPatient($w['patient'])->get(route('patient.billing.invoices'))->assertSee('No invoices match');
        $this->asPatient($w['patient'])->get(route('patient.billing.payments'))->assertSee('No payments yet');
        $this->asPatient($w['patient'])->get(route('patient.insurance.index'))->assertSee('No insurance policies saved');
    }
}

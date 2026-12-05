<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 7 (additive): append-only financial history (invoice_events) and the admin approval queue (billing_approvals).
 * invoice_events is protected from UPDATE/DELETE by triggers (see the immutability migration). Rollback drops both tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_events', function (Blueprint $t) {
            $t->bigInteger('id', true);
            $t->integer('invoice_id');
            $t->integer('payment_id')->nullable();
            $t->string('event_type', 40);
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20)->nullable();
            $t->decimal('amount', 10, 2)->nullable();
            $t->integer('actor_user_id')->nullable();
            $t->string('actor_role', 20)->nullable();
            $t->string('detail', 500)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['invoice_id', 'id'], 'idx_invoice_events_invoice');
            $t->index('event_type', 'idx_invoice_events_type');
            $t->foreign('invoice_id', 'invoice_events_ibfk_1')->references('id')->on('invoices')->restrictOnDelete();
        });

        Schema::create('billing_approvals', function (Blueprint $t) {
            $t->integer('id', true);
            $t->integer('invoice_id');
            $t->integer('clinic_id');
            $t->enum('type', ['DISCOUNT', 'VOID', 'REFUND']);
            $t->enum('status', ['PENDING', 'APPROVED', 'REJECTED', 'CANCELLED'])->default('PENDING');
            $t->decimal('amount', 10, 2)->nullable();
            $t->integer('payment_id')->nullable();
            $t->string('request_reason', 255);
            $t->integer('requested_by_user_id');
            $t->timestamp('requested_at')->useCurrent();
            $t->integer('decided_by_user_id')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_reason', 255)->nullable();
            $t->string('pending_key', 40)->nullable();
            $t->unique('pending_key', 'uq_approval_pending');
            $t->index(['status', 'clinic_id'], 'idx_approval_status_clinic');
            $t->index('invoice_id', 'idx_approval_invoice');
            $t->foreign('invoice_id', 'billing_approvals_ibfk_1')->references('id')->on('invoices')->restrictOnDelete();
            $t->foreign('clinic_id', 'billing_approvals_ibfk_2')->references('id')->on('clinics')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_approvals');
        Schema::dropIfExists('invoice_events');
    }
};

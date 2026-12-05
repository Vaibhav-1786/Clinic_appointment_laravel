<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 7 (additive): configurable tax categories and per-clinic billing settings.
 * NO tax rates are shipped. The only seeded category is EXEMPT (0%, exempt) so that nothing is taxed until an
 * administrator configures categories after verifying the applicable rules. Rollback drops both new tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_categories', function (Blueprint $table) {
            $table->integer('id', true);
            $table->string('code', 30);
            $table->string('name', 120);
            $table->decimal('rate_percent', 5, 2)->default(0.00);
            $table->boolean('is_exempt')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->unique('code', 'uq_tax_category_code');
        });
        DB::table('tax_categories')->insert(['code' => 'EXEMPT', 'name' => 'Exempt / not taxed', 'rate_percent' => 0, 'is_exempt' => 1, 'is_active' => 1, 'notes' => 'Default. No GST is charged on items in this category.']);

        Schema::create('billing_settings', function (Blueprint $table) {
            $table->integer('clinic_id');
            $table->boolean('gst_enabled')->default(false);
            $table->string('legal_name', 150)->nullable();
            $table->string('gstin', 20)->nullable();
            $table->string('state_code', 4)->nullable();
            $table->string('invoice_footer', 255)->nullable();
            $table->decimal('receptionist_discount_max_percent', 5, 2)->default(10.00);
            $table->decimal('receptionist_discount_max_amount', 10, 2)->default(500.00);
            $table->timestamp('updated_at')->nullable()->useCurrent()->useCurrentOnUpdate();
            $table->primary('clinic_id');
            $table->foreign('clinic_id', 'billing_settings_ibfk_1')->references('id')->on('clinics')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_settings');
        Schema::dropIfExists('tax_categories');
    }
};

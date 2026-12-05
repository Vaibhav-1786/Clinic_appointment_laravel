<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 7 (additive): per-line tax snapshot and two new item types (followup, service).
 * A line stores the category NAME and RATE that applied when it was priced, so later changes to a category never alter an issued invoice.
 * ROLLBACK refuses to run while rows use the new item types (it would silently destroy information); drop/convert them first.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE invoice_items MODIFY item_type ENUM('consultation','medicine','lab','other','followup','service') NOT NULL");
        Schema::table('invoice_items', function (Blueprint $t) {
            $t->unsignedSmallInteger('sort_order')->default(0)->after('line_total');
            $t->integer('tax_category_id')->nullable()->after('sort_order');
            $t->string('tax_category_name', 120)->nullable()->after('tax_category_id');
            $t->decimal('tax_rate_percent', 5, 2)->default(0.00)->after('tax_category_name');
            $t->boolean('is_exempt')->default(true)->after('tax_rate_percent');
            $t->decimal('discount_allocated', 10, 2)->default(0.00)->after('is_exempt');
            $t->decimal('taxable_amount', 10, 2)->default(0.00)->after('discount_allocated');
            $t->decimal('tax_cgst', 10, 2)->default(0.00)->after('taxable_amount');
            $t->decimal('tax_sgst', 10, 2)->default(0.00)->after('tax_cgst');
            $t->decimal('tax_igst', 10, 2)->default(0.00)->after('tax_sgst');
            $t->string('source_ref', 40)->nullable()->after('tax_igst');
            $t->unique(['invoice_id', 'source_ref'], 'uq_item_source');
            $t->foreign('tax_category_id', 'invoice_items_tax_fk')->references('id')->on('tax_categories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('invoice_items')->whereIn('item_type', ['followup', 'service'])->exists()) {
            throw new RuntimeException('Cannot roll back: invoice_items contain followup/service rows. Back up and convert them first.');
        }
        Schema::table('invoice_items', function (Blueprint $t) {
            $t->dropForeign('invoice_items_tax_fk');
            $t->dropUnique('uq_item_source');
            $t->dropColumn(['sort_order', 'tax_category_id', 'tax_category_name', 'tax_rate_percent', 'is_exempt', 'discount_allocated', 'taxable_amount', 'tax_cgst', 'tax_sgst', 'tax_igst', 'source_ref']);
        });
        DB::statement("ALTER TABLE invoice_items MODIFY item_type ENUM('consultation','medicine','lab','other') NOT NULL");
    }
};

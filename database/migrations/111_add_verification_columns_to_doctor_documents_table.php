<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 9 — additive, reversible. Adds verification state and secure-storage
 * bookkeeping to the existing `doctor_documents` table. No existing column is
 * changed or dropped; existing rows default to PENDING with no verifier.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_documents', function (Blueprint $table) {
            $table->enum('status', ['PENDING', 'VERIFIED', 'REJECTED', 'EXPIRED'])
                ->default('PENDING')->after('expiry_date');
            $table->string('stored_name', 255)->nullable()->after('file_path');
            $table->string('mime_type', 150)->nullable()->after('stored_name');
            $table->unsignedBigInteger('size_bytes')->nullable()->after('mime_type');
            $table->integer('verified_by_admin_id')->nullable()->after('status');
            $table->timestamp('verified_at')->nullable()->after('verified_by_admin_id');
            $table->string('rejection_reason', 500)->nullable()->after('verified_at');
            $table->integer('replaces_document_id')->nullable()->after('rejection_reason');
            $table->boolean('expiry_alerted_30')->default(0)->after('replaces_document_id');
            $table->boolean('expiry_alerted_15')->default(0)->after('expiry_alerted_30');
            $table->boolean('expiry_alerted_7')->default(0)->after('expiry_alerted_15');
            $table->boolean('expiry_alerted_0')->default(0)->after('expiry_alerted_7');

            $table->index('status', 'idx_doc_status');
            $table->index('expiry_date', 'idx_doc_expiry');
            $table->foreign('verified_by_admin_id', 'doctor_documents_verifier_fk')
                ->references('id')->on('users');
            $table->foreign('replaces_document_id', 'doctor_documents_replaces_fk')
                ->references('id')->on('doctor_documents');
        });
    }

    public function down(): void
    {
        Schema::table('doctor_documents', function (Blueprint $table) {
            $table->dropForeign('doctor_documents_verifier_fk');
            $table->dropForeign('doctor_documents_replaces_fk');
            $table->dropIndex('idx_doc_status');
            $table->dropIndex('idx_doc_expiry');
            $table->dropColumn([
                'status', 'stored_name', 'mime_type', 'size_bytes',
                'verified_by_admin_id', 'verified_at', 'rejection_reason',
                'replaces_document_id', 'expiry_alerted_30', 'expiry_alerted_15',
                'expiry_alerted_7', 'expiry_alerted_0',
            ]);
        });
    }
};

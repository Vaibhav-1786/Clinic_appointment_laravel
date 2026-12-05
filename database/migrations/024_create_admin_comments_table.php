<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Generated from the original ClinicConnect MySQL schema (schema.sql + migrations 001-018).
 * Column names, types, defaults, named indexes and foreign keys are preserved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_comments', function (Blueprint $table) {
            $table->integer('id', true);
            $table->enum('entity_type', ['APPLICATION', 'DOCTOR', 'CLINIC', 'DOCUMENT', 'VERIFICATION']);
            $table->integer('entity_id');
            $table->integer('author_admin_id');
            $table->text('comment');
            $table->boolean('is_edited')->default(0);
            $table->timestamp('edited_at')->nullable();
            $table->boolean('is_deleted')->default(0);
            $table->timestamp('deleted_at')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->index('author_admin_id', 'author_admin_id');
            $table->index(['entity_type', 'entity_id', 'created_at'], 'idx_comment_entity');
            $table->foreign('author_admin_id', 'admin_comments_ibfk_1')->references('id')->on('users');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_comments');
    }
};

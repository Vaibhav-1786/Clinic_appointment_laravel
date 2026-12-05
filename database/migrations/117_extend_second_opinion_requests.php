<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Milestone 10: existing vocabulary (PENDING/ACCEPTED/DECLINED/REVIEWED) is preserved; only CANCELLED is added. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE second_opinion_requests MODIFY status ENUM('PENDING','ACCEPTED','DECLINED','REVIEWED','CANCELLED') NOT NULL DEFAULT 'PENDING'");
        Schema::table('second_opinion_requests', function (Blueprint $t) {
            $t->integer('consent_id')->nullable();
            $t->string('open_key', 60)->nullable();    // set while PENDING/ACCEPTED: unique => no duplicate open request
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamp('accepted_at')->nullable();
            $t->unique('open_key', 'uq_secopinion_open');
        });
        Schema::create('second_opinion_records', function (Blueprint $table) {
            $table->integer('id', true);
            $table->integer('request_id');
            $table->string('record_type', 20);            // appointment | diagnosis | prescription | vital
            $table->integer('record_id');
            $table->unique(['request_id', 'record_type', 'record_id'], 'uq_secrecord');
            $table->foreign('request_id', 'fk_secrecord_request')->references('id')->on('second_opinion_requests')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('second_opinion_records');
        Schema::table('second_opinion_requests', function (Blueprint $t) {
            $t->dropUnique('uq_secopinion_open');
            $t->dropColumn(['consent_id', 'open_key', 'cancelled_at', 'accepted_at']);
        });
        DB::statement("UPDATE second_opinion_requests SET status = 'DECLINED' WHERE status = 'CANCELLED'");
        DB::statement("ALTER TABLE second_opinion_requests MODIFY status ENUM('PENDING','ACCEPTED','DECLINED','REVIEWED') NOT NULL DEFAULT 'PENDING'");
    }
};

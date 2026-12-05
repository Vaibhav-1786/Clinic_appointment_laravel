<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Preserves the original business rule: an appointment only "holds" its slot while it is not
 * CANCELLED / NO_SHOW. active_slot_key is UNIQUE (uq_active_slot), so a freed slot can be re-booked.
 *
 * DEPLOYMENT NOTE: creating triggers needs the TRIGGER privilege; with binary logging enabled
 * (MySQL 8 default) a non-SUPER user also needs `log_bin_trust_function_creators=1`
 * or must run this migration as a privileged user (MySQL error 1419 otherwise).
 *
 * NOTE: this guards identical start times only. Overlapping intervals are handled in the
 * application booking service (planned).
 */
return new class extends Migration
{
    private const BODY = "BEGIN
  IF NEW.status NOT IN ('CANCELLED','NO_SHOW') THEN
    SET NEW.active_slot_key = CONCAT(NEW.doctor_id,'-',NEW.appointment_date,'-',NEW.appointment_time);
  ELSE
    SET NEW.active_slot_key = NULL;
  END IF;
END";

    public function up(): void
    {
        $this->down();
        DB::unprepared('CREATE TRIGGER trg_appt_slot_key_insert BEFORE INSERT ON appointments FOR EACH ROW '.self::BODY);
        DB::unprepared('CREATE TRIGGER trg_appt_slot_key_update BEFORE UPDATE ON appointments FOR EACH ROW '.self::BODY);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_appt_slot_key_insert');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_appt_slot_key_update');
    }
};

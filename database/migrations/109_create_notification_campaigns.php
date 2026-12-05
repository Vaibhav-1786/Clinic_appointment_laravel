<?php

use Illuminate\Database\Migrations\Migration;

/**
 * RETIRED MIGRATION - intentionally a no-op. Feature: Notification Campaigns (removed).
 *
 * This file originally created: notification_campaigns, notification_campaign_recipients.
 * The feature was removed from the application, so FRESH installations no longer create the table(s).
 *
 * Why the file still exists: installations that already ran this migration have its name recorded in the `migrations`
 * table. Deleting or renaming the file would break migration history (and `migrate:status`) on those databases. Because
 * Laravel never re-runs a recorded migration, turning the body into a no-op cannot change an existing database:
 * the old table(s) and their data are left exactly as they are. Nothing is dropped here (no data is deleted without
 * explicit approval). To remove the leftover table(s) from an existing database, follow the documented, opt-in
 * clean-up procedure in docs/RETIRED_FEATURE_TABLES.md.
 *
 * Nothing in the application reads or writes these tables any more, and no other table has a foreign key to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Retired: nothing to create.
    }

    public function down(): void
    {
        // Retired: nothing was created, so nothing is dropped (never touch a table that may hold legacy data).
    }
};

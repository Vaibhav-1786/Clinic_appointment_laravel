<?php

use Illuminate\Support\Facades\Schedule;

// Appointment reminders (needs the scheduler: * * * * * php artisan schedule:run)
Schedule::command('appointments:send-reminders')->everyTenMinutes()->withoutOverlapping();
Schedule::command('appointments:prune-locks')->dailyAt('03:30');

// Milestone 8
Schedule::command('notifications:process')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('reminders:escalate')->everyTenMinutes()->withoutOverlapping();
Schedule::command('opd:check-waits')->everyFifteenMinutes()->withoutOverlapping();

// Milestone 9: admin alert generation (pending applications/documents, document expiry sweep). Idempotent, so safe to overlap-guard only.
Schedule::command('admin:generate-alerts')->everyFifteenMinutes()->withoutOverlapping();

// Milestone 10: voice retention, insurance-document expiry
Schedule::command('voice:prune')->dailyAt('03:45');
Schedule::command('insurance-docs:notify-expiry')->dailyAt('07:30');

// Milestone 11
Schedule::command('recovery:prune')->dailyAt('04:00');
Schedule::command('video:prune')->hourly();

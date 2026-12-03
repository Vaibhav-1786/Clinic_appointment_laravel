<?php

return [
    /*
    | Wall-clock timezone of the clinics. Appointment dates/times are stored as local clinic time
    | (like the original app, which used the server's local time). "Today", "now" and "slot is in
    | the past" are all evaluated in this zone. ASSUMPTION: Asia/Kolkata (INR/GST in the source) -
    | change CLINIC_TIMEZONE if your clinics are elsewhere.
    */
    'timezone' => env('CLINIC_TIMEZONE', 'Asia/Kolkata'),

    // Local demo seeding only (php artisan db:seed). Read via config so it survives `config:cache`.
    'seed_demo_password' => env('SEED_DEMO_PASSWORD'),

    // Base URL printed inside doctor QR codes (e.g. https://clinic.example.com). Empty = use the host of the request that renders the QR.
    'public_base_url' => env('PUBLIC_BASE_URL'),

    'patient_extras' => [
        'voice_max_bytes' => 5 * 1024 * 1024,
        'voice_max_seconds' => 300,
        'voice_retention_days' => (int) env('VOICE_RETENTION_DAYS', 365),
        'insurance_doc_max_bytes' => 5 * 1024 * 1024,
        'insurance_doc_expiry_warn_days' => 30,
    ],

    // Milestone 11: supported display languages (code => name written in that language). Hindi and Gujarati UI text needs native-speaker review.
    'locales' => ['en' => 'English', 'hi' => 'हिन्दी', 'gu' => 'ગુજરાતી'],

    // Milestone 11: ID recovery (Doctor ID / Receptionist ID / Clinic ID). Not password reset.
    'recovery' => [
        'ttl_minutes' => (int) env('ID_RECOVERY_TTL_MINUTES', 30),
        // Links in e-mails are forced to https in production (APP_URL must be the public https URL).
        'force_https' => env('ID_RECOVERY_FORCE_HTTPS'),
    ],

    // Milestone 11: video consultations (WebRTC, signalling by short polling, no recording).
    'video' => [
        'join_early_minutes' => (int) env('VIDEO_JOIN_EARLY_MINUTES', 15),
        'join_late_minutes' => (int) env('VIDEO_JOIN_LATE_MINUTES', 60),
        'default_slot_minutes' => 30,
        'max_signal_bytes' => 16384,
        'poll_interval_ms' => (int) env('VIDEO_POLL_INTERVAL_MS', 1000),
        'stun_urls' => array_values(array_filter(array_map('trim', explode(',', (string) env('VIDEO_STUN_URLS', 'stun:stun.l.google.com:19302'))))),
        'turn_urls' => array_values(array_filter(array_map('trim', explode(',', (string) env('VIDEO_TURN_URLS', ''))))),
        'turn_secret' => env('VIDEO_TURN_SECRET'),       // coturn static-auth-secret; short-lived credentials are derived from it
        'turn_ttl_seconds' => (int) env('VIDEO_TURN_TTL_SECONDS', 3600),
        'retention_hours' => (int) env('VIDEO_SIGNAL_RETENTION_HOURS', 24),
    ],

    'clinical' => [
        // Drug-interaction source. Only 'local' (the clinic's own medicines/drug_interactions tables) exists today.
        'interaction_provider' => env('INTERACTION_PROVIDER', 'local'),   // local | none | external
        // Only used when INTERACTION_PROVIDER=external AND an approved vendor adapter class (implementing InteractionAdapter) is named. No vendor is approved yet.
        'external_provider' => [
            'adapter' => env('INTERACTION_ADAPTER', ''),
            'base_url' => env('INTERACTION_API_URL', ''),
            'api_key' => env('INTERACTION_API_KEY', ''),        // secret: environment only, never committed
            'timeout' => (int) env('INTERACTION_API_TIMEOUT', 5),
        ],
    ],

    'appointments' => [
        // Default slot length when a doctor has none (same default as the original: 15 minutes).
        'default_duration_minutes' => 15,
        // Allowed values for a doctor's slot length in the schedule screen.
        'duration_choices' => [5, 10, 15, 20, 30, 45, 60],
        // NEW safety bound (not in the original): how far ahead a booking/request may be made.
        'horizon_days' => 365,
        // NEW (not in the original): reminders are sent when the appointment starts within this many hours.
        'reminder_hours_before' => 24,
        // Phone/in-person booking screen: which choice is pre-selected ('confirm' or 'pending'). The receptionist always chooses explicitly.
        'phone_booking_default' => env('PHONE_BOOKING_DEFAULT', 'confirm'),
    ],
    /*
    | Milestone 8 - OPD queue, reminders. Every number below is a NEW design choice (the original
    | Flask source was not available), documented here.
    */
    'opd' => [
        // Stored value => label. The first three are the legacy enum values; follow_up and special_assistance were added additively.
        'priorities' => ['normal' => 'Standard', 'priority' => 'Priority', 'urgent' => 'Urgent', 'follow_up' => 'Follow-up', 'special_assistance' => 'Special assistance'],
        // Lower = called first. Ties are broken by token number (arrival order). Clinics may tune this; nothing is classified automatically.
        'priority_rank' => ['urgent' => 0, 'priority' => 1, 'special_assistance' => 2, 'follow_up' => 3, 'normal' => 4],
        // A scheduled patient who checks in later than this after their slot is shown as "late" (they keep their appointment).
        'late_grace_minutes' => 15,
        // Waiting longer than this raises a (deduplicated) queue alert for staff.
        'long_wait_minutes' => 60,
        // Browser polling interval for the live queue screens.
        'poll_seconds' => 15,
    ],

    'reminders' => [
        // Patients may choose one of these lead times in their notification settings; the default is appointments.reminder_hours_before.
        'lead_hour_choices' => [2, 6, 12, 24, 48],
        // An UPCOMING reminder that is still not acknowledged this many hours before the visit is escalated.
        'escalate_hours_before' => 6,
        'max_attempts' => 3,
        // Minutes to wait before attempt 2, 3, ...
        'retry_backoff_minutes' => [5, 30, 120],
        // Avoid excessive notifications: at most this many reminder/escalation messages per user per day (confirmations are exempt).
        'max_per_user_per_day' => 4,
    ],

];

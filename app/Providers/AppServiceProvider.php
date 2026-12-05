<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Global view helpers (desk_route, ...). Loaded here as well as via composer "autoload.files", so the app works even if `composer dump-autoload` was not re-run after updating.
        require_once app_path('Support/helpers.php');

        // Same CSRF middleware as before (still listed under its stock name on every route); only its XSRF-TOKEN cookie is named per role.
        $this->app->bind(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, \App\Http\Middleware\RoleAwareForgeryProtection::class);

        // The queue service carries per-request context for the status listener, so it must be one shared instance.
        $this->app->singleton(\App\Services\Queue\OpdQueueService::class);
        $this->app->scoped(\App\Services\Clinics\ClinicWorkflow::class);

        // Interaction data source. Swap this binding (or config) to plug in a licensed provider.
        $this->app->bind(\App\Services\Clinical\Interactions\InteractionProvider::class, fn () => match (config('clinicconnect.clinical.interaction_provider', 'local')) {
            'local' => new \App\Services\Clinical\Interactions\LocalCatalogueProvider,
            // 'none' = explicitly no provider (every check reports "unavailable"). 'external' needs an APPROVED vendor adapter class + credentials;
            // without them it degrades to the same safe "unavailable" provider instead of failing or guessing.
            'none' => new \App\Services\Clinical\Interactions\UnconfiguredProvider,
            'external' => $this->externalProvider(),
            default => throw new \RuntimeException('Unknown interaction provider configured.'),
        });
    }

    private function externalProvider(): \App\Services\Clinical\Interactions\InteractionProvider
    {
        $cfg = (array) config('clinicconnect.clinical.external_provider', []);
        $adapterClass = (string) ($cfg['adapter'] ?? '');
        if ($adapterClass === '' || ! class_exists($adapterClass) || ! is_subclass_of($adapterClass, \App\Services\Clinical\Interactions\InteractionAdapter::class)) {
            return new \App\Services\Clinical\Interactions\UnconfiguredProvider('No approved vendor adapter is installed.');
        }
        if (($cfg['base_url'] ?? '') === '' || ($cfg['api_key'] ?? '') === '') {
            return new \App\Services\Clinical\Interactions\UnconfiguredProvider('The external provider URL or API key is not configured.');
        }

        return new \App\Services\Clinical\Interactions\ExternalHttpProvider($this->app->make($adapterClass), (string) $cfg['base_url'], (string) $cfg['api_key'], max(1, (int) ($cfg['timeout'] ?? 5)));
    }

    /** Rate-limiter keys must survive hostile input such as `email[]=x` (an array cast to string raises an error). */
    private function scalar(mixed $v): string
    {
        return is_string($v) ? $v : '';
    }

    public function boot(): void
    {
        // Independent role sessions: while a request runs inside a role context, every generated app URL that is not
        // already role-prefixed becomes /{role}/_/..., so the next click, form post or fetch stays in the same role's session.
        \Illuminate\Support\Facades\URL::formatPathUsing(fn (string $path) => \App\Support\RoleContext::scopePath($path, \App\Support\RoleContext::fromRequest()));

        // Refuses to boot in production with debug output on or an insecure session cookie.
        // No-op outside production; see App\Support\ProductionSafetyCheck. Scoped to HTTP
        // requests only (not console): a fresh `composer install` runs `artisan
        // package:discover` before any .env file exists, and with no .env, Laravel's own
        // default is APP_ENV=production (config/app.php) with SESSION_SECURE_COOKIE unset -
        // which would make this guard throw during ordinary installation, on every artisan
        // command, for every developer, before they ever have a chance to create .env. Console
        // commands (migrations, package discovery, queue workers, `artisan serve` in local dev)
        // never serve an HTTP response to a browser, so they carry none of the risk this guard
        // exists for (a patient's browser receiving a stack trace or a non-secure cookie); only
        // actual HTTP requests do, and those still go through boot() - and this check - on every
        // request, unaffected by this change.
        if (! $this->app->runningInConsole()) {
            \App\Support\ProductionSafetyCheck::assert(
                (string) config('app.env'),
                (bool) config('app.debug'),
                config('session.secure'),
            );
        }

        // Every eligible doctor gets a QR profile as soon as the doctor row exists. Best effort: it must never block creating a doctor
        // (the profile is also created lazily on first use and by `php artisan doctors:ensure-qr`).
        \App\Models\Doctor::created(function (\App\Models\Doctor $d) {
            try {
                $this->app->make(\App\Services\Doctor\DoctorQrService::class)->ensure($d);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('QR profile not created', ['doctor' => $d->id, 'exception' => $e::class]);
            }
        });

        Paginator::useBootstrapFive();
        \Illuminate\Support\Facades\Blade::directive('money', fn ($e) => "<?php echo e(\\App\\Support\\Money::format({$e})); ?>");
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Payment::class, \App\Policies\InvoicePolicy::class);   // receipts: same rules as the invoice

        // New passwords: at least 10 chars, mixed case, a number. (Original rule was only >= 8;
        // existing 8-character passwords still work for login.)
        Password::defaults(fn () => Password::min(10)->mixedCase()->numbers());

        // Login: 5/min per identifier+IP, 30/min per IP, 30/hour per identifier (distributed guessing).
        RateLimiter::for('login', function (Request $request) {
            $id = Str::lower($this->scalar($request->input('email') ?? $request->input('staff_id')));

            return [
                Limit::perMinute(5)->by('login:'.$id.'|'.$request->ip()),
                Limit::perMinute(30)->by('login-ip:'.$request->ip()),
                Limit::perHour(30)->by('login-id:'.$id),
            ];
        });
        // Milestone 11 ID recovery: per e-mail+IP, per IP, and per target e-mail across all IPs (stops mail-bombing one address).
        RateLimiter::for('id-recovery', fn (Request $r) => [
            Limit::perMinute(3)->by('idrec:'.Str::lower($this->scalar($r->input('email'))).'|'.$r->ip()),
            Limit::perHour(20)->by('idrec-ip:'.$r->ip()),
            Limit::perHour(5)->by('idrec-target:'.Str::lower($this->scalar($r->input('email')))),
        ]);
        RateLimiter::for('id-recovery-use', fn (Request $r) => Limit::perMinute(20)->by('idrec-use:'.$r->ip()));
        RateLimiter::for('video', function (Request $r) {
            $a = $r->route('appointment');

            return Limit::perMinute(240)->by('video:'.($r->user()?->id ?? $r->ip()).':'.(is_object($a) ? $a->getKey() : $this->scalar($a)));
        });
        RateLimiter::for('locale-change', fn (Request $r) => Limit::perMinute(30)->by('locale:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('register', fn (Request $r) => Limit::perHour(10)->by('register:'.$r->ip()));
        RateLimiter::for('password-reset', fn (Request $r) => [
            Limit::perMinute(3)->by('pwreset:'.Str::lower($this->scalar($r->input('email'))).'|'.$r->ip()),
            Limit::perHour(20)->by('pwreset-ip:'.$r->ip()),
        ]);
        RateLimiter::for('password-change', fn (Request $r) => Limit::perMinute(5)->by('pwchange:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('otp', fn (Request $r) => Limit::perMinute(10)->by('otp:'.sha1((string) $r->session()->get('2fa.pending')).'|'.$r->ip()));
        // Appointment actions: generous for people, tight enough to stop scripted slot-grabbing.
        RateLimiter::for('appointment-actions', fn (Request $r) => Limit::perMinute(30)->by('appt-act:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('appointment-lookups', fn (Request $r) => Limit::perMinute(120)->by('appt-look:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('discovery', fn (Request $r) => Limit::perMinute(90)->by('disc:'.($r->user()?->id ?? $r->ip())));
        // Patient look-ups by receptionists expose personal data: keep scripted harvesting slow.
        RateLimiter::for('patient-search', fn (Request $r) => Limit::perMinute(30)->by('psearch:'.($r->user()?->id ?? $r->ip())));
        // Clinical writes (vitals, diagnoses, prescriptions, notes): per user.
        RateLimiter::for('patient-extras', fn (Request $r) => Limit::perMinute(30)->by('pextras:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('sos-actions', fn (Request $r) => Limit::perMinute(6)->by('sos:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('voice-upload', fn (Request $r) => Limit::perMinute(10)->by('voice:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('protected-records', fn (Request $r) => Limit::perMinute(60)->by('prot:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('clinical-actions', fn (Request $r) => Limit::perMinute(60)->by('clin-act:'.($r->user()?->id ?? $r->ip())));
        // Billing writes (invoices, payments, refunds, approvals): per user.
        RateLimiter::for('billing-actions', fn (Request $r) => Limit::perMinute(60)->by('bill-act:'.($r->user()?->id ?? $r->ip())));
        // OPD queue actions (check-in, call, status changes): per user.
        RateLimiter::for('opd-actions', fn (Request $r) => Limit::perMinute(90)->by('opd-act:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('notification-actions', fn (Request $r) => Limit::perMinute(120)->by('notif-act:'.($r->user()?->id ?? $r->ip())));
        RateLimiter::for('locations', fn (Request $r) => Limit::perMinute(60)->by('loc:'.$r->ip()));
        // Milestone 9: admin management writes (application review, document verification, staff/permission changes, alert actions).
        RateLimiter::for('admin-management-actions', fn (Request $r) => Limit::perMinute(60)->by('admin-mgmt:'.($r->user()?->id ?? $r->ip())));
        // Document uploads specifically: smaller, since each one hits disk I/O.
        RateLimiter::for('document-uploads', fn (Request $r) => Limit::perMinute(20)->by('doc-up:'.($r->user()?->id ?? $r->ip())));
    }
}

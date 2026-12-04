<?php

namespace App\Models;

use App\Notifications\ResetPasswordLink;
use Illuminate\Auth\Passwords\CanResetPassword as CanResetPasswordTrait;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Notification as NotificationFacade;

/** Table `users` (original ClinicConnect schema). */
class User extends Authenticatable implements CanResetPassword
{
    use CanResetPasswordTrait;

    public const ROLE_PATIENT = 'patient';
    public const ROLE_RECEPTIONIST = 'receptionist';
    public const ROLE_DOCTOR = 'doctor';
    public const ROLE_ADMIN = 'admin';

    /** The original schema stores the password hash in `password_hash`. */
    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /** Remember-me is intentionally not supported (no remember_token column in the original schema). */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /** Sends the hashed-token reset link (no Notifiable trait: it would clash with the `notifications` relation). */
    public function sendPasswordResetNotification($token): void
    {
        NotificationFacade::route('mail', $this->email)
            ->notify(new ResetPasswordLink($token));
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    protected $table = 'users';
    protected $primaryKey = 'id';

    /** Mass-assignment allow-list. Privileged/system columns are deliberately excluded where relevant. */
    protected $fillable = [
        'email',
        'phone',
        'preferred_language'
    ];

    protected $hidden = ['password_hash', 'password_changed_at', 'reset_token', 'reset_token_expires'];

    protected function casts(): array
    {
        return [
        'password_changed_at' => 'datetime',
        'is_active' => 'boolean',
        'reset_token_expires' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        ];
    }

    public function adminAlerts(): HasMany
    {
        return $this->hasMany(AdminAlert::class, 'resolved_by_admin_id', 'id');
    }

    public function adminComments(): HasMany
    {
        return $this->hasMany(AdminComment::class, 'author_admin_id', 'id');
    }

    public function applicationTimelineEvents(): HasMany
    {
        return $this->hasMany(ApplicationTimelineEvent::class, 'performed_by_admin_id', 'id');
    }

    public function dashboardWidgetPrefs(): HasMany
    {
        return $this->hasMany(DashboardWidgetPref::class, 'user_id', 'id');
    }

    public function doctorVerificationBadges(): HasMany
    {
        return $this->hasMany(DoctorVerificationBadge::class, 'granted_by_admin_id', 'id');
    }

    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class, 'user_id', 'id');
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class, 'user_id', 'id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'user_id', 'id');
    }

    public function otpCodes(): HasMany
    {
        return $this->hasMany(OtpCode::class, 'user_id', 'id');
    }

    public function patient(): HasOne
    {
        return $this->hasOne(Patient::class, 'user_id', 'id');
    }

    public function receptionist(): HasOne
    {
        return $this->hasOne(Receptionist::class, 'user_id', 'id');
    }

    public function twoFactorSetting(): HasOne
    {
        return $this->hasOne(TwoFactorSetting::class, 'user_id', 'id');
    }

    public function userPermissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermissionOverride::class, 'user_id', 'id');
    }
}

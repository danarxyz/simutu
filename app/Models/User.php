<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

/**
 * @method bool hasRole(string|array $roles, ?string $guard = null)
 * @method bool hasAnyRole(string|array $roles)
 * @method bool hasAllRoles(string|array $roles)
 */
#[Fillable(['name', 'username', 'nip', 'email', 'email_verified_at', 'password', 'auth_provider', 'sdm_user_id', 'phone_number', 'signature_path', 'is_active', 'wa_opt_out', 'wa_confirmed_at', 'wa_last_onboarding_sent_at'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use LogsActivity;
    use Notifiable;
    use SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('user')
            ->logOnly(['name', 'username', 'nip', 'email', 'email_verified_at', 'auth_provider', 'sdm_user_id', 'phone_number', 'is_active', 'is_superadmin'])
            ->logOnlyDirty()
            ->dontLogIfAttributesChangedOnly(['remember_token', 'updated_at']);
    }

    public function tapActivity(Activity $activity, string $_eventName): void
    {
        $activity->properties = $activity->properties->put('subject_label', "{$this->name} ({$this->nip})");
    }

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_superadmin' => 'boolean',
            'wa_opt_out' => 'boolean',
            'wa_confirmed_at' => 'datetime',
            'wa_last_onboarding_sent_at' => 'datetime',
            'locked_at' => 'datetime',
            'lock_expires_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'password_change_required' => 'boolean',
            'temp_password_set_at' => 'datetime',
            'temp_password_expires_at' => 'datetime',
            'last_password_reset_at' => 'datetime',
        ];
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->homePanelPath() === '/'.$panel->getId();
    }

    /**
     * Panel yang berhak diakses user ini, null bila tidak ada.
     * Satu-satunya sumber kebenaran untuk routing pasca-login.
     */
    public function homePanelPath(): ?string
    {
        if (! $this->is_active) {
            return null;
        }

        return match (true) {
            $this->hasAnyRole(['admin', 'manajemen']) => '/admin',
            $this->hasAnyRole(['pengisi_data_unit', 'penanggungjawab_unit']) => '/unit',
            default => null,
        };
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class)->withPivot('jabatan_ttd');
    }

    public function enteredInputs(): HasMany
    {
        return $this->hasMany(DailyInput::class, 'entered_by');
    }

    public function signatureRole(): HasOne
    {
        return $this->hasOne(SignatureRole::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /**
     * Akun ini ditautkan ke pegawai Sistem SDM, jadi masuknya lewat SSO
     * karyawan dan password SIMUTU-nya tidak pernah dipakai. Akun tanpa tautan
     * adalah jalur cadangan (admin darurat, akun pengembangan) dan masih masuk
     * lewat username + password.
     */
    public function isLinkedToSdm(): bool
    {
        return $this->sdm_user_id !== null;
    }

    /**
     * Admin yang boleh mengelola akun admin lain (ubah data, tautan SSO, reset
     * password). Penanda tanpa role `admin` tidak berarti apa-apa, supaya akun
     * yang sudah diturunkan perannya tidak diam-diam menyimpan wewenang ini.
     * `is_superadmin` sengaja tidak fillable: hanya `user:superadmin` yang
     * mengubahnya.
     */
    public function isSuperadmin(): bool
    {
        return (bool) $this->is_superadmin && $this->hasRole('admin');
    }

    public function isSoftLocked(): bool
    {
        return $this->lock_type === 'soft'
            && $this->lock_expires_at !== null
            && $this->lock_expires_at->isFuture();
    }

    public function isHardLocked(): bool
    {
        return $this->lock_type === 'hard';
    }

    public function requiresPasswordChange(): bool
    {
        return (bool) $this->password_change_required;
    }

    public function hasTempPasswordExpired(): bool
    {
        return $this->temp_password_set_at !== null
            && $this->temp_password_expires_at !== null
            && $this->temp_password_expires_at->isPast()
            && $this->password_change_required;
    }

    public function softLockMinutesRemaining(): int
    {
        if (! $this->isSoftLocked()) {
            return 0;
        }

        return (int) now()->diffInMinutes($this->lock_expires_at, absolute: false);
    }
}

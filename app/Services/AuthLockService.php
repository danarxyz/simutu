<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AuthLockService
{
    private int $softLockThreshold;

    private int $adminAlertAfterCycles;

    private int $softLockMinutes;

    public function __construct()
    {
        $this->softLockThreshold = (int) config('auth.soft_lock_threshold', 6);
        $this->adminAlertAfterCycles = (int) config('auth.alert_after_soft_cycles', 3);
        $this->softLockMinutes = (int) config('auth.soft_lock_minutes', 15);
    }

    public function generateTempPassword(): string
    {
        return 'SIMTMP'.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    public function recordFailedAttempt(User $user): void
    {
        $newCount = $user->failed_login_attempts + 1;

        if ($newCount >= $this->softLockThreshold) {
            $this->softLock($user);
        } else {
            $user->forceFill(['failed_login_attempts' => $newCount])->save();
        }
    }

    public function softLock(User $user): void
    {
        $newSoftLockCount = $user->soft_lock_count + 1;

        $user->forceFill([
            'failed_login_attempts' => $this->softLockThreshold,
            'soft_lock_count' => $newSoftLockCount,
            'lock_type' => 'soft',
            'locked_at' => now(),
            'lock_expires_at' => now()->addMinutes($this->softLockMinutes),
        ])->save();
    }

    public function resetLock(User $user): void
    {
        $user->forceFill([
            'lock_type' => null,
            'locked_at' => null,
            'lock_expires_at' => null,
            'failed_login_attempts' => 0,
            'soft_lock_count' => 0,
        ])->save();
    }

    public function recordSuccessfulLogin(User $user): void
    {
        $user->forceFill([
            'failed_login_attempts' => 0,
            'soft_lock_count' => 0,
            'lock_type' => null,
            'locked_at' => null,
            'lock_expires_at' => null,
            'last_login_at' => now(),
        ])->save();
    }

    /**
     * A successful password confirmation is not a new login. Clear only the
     * progressive failure counter so the audit field last_login_at keeps its
     * real meaning.
     */
    public function recordSuccessfulReauthentication(User $user): void
    {
        $user->forceFill(['failed_login_attempts' => 0])->save();
    }

    /**
     * The only brute-force limit on signature confirmation in Antrian TTD
     * (ExportPreview adds a per-IP limiter on top). Being database-level, it
     * follows the account across signatures, browser sessions, and IP
     * addresses, and it counts only failures, so signing a long queue with the
     * right password is never blocked.
     */
    public function recordFailedReauthentication(User $user, int $threshold = 5): void
    {
        $this->recordFailedAttempt($user);
        $user->refresh();

        if (! $user->isSoftLocked() && $user->failed_login_attempts >= $threshold) {
            $this->softLock($user);
        }
    }

    public function resetPassword(User $user, User $admin): string
    {
        $temp = $this->generateTempPassword();

        $user->forceFill([
            'password' => Hash::make($temp),
            'password_change_required' => true,
            'temp_password_set_at' => now(),
            'temp_password_expires_at' => now()->addDays(30),
            'password_reset_count' => $user->password_reset_count + 1,
            'last_password_reset_at' => now(),
            'failed_login_attempts' => 0,
            'soft_lock_count' => 0,
            'lock_type' => null,
            'locked_at' => null,
            'lock_expires_at' => null,
        ])->save();

        activity('auth')
            ->causedBy($admin)
            ->performedOn($user)
            ->withProperties([
                'reset_by' => $admin->id,
                'reset_count' => $user->fresh()->password_reset_count,
                'wa_sent' => filled($user->phone_number),
            ])
            ->log('password_reset_by_admin');

        return $temp;
    }

    public function forcePasswordChange(User $user, User $admin): void
    {
        $user->forceFill([
            'password_change_required' => true,
            'password_reset_count' => $user->password_reset_count + 1,
            'last_password_reset_at' => now(),
        ])->save();

        activity('auth')
            ->causedBy($admin)
            ->performedOn($user)
            ->withProperties([
                'forced_by' => $admin->id,
                'reset_count' => $user->fresh()->password_reset_count,
            ])
            ->log('force_password_change');
    }

    public function shouldAlertAdmin(User $user): bool
    {
        return $user->soft_lock_count >= $this->adminAlertAfterCycles;
    }
}

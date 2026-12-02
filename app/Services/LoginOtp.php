<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\LoginOtpNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * Emailed one-time code required after a successful login.
 * Codes are stored hashed in the cache (no migration needed).
 */
class LoginOtp
{
    public const SESSION_PENDING = 'login_otp_pending';
    public const TTL_MINUTES     = 10;
    public const MAX_ATTEMPTS    = 5;
    public const RESEND_SECONDS  = 60;
    public const MAX_RESENDS     = 5;     // per hour

    public function send(User $user): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        Cache::put($this->key($user), [
            'hash'     => Hash::make($code),
            'attempts' => 0,
        ], now()->addMinutes(self::TTL_MINUTES));

        Cache::put($this->key($user, 'sent'), now()->timestamp, now()->addSeconds(self::RESEND_SECONDS));

        // count the codes sent this hour (resending does not give unlimited guesses)
        $sentKey = $this->key($user, 'sent_count');
        Cache::add($sentKey, 0, now()->addHour());
        Cache::increment($sentKey);

        $user->notify(new LoginOtpNotification($code, self::TTL_MINUTES));
    }

    public function canResend(User $user): bool
    {
        return ! Cache::has($this->key($user, 'sent'))
            && (int) Cache::get($this->key($user, 'sent_count'), 0) < self::MAX_RESENDS;
    }

    /** Seconds until "Resend code" is allowed again (0 = now). */
    public function resendIn(User $user): int
    {
        $sentAt = Cache::get($this->key($user, 'sent'));

        return is_int($sentAt) ? max(0, self::RESEND_SECONDS - (now()->timestamp - $sentAt)) : 0;
    }

    /** Returns true on success; false if wrong, expired or locked out. */
    public function verify(User $user, string $code): bool
    {
        // one check at a time per user, so parallel requests cannot get extra guesses
        try {
            return Cache::lock($this->key($user, 'lock'), 5)->block(3, fn () => $this->check($user, $code));
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            return false;
        }
    }

    private function check(User $user, string $code): bool
    {
        $data = Cache::get($this->key($user));

        if (! $data || $data['attempts'] >= self::MAX_ATTEMPTS) {
            return false;
        }

        if (! Hash::check($code, $data['hash'])) {
            $data['attempts']++;
            Cache::put($this->key($user), $data, now()->addMinutes(self::TTL_MINUTES));

            return false;
        }

        Cache::forget($this->key($user));

        return true;
    }

    public function attemptsLeft(User $user): int
    {
        $data = Cache::get($this->key($user));

        return $data ? max(0, self::MAX_ATTEMPTS - $data['attempts']) : 0;
    }

    private function key(User $user, string $suffix = 'code'): string
    {
        return "login_otp:{$user->getKey()}:{$suffix}";
    }
}

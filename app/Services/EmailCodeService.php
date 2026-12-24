<?php

namespace App\Services;

use App\Mail\VerificationCodeMail;
use App\Models\CustomerEmailCode;
use Illuminate\Support\Facades\Mail;

class EmailCodeService
{
    public const CODE_TTL_MINUTES   = 10;
    public const MAX_ATTEMPTS       = 5;
    public const RESEND_SECONDS     = 60;
    public const MAX_PER_HOUR       = 5;

    /**
     * Check the per-email sending rate limits.
     *
     * @return string|null a user-facing error message when limited, null when sending is allowed
     */
    public function rateLimitMessage(string $email, string $type): ?string
    {
        $email = mb_strtolower($email);

        $latest = CustomerEmailCode::where('email', $email)
            ->where('type', $type)
            ->latest('created_at')
            ->first();

        if ($latest && $latest->created_at->gt(now()->subSeconds(self::RESEND_SECONDS))) {
            $wait = self::RESEND_SECONDS - (int) $latest->created_at->diffInSeconds(now());
            return "Please wait {$wait} seconds before requesting another code.";
        }

        $lastHour = CustomerEmailCode::where('email', $email)
            ->where('type', $type)
            ->where('created_at', '>', now()->subHour())
            ->count();

        if ($lastHour >= self::MAX_PER_HOUR) {
            return 'Too many codes requested. Please try again in an hour.';
        }

        return null;
    }

    /**
     * Create a new code for this email+type (cancelling any previous one) and email it.
     * Call rateLimitMessage() first.
     */
    public function send(string $email, string $type): void
    {
        $email = mb_strtolower($email);

        // Always random. A fixed code exists ONLY when EMAIL_TEST_CODE is set
        // explicitly (phpunit sets it; never set it on a real server).
        $code = config('services.email_codes.test_code')
            ?: (string) random_int(100000, 999999);

        // A new code cancels the previous code of the same type.
        CustomerEmailCode::where('email', $email)
            ->where('type', $type)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        CustomerEmailCode::create([
            'email'      => $email,
            'type'       => $type,
            'code_hash'  => hash('sha256', $code),
            'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
        ]);

        Mail::to($email)->send(new VerificationCodeMail($code));
    }

    /**
     * Verify a code. On success the code is marked used (single use).
     *
     * @return string|null a user-facing error message, or null when the code is valid
     */
    public function verify(string $email, string $type, string $code): ?string
    {
        $email = mb_strtolower($email);

        $record = CustomerEmailCode::where('email', $email)
            ->where('type', $type)
            ->whereNull('used_at')
            ->latest('created_at')
            ->first();

        if (! $record || $record->expires_at->isPast()) {
            return 'The code is invalid or has expired. Please request a new one.';
        }

        if ($record->attempts >= self::MAX_ATTEMPTS) {
            return 'Too many wrong attempts. Please request a new code.';
        }

        if (! hash_equals($record->code_hash, hash('sha256', $code))) {
            $record->increment('attempts');
            return 'The code is invalid.';
        }

        $record->update(['used_at' => now()]);

        return null;
    }
}

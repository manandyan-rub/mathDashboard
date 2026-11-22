<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP (RFC 6238) two-factor auth compatible with Google Authenticator,
 * Microsoft Authenticator, Authy, 1Password, etc.
 */
final class TwoFactorAuthenticator
{
    private const RECOVERY_CODE_COUNT = 8;

    public function __construct(private readonly Google2FA $engine = new Google2FA) {}

    public function generateSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    /** otpauth:// URI that authenticator apps read from the QR code. */
    public function otpauthUrl(User $user, string $secret): string
    {
        return $this->engine->getQRCodeUrl(
            (string) config('app.name', 'MathDash'),
            $user->email,
            $secret,
        );
    }

    public function qrCodeSvg(User $user, string $secret): string
    {
        $writer = new Writer(new ImageRenderer(
            new RendererStyle(220, 1),
            new SvgImageBackEnd,
        ));

        return $writer->writeString($this->otpauthUrl($user, $secret));
    }

    /**
     * Verify a 6-digit code. Allows one 30s step of clock drift either way
     * and rejects reusing a code that was already accepted (replay).
     */
    public function verify(User $user, string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $cacheKey = "2fa:last-timestamp:{$user->getKey()}";
        $lastTimestamp = Cache::get($cacheKey);

        $timestamp = $this->engine->verifyKeyNewer($secret, $code, $lastTimestamp, 1);

        if ($timestamp === false) {
            return false;
        }

        // verifyKeyNewer returns true (not a timestamp) when $lastTimestamp is null.
        $accepted = $timestamp === true ? $this->engine->getTimestamp() : $timestamp;
        Cache::put($cacheKey, $accepted, now()->addMinutes(5));

        return true;
    }

    /** @return Collection<int, string> */
    public function generateRecoveryCodes(): Collection
    {
        return Collection::times(
            self::RECOVERY_CODE_COUNT,
            fn () => Str::lower(Str::random(5).'-'.Str::random(5)),
        );
    }

    /** Consume a recovery code if it matches; each code works once. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $code = Str::lower(trim($code));
        $codes = collect($user->two_factor_recovery_codes ?? []);

        $match = $codes->first(fn (string $stored) => hash_equals($stored, $code));

        if ($match === null) {
            return false;
        }

        $user->forceFill([
            'two_factor_recovery_codes' => $codes->reject(fn ($stored) => $stored === $match)->values()->all(),
        ])->save();

        return true;
    }
}

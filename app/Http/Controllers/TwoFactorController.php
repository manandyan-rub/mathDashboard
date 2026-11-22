<?php

namespace App\Http\Controllers;

use App\Support\TwoFactorAuthenticator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Lets a signed-in user turn authenticator-app 2FA on and off.
 * Every step that changes the secret requires the current password.
 */
class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactorAuthenticator $twoFactor) {}

    /** Step 1: create a fresh (unconfirmed) secret and return its QR code. */
    public function setup(Request $request): JsonResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages([
                'password' => __('Two-factor authentication is already enabled.'),
            ]);
        }

        $secret = $this->twoFactor->generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return response()->json([
            'qr_svg' => $this->twoFactor->qrCodeSvg($user, $secret),
            'secret' => $secret,
            'otpauth_url' => $this->twoFactor->otpauthUrl($user, $secret),
        ]);
    }

    /** Step 2: prove the app is set up by entering a code; returns recovery codes. */
    public function confirm(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $user = $request->user();

        if ($user->two_factor_secret === null || $user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages([
                'code' => __('Start two-factor setup first.'),
            ]);
        }

        if (! $this->twoFactor->verify($user, $user->two_factor_secret, $validated['code'])) {
            throw ValidationException::withMessages([
                'code' => __('The code is invalid. Check the time on your phone and try again.'),
            ]);
        }

        $codes = $this->twoFactor->generateRecoveryCodes()->all();

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $codes,
        ])->save();

        return response()->json([
            'enabled' => true,
            'recovery_codes' => $codes,
        ]);
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        abort_unless($user->hasTwoFactorEnabled(), 422, __('Two-factor authentication is not enabled.'));

        $codes = $this->twoFactor->generateRecoveryCodes()->all();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return response()->json(['recovery_codes' => $codes]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $request->user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return response()->json(['enabled' => false]);
    }
}

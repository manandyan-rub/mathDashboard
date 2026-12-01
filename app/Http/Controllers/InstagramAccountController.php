<?php

namespace App\Http\Controllers;

use App\Models\InstagramAccount;
use App\Services\InstagramPublisher;
use App\Services\TikTokPublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Instagram and TikTok accounts. */
class InstagramAccountController extends Controller
{
    public function index(TikTokPublisher $tiktok): Response
    {
        return Inertia::render('Accounts/Index', [
            'accounts' => InstagramAccount::withCount('posts')->orderBy('platform')->orderBy('name')->get(),
            'canRefreshTokens' => (bool) (config('instagram.app_id') && config('instagram.app_secret')),
            'tiktokConfigured' => $tiktok->configured(),
            'tiktokRedirectUri' => $tiktok->redirectUri(),
            'tiktokImagePrefix' => rtrim(config('app.url'), '/').'/storage/posts/',
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Accounts/Form', ['account' => null, 'privacyLabels' => TikTokPublisher::PRIVACY_LABELS]);
    }

    public function store(Request $request, InstagramPublisher $publisher): RedirectResponse
    {
        $account = InstagramAccount::create([...$this->validated($request, true), 'platform' => InstagramAccount::INSTAGRAM]);

        return $this->verifyAndRedirect($account, $publisher, app(TikTokPublisher::class), 'Account added.');
    }

    public function edit(InstagramAccount $account): Response
    {
        return Inertia::render('Accounts/Form', ['account' => $account, 'privacyLabels' => TikTokPublisher::PRIVACY_LABELS]);
    }

    public function update(Request $request, InstagramAccount $account, InstagramPublisher $publisher, TikTokPublisher $tiktok): RedirectResponse
    {
        if ($account->isTikTok()) {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'brand' => ['nullable', 'string', 'max:40'],
                'active' => ['boolean'],
                'privacy_level' => ['required', Rule::in(array_keys(TikTokPublisher::PRIVACY_LABELS))],
                'disable_comment' => ['boolean'],
                'auto_add_music' => ['boolean'],
            ]);

            $account->update([
                ...collect($data)->only('name', 'brand', 'active')->all(),
                'settings' => [
                    ...($account->settings ?? []),
                    'privacy_level' => $data['privacy_level'],
                    'disable_comment' => $request->boolean('disable_comment'),
                    'auto_add_music' => $request->boolean('auto_add_music'),
                ],
            ]);

            return $this->verifyAndRedirect($account, $publisher, $tiktok, 'Account saved.');
        }

        $data = $this->validated($request, false);
        if (blank($data['access_token'] ?? null)) {
            unset($data['access_token']);
        }

        $account->update($data);

        return $this->verifyAndRedirect($account, $publisher, $tiktok, 'Account saved.');
    }

    public function destroy(InstagramAccount $account): RedirectResponse
    {
        $account->delete();

        return to_route('accounts.index')->with('success', 'Account removed.');
    }

    public function verify(InstagramAccount $account, InstagramPublisher $publisher, TikTokPublisher $tiktok): RedirectResponse
    {
        return $this->verifyAndRedirect($account, $publisher, $tiktok, null);
    }

    public function refreshToken(InstagramAccount $account, InstagramPublisher $publisher, TikTokPublisher $tiktok): RedirectResponse
    {
        try {
            if ($account->isTikTok()) {
                $account->update(['token_expires_at' => now()]); // force a refresh
                $tiktok->ensureFreshToken($account);
            } else {
                $result = $publisher->exchangeForLongLivedToken($account->access_token);
                $account->update([
                    'access_token' => $result['token'],
                    'token_expires_at' => $result['expires_in'] ? now()->addSeconds($result['expires_in']) : null,
                ]);
            }
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Token extended'.($account->token_expires_at ? ' until '.$account->token_expires_at->toDayDateTimeString() : '').'.');
    }

    /** Sends the browser to TikTok's sign-in page. */
    public function connectTikTok(Request $request, TikTokPublisher $tiktok): RedirectResponse|\Symfony\Component\HttpFoundation\Response
    {
        if (! $tiktok->configured()) {
            return back()->with('error', 'Set TIKTOK_CLIENT_KEY and TIKTOK_CLIENT_SECRET in .env first.');
        }

        $state = Str::random(40);
        $request->session()->put('tiktok_oauth_state', $state);

        return Inertia::location($tiktok->authorizeUrl($state));
    }

    /** TikTok sends the browser back here after sign-in. */
    public function tiktokCallback(Request $request, TikTokPublisher $tiktok): RedirectResponse
    {
        $expected = $request->session()->pull('tiktok_oauth_state');

        if ($request->filled('error')) {
            return to_route('accounts.index')->with('error', 'TikTok sign-in was cancelled: '.($request->input('error_description') ?: $request->input('error')));
        }

        if (! $expected || ! hash_equals($expected, (string) $request->input('state'))) {
            return to_route('accounts.index')->with('error', 'TikTok sign-in expired or did not match. Please try again.');
        }

        try {
            $tokens = $tiktok->exchangeCode((string) $request->input('code'));

            if (! str_contains($tokens['scope'] ?? '', 'video.publish')) {
                throw new \RuntimeException('Posting permission (video.publish) was not granted.');
            }

            $profile = $tiktok->userInfo($tokens['access_token']);

            $account = InstagramAccount::updateOrCreate(
                ['platform' => InstagramAccount::TIKTOK, 'ig_user_id' => $tokens['open_id']],
                [...$tiktok->tokenAttributes($tokens), 'name' => $profile['display_name'] ?: 'TikTok account', 'active' => true],
            );

            $info = $tiktok->creatorInfo($account);
            $options = $info['privacy_level_options'];
            $current = $account->setting('privacy_level');

            $account->update([
                'username' => $info['creator_username'],
                'settings' => [
                    ...($account->settings ?? []),
                    'privacy_options' => $options,
                    // Keep the chosen privacy if still allowed; otherwise the most private one.
                    'privacy_level' => in_array($current, $options, true) ? $current : (in_array('SELF_ONLY', $options, true) ? 'SELF_ONLY' : ($options[0] ?? 'SELF_ONLY')),
                    'avatar_url' => $info['creator_avatar_url'] ?? $profile['avatar_url'],
                    'disable_comment' => $account->setting('disable_comment', $info['comment_disabled']),
                    'auto_add_music' => $account->setting('auto_add_music', true),
                ],
            ]);
        } catch (Throwable $e) {
            return to_route('accounts.index')->with('error', $e->getMessage());
        }

        return to_route('accounts.edit', $account)->with('success', 'TikTok connected as @'.$account->username.'. Check who can see the posts below.');
    }

    private function verifyAndRedirect(InstagramAccount $account, InstagramPublisher $publisher, TikTokPublisher $tiktok, ?string $saved): RedirectResponse
    {
        $redirect = to_route('accounts.index');

        try {
            if ($account->isTikTok()) {
                $info = $tiktok->creatorInfo($account);
                $account->update([
                    'username' => $info['creator_username'],
                    'settings' => [...($account->settings ?? []), 'privacy_options' => $info['privacy_level_options']],
                ]);
                $username = $info['creator_username'];
            } else {
                $username = $publisher->verify($account)['username'];
                $account->update(['username' => $username]);
            }

            return $redirect->with('success', trim($saved.' Connected to @'.$username.'.'));
        } catch (Throwable $e) {
            $platform = $account->isTikTok() ? 'TikTok' : 'Instagram';

            return $redirect->with('error', trim("{$saved} {$platform} check failed: ".$e->getMessage()));
        }
    }

    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'ig_user_id' => ['required', 'regex:/^\d+$/', 'max:64'],
            'access_token' => [$creating ? 'required' : 'nullable', 'string', 'max:2048'],
            'brand' => ['nullable', 'string', 'max:40'],
            'token_expires_at' => ['nullable', 'date'],
            'active' => ['boolean'],
        ], [
            'ig_user_id.regex' => 'The Instagram account ID is a number, e.g. 17841400000000000.',
        ]);
    }
}

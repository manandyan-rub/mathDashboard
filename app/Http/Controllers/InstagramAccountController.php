<?php

namespace App\Http\Controllers;

use App\Models\InstagramAccount;
use App\Services\InstagramPublisher;
use App\Services\Social\Platforms;
use App\Services\Social\ThreadsPublisher;
use App\Services\Social\XPublisher;
use App\Services\TikTokPublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Accounts on every network: Instagram, TikTok, Facebook, Threads, Telegram, Bluesky, X. */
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
            'xConfigured' => app(XPublisher::class)->configured(),
            'xRedirectUri' => app(XPublisher::class)->redirectUri(),
        ]);
    }

    public function create(Request $request): Response
    {
        $platform = $request->query('platform', InstagramAccount::INSTAGRAM);
        abort_unless(in_array($platform, Platforms::MANUAL, true), 404);

        return Inertia::render('Accounts/Form', ['account' => null, 'platform' => $platform, 'privacyLabels' => TikTokPublisher::PRIVACY_LABELS]);
    }

    public function store(Request $request, InstagramPublisher $publisher): RedirectResponse
    {
        $request->mergeIfMissing(['platform' => InstagramAccount::INSTAGRAM]);
        $platform = $request->validate(['platform' => ['required', Rule::in(Platforms::MANUAL)]])['platform'];
        $data = $this->validated($request, $platform, null);

        $account = InstagramAccount::create([...$data, 'platform' => $platform]);

        return $this->verifyAndRedirect($account, $publisher, app(TikTokPublisher::class), 'Account added.');
    }

    public function edit(InstagramAccount $account): Response
    {
        return Inertia::render('Accounts/Form', ['account' => $account, 'platform' => $account->platform, 'privacyLabels' => TikTokPublisher::PRIVACY_LABELS]);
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

        $data = $this->validated($request, $account->platform, $account);
        if (blank($data['access_token'] ?? null)) {
            unset($data['access_token']);
        }

        // A new Bluesky app password: drop the old session.
        if ($account->platform === InstagramAccount::BLUESKY && isset($data['access_token'])) {
            $data['refresh_token'] = null;
            Cache::forget("bluesky-session:{$account->id}");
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
            } elseif ($account->platform === InstagramAccount::THREADS) {
                $result = app(ThreadsPublisher::class)->refreshToken($account);
                $account->update([
                    'access_token' => $result['token'],
                    'token_expires_at' => $result['expires_in'] ? now()->addSeconds($result['expires_in']) : null,
                ]);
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
                $who = '@'.$info['creator_username'];
            } elseif ($other = Platforms::publisher($account->platform)) {
                $profile = $other->verify($account);
                $account->update(['username' => $profile['username'] ?? $account->username]);
                $who = $profile['username'] ? '@'.$profile['username'] : ($profile['name'] ?? $account->name);
            } else {
                $username = $publisher->verify($account)['username'];
                $account->update(['username' => $username]);
                $who = '@'.$username;
            }

            return $redirect->with('success', trim($saved.' Connected to '.$who.'.'));
        } catch (Throwable $e) {
            return $redirect->with('error', trim("{$saved} {$account->platformLabel()} check failed: ".$e->getMessage()));
        }
    }

    /** Sends the browser to X's sign-in page (OAuth 2.0 with PKCE). */
    public function connectX(Request $request, XPublisher $x): RedirectResponse|\Symfony\Component\HttpFoundation\Response
    {
        if (! $x->configured()) {
            return back()->with('error', 'Set X_CLIENT_ID (and X_CLIENT_SECRET) in .env first.');
        }

        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put('x_oauth', ['state' => $state, 'verifier' => $verifier]);

        return Inertia::location($x->authorizeUrl($state, $verifier));
    }

    /** X sends the browser back here after sign-in. */
    public function xCallback(Request $request, XPublisher $x): RedirectResponse
    {
        $expected = $request->session()->pull('x_oauth');

        if ($request->filled('error')) {
            return to_route('accounts.index')->with('error', 'X sign-in was cancelled: '.($request->input('error_description') ?: $request->input('error')));
        }
        if (! $expected || ! hash_equals($expected['state'], (string) $request->input('state'))) {
            return to_route('accounts.index')->with('error', 'X sign-in expired or did not match. Please try again.');
        }

        try {
            $tokens = $x->exchangeCode((string) $request->input('code'), $expected['verifier']);
            $me = $x->me($tokens['access_token']);

            $account = InstagramAccount::query()->firstOrNew(['platform' => InstagramAccount::X, 'ig_user_id' => (string) $me['id']]);
            $account->fill([
                ...$x->tokenAttributes($tokens),
                'name' => $account->name ?: ($me['name'] ?? $me['username']),
                'username' => $me['username'],
                'active' => true,
                'settings' => ['strip_links' => true, ...($account->settings ?? [])],
            ])->save();
        } catch (Throwable $e) {
            return to_route('accounts.index')->with('error', $e->getMessage());
        }

        return to_route('accounts.edit', $account)->with('success', 'X connected as @'.$account->username.'.');
    }

    private function validated(Request $request, string $platform, ?InstagramAccount $account): array
    {
        $creating = $account === null;
        $common = [
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:40'],
            'active' => ['boolean'],
        ];
        $token = [$creating ? 'required' : 'nullable', 'string', 'max:2048'];

        $data = match ($platform) {
            InstagramAccount::FACEBOOK => $request->validate([...$common,
                'ig_user_id' => ['required', 'regex:/^\d+$/', 'max:64'],
                'access_token' => $token,
            ], ['ig_user_id.regex' => 'The Page ID is a number, e.g. 104000000000000.']),

            InstagramAccount::THREADS => $request->validate([...$common,
                'access_token' => $token,
                'token_expires_at' => ['nullable', 'date'],
            ]) + ($creating ? ['ig_user_id' => 'me'] : []),

            InstagramAccount::TELEGRAM => (function () use ($request, $common, $token) {
                $data = $request->validate([...$common,
                    'ig_user_id' => ['required', 'regex:/^(@[A-Za-z][A-Za-z0-9_]{3,}|-?\d+)$/', 'max:64'],
                    'access_token' => [...$token, 'nullable', 'regex:/^\d+:[A-Za-z0-9_-]{30,}$/'],
                    'silent' => ['boolean'],
                ], [
                    'ig_user_id.regex' => 'Use the channel\'s @name or its numeric ID (like -1001234567890).',
                    'access_token.regex' => 'A bot token looks like 123456789:AA… — copy it from @BotFather.',
                ]);
                unset($data['silent']);

                return $data;
            })(),

            InstagramAccount::BLUESKY => (function () use ($request, $common, $token) {
                $data = $request->validate([...$common,
                    'username' => ['required', 'string', 'max:253', 'regex:/^@?[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/'],
                    'access_token' => $token,
                    'pds' => ['nullable', 'url:https', 'max:255'],
                    'lang' => ['nullable', 'regex:/^[a-z]{2,3}$/'],
                ], ['username.regex' => 'Use the full handle, like yourname.bsky.social.']);
                $data['username'] = ltrim($data['username'], '@');
                unset($data['pds'], $data['lang']);

                return $data + ['ig_user_id' => $data['username']];
            })(),

            InstagramAccount::X => $request->validate([...$common, 'strip_links' => ['boolean']]),

            default => $request->validate([...$common,
                'ig_user_id' => ['required', 'regex:/^\d+$/', 'max:64'],
                'access_token' => $token,
                'token_expires_at' => ['nullable', 'date'],
            ], ['ig_user_id.regex' => 'The Instagram account ID is a number, e.g. 17841400000000000.']),
        };

        // Network-specific options live in settings.
        $settings = match ($platform) {
            InstagramAccount::TELEGRAM => ['silent' => $request->boolean('silent')],
            InstagramAccount::BLUESKY => ['pds' => $request->input('pds') ?: null, 'lang' => $request->input('lang') ?: null],
            InstagramAccount::X => ['strip_links' => $request->boolean('strip_links')],
            default => null,
        };
        unset($data['strip_links']);

        return $settings === null ? $data : $data + ['settings' => [...($account?->settings ?? []), ...$settings]];
    }
}

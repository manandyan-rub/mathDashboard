<?php

namespace App\Http\Controllers;

use App\Models\InstagramAccount;
use App\Services\InstagramPublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class InstagramAccountController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Accounts/Index', [
            'accounts' => InstagramAccount::withCount('posts')->orderBy('name')->get(),
            'canRefreshTokens' => (bool) (config('instagram.app_id') && config('instagram.app_secret')),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Accounts/Form', ['account' => null]);
    }

    public function store(Request $request, InstagramPublisher $publisher): RedirectResponse
    {
        $account = InstagramAccount::create($this->validated($request, true));

        return $this->verifyAndRedirect($account, $publisher, 'Account added.');
    }

    public function edit(InstagramAccount $account): Response
    {
        return Inertia::render('Accounts/Form', ['account' => $account]);
    }

    public function update(Request $request, InstagramAccount $account, InstagramPublisher $publisher): RedirectResponse
    {
        $data = $this->validated($request, false);
        if (blank($data['access_token'] ?? null)) {
            unset($data['access_token']);
        }

        $account->update($data);

        return $this->verifyAndRedirect($account, $publisher, 'Account saved.');
    }

    public function destroy(InstagramAccount $account): RedirectResponse
    {
        $account->delete();

        return to_route('accounts.index')->with('success', 'Account removed.');
    }

    public function verify(InstagramAccount $account, InstagramPublisher $publisher): RedirectResponse
    {
        return $this->verifyAndRedirect($account, $publisher, null);
    }

    public function refreshToken(InstagramAccount $account, InstagramPublisher $publisher): RedirectResponse
    {
        try {
            $result = $publisher->exchangeForLongLivedToken($account->access_token);
            $account->update([
                'access_token' => $result['token'],
                'token_expires_at' => $result['expires_in'] ? now()->addSeconds($result['expires_in']) : null,
            ]);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Token extended'.($account->token_expires_at ? ' until '.$account->token_expires_at->toFormattedDateString() : '').'.');
    }

    private function verifyAndRedirect(InstagramAccount $account, InstagramPublisher $publisher, ?string $saved): RedirectResponse
    {
        $redirect = to_route('accounts.index');

        try {
            $profile = $publisher->verify($account);
            $account->update(['username' => $profile['username']]);

            return $redirect->with('success', trim($saved.' Connected to @'.$profile['username'].'.'));
        } catch (Throwable $e) {
            return $redirect->with('error', trim($saved.' Instagram check failed: '.$e->getMessage()));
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

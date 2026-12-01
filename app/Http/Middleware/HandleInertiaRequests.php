<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            'appName' => config('app.name'),
            'sidebar' => fn () => $request->user() ? [
                'pending' => \App\Models\Post::where('status', \App\Enums\PostStatus::Pending)->count(),
                'failed' => \App\Models\Post::where('status', \App\Enums\PostStatus::Failed)->count(),
                'accounts' => \App\Models\InstagramAccount::orderBy('platform')->orderBy('name')->get(['id', 'platform', 'name', 'username', 'active']),
            ] : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}

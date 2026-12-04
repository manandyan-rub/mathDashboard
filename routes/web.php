<?php

use App\Http\Controllers\CustomPostController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\FeedItemController;
use App\Http\Controllers\InstagramAccountController;
use App\Http\Controllers\LayoutController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReelController;
use App\Http\Controllers\RuleController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

// Public legal pages (needed by TikTok / Meta app reviews).
$legal = fn (string $page) => fn () => Inertia::render("Legal/{$page}", [
    'contact' => config('app.contact_email'),
    'updated' => 'December 2, 2026',
    'appUrl' => rtrim(config('app.url'), '/'),
]);
Route::get('/terms', $legal('Terms'))->name('legal.terms');
Route::get('/privacy', $legal('Privacy'))->name('legal.privacy');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::post('/feeds/preview', [FeedController::class, 'preview'])->name('feeds.preview');
    Route::post('/feeds/{feed}/check', [FeedController::class, 'check'])->name('feeds.check');
    Route::resource('feeds', FeedController::class)->except('show');

    Route::get('/items', [FeedItemController::class, 'index'])->name('items.index');
    Route::post('/items/{item}/posts', [FeedItemController::class, 'createPost'])->name('items.posts.store');

    Route::post('/accounts/tiktok/connect', [InstagramAccountController::class, 'connectTikTok'])->name('accounts.tiktok.connect');
    Route::get('/accounts/tiktok/callback', [InstagramAccountController::class, 'tiktokCallback'])->name('accounts.tiktok.callback');
    Route::post('/accounts/x/connect', [InstagramAccountController::class, 'connectX'])->name('accounts.x.connect');
    Route::get('/accounts/x/callback', [InstagramAccountController::class, 'xCallback'])->name('accounts.x.callback');
    Route::post('/accounts/{account}/verify', [InstagramAccountController::class, 'verify'])->name('accounts.verify');
    Route::post('/accounts/{account}/refresh-token', [InstagramAccountController::class, 'refreshToken'])->name('accounts.refresh-token');
    Route::resource('accounts', InstagramAccountController::class)->except('show');

    Route::post('/layouts/preview', [LayoutController::class, 'preview'])->name('layouts.preview');
    Route::get('/layouts/assets', [LayoutController::class, 'assets'])->name('layouts.assets.index');
    Route::post('/layouts/assets', [LayoutController::class, 'storeAsset'])->name('layouts.assets.store');
    Route::post('/layouts/import-sport', [LayoutController::class, 'importSport'])->name('layouts.import-sport');
    Route::post('/layouts/import-chess', [LayoutController::class, 'importChess'])->name('layouts.import-chess');
    Route::get('/layouts/{layout}/thumbnail', [LayoutController::class, 'thumbnail'])->name('layouts.thumbnail');
    Route::resource('layouts', LayoutController::class)->except('show');

    Route::resource('rules', RuleController::class)->except('show');

    Route::get('/posts/custom', [CustomPostController::class, 'create'])->name('posts.custom');
    Route::post('/posts/custom', [CustomPostController::class, 'store'])->name('posts.custom.store');
    Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
    Route::get('/posts/{post}/studio', [PostController::class, 'studio'])->name('posts.studio');
    Route::post('/posts/{post}/reel/script', [ReelController::class, 'script'])->name('posts.reel.script');
    Route::post('/posts/{post}/reel', [ReelController::class, 'store'])->name('posts.reel.store');
    Route::post('/posts/{post}/reel/publish', [ReelController::class, 'publish'])->name('posts.reel.publish');
    Route::get('/posts/{post}/download', [ReelController::class, 'download'])->name('posts.download');
    Route::post('/posts/{post}/photos', [PostController::class, 'uploadPhoto'])->name('posts.photos.store');
    Route::patch('/posts/{post}', [PostController::class, 'update'])->name('posts.update');
    Route::post('/posts/{post}/publish', [PostController::class, 'publish'])->name('posts.publish');
    Route::get('/posts/{post}/tiktok', [PostController::class, 'tiktokInfo'])->name('posts.tiktok');
    Route::post('/posts/{post}/regenerate', [PostController::class, 'regenerate'])->name('posts.regenerate');
    Route::post('/posts/{post}/ai', [PostController::class, 'designWithAi'])->name('posts.ai');
    Route::delete('/posts/{post}', [PostController::class, 'destroy'])->name('posts.destroy');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

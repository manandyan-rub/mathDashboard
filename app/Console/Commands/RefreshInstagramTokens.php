<?php

namespace App\Console\Commands;

use App\Models\InstagramAccount;
use App\Services\InstagramPublisher;
use App\Services\Social\ThreadsPublisher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('instagram:refresh-tokens {--days=10 : Refresh tokens expiring within this many days}')]
#[Description('Extend Instagram tokens (needs FACEBOOK_APP_ID / FACEBOOK_APP_SECRET) and Threads tokens before they expire')]
class RefreshInstagramTokens extends Command
{
    public function handle(InstagramPublisher $publisher, ThreadsPublisher $threads): int
    {
        $instagramReady = config('instagram.app_id') && config('instagram.app_secret');
        if (! $instagramReady) {
            $this->warn('FACEBOOK_APP_ID / FACEBOOK_APP_SECRET are not set; skipping Instagram.');
        }

        // Only these networks use 60-day tokens; TikTok and X renew themselves when posting.
        $accounts = InstagramAccount::query()
            ->where('active', true)
            ->whereIn('platform', array_filter([$instagramReady ? InstagramAccount::INSTAGRAM : null, InstagramAccount::THREADS]))
            ->whereNotNull('token_expires_at')
            ->where('token_expires_at', '<=', now()->addDays((int) $this->option('days')))
            ->get();

        foreach ($accounts as $account) {
            try {
                $result = $account->platform === InstagramAccount::THREADS
                    ? $threads->refreshToken($account)
                    : $publisher->exchangeForLongLivedToken($account->access_token);
                $account->update([
                    'access_token' => $result['token'],
                    'token_expires_at' => $result['expires_in'] ? now()->addSeconds($result['expires_in']) : null,
                ]);
                $this->info("{$account->name}: token refreshed.");
            } catch (Throwable $e) {
                $this->error("{$account->name}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}

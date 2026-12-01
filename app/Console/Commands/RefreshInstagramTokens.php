<?php

namespace App\Console\Commands;

use App\Models\InstagramAccount;
use App\Services\InstagramPublisher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('instagram:refresh-tokens {--days=10 : Refresh tokens expiring within this many days}')]
#[Description('Extend Instagram access tokens before they expire (needs FACEBOOK_APP_ID / FACEBOOK_APP_SECRET)')]
class RefreshInstagramTokens extends Command
{
    public function handle(InstagramPublisher $publisher): int
    {
        if (! config('instagram.app_id') || ! config('instagram.app_secret')) {
            $this->warn('FACEBOOK_APP_ID / FACEBOOK_APP_SECRET are not set; skipping.');

            return self::SUCCESS;
        }

        $accounts = InstagramAccount::query()
            ->where('active', true)
            ->whereNotNull('token_expires_at')
            ->where('token_expires_at', '<=', now()->addDays((int) $this->option('days')))
            ->get();

        foreach ($accounts as $account) {
            try {
                $result = $publisher->exchangeForLongLivedToken($account->access_token);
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

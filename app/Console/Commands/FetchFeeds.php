<?php

namespace App\Console\Commands;

use App\Models\Feed;
use App\Services\FeedImporter;
use App\Services\StoryPoster;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('feeds:fetch {feed? : Only this feed ID}')]
#[Description('Check active RSS feeds for new items and create Instagram posts from them')]
class FetchFeeds extends Command
{
    public function handle(FeedImporter $importer, StoryPoster $stories): int
    {
        $feeds = Feed::query()->active()
            ->when($this->argument('feed'), fn ($q, $id) => $q->whereKey($id))
            ->get();

        foreach ($feeds as $feed) {
            $result = $importer->import($feed->refresh());
            $this->line(sprintf(
                '%s: %d new item(s), %d post(s)%s',
                $feed->name,
                $result['new'],
                $result['posts'],
                $feed->last_error ? ' — error: '.$feed->last_error : '',
            ));
        }

        $storyPosts = $stories->postReady();
        if ($storyPosts) {
            $this->line("Stories: {$storyPosts} post(s) combining several sources");
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['story_id', 'guid', 'url', 'title', 'summary', 'body', 'image_url', 'photos', 'video_url', 'published_at', 'embedding'])]
class FeedItem extends Model
{
    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'photos' => 'array',
            'embedding' => 'array',
        ];
    }

    /** Embeddings are large; keep them out of pages and JSON. */
    protected $hidden = ['embedding'];

    public function story(): BelongsTo
    {
        return $this->belongsTo(Story::class);
    }

    public function feed(): BelongsTo
    {
        return $this->belongsTo(Feed::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * Photos that can go on slides: the main photo, every photo of the post
     * (Telegram albums) and photos inside the article text.
     *
     * @return list<string>
     */
    public function availablePhotos(int $limit = 12): array
    {
        $urls = [$this->image_url, ...($this->photos ?? [])];

        preg_match_all('/<img\b[^>]*\b(?:data-src|src)=["\']([^"\']+)["\']/i', (string) $this->body, $m);
        foreach ($m[1] as $src) {
            $url = \App\Services\ImageUrlUpgrader::upgrade(\App\Services\UrlResolver::resolve($this->url, html_entity_decode($src)));
            if (preg_match('#^https?://#i', $url) && ! preg_match('#\.(svg|gif)(\?|$)|logo|icon|avatar|sprite|pixel#i', $url)) {
                $urls[] = $url;
            }
        }

        return array_slice(array_values(array_unique(array_filter($urls))), 0, $limit);
    }
}

<?php

namespace App\Services\Social;

use App\Models\InstagramAccount;
use App\Models\Post;

/** Publishes posts to one social network. */
interface Publisher
{
    /**
     * Checks the account's login and fills in its username (and ID where
     * the network gives one).
     *
     * @return array{username: ?string, name: ?string}
     */
    public function verify(InstagramAccount $account): array;

    /**
     * @return array{id: string, permalink: ?string, note?: ?string}
     */
    public function publish(InstagramAccount $account, Post $post): array;

    /** Removes a published post from the network. */
    public function delete(InstagramAccount $account, Post $post): void;
}

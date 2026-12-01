<?php

namespace App\Enums;

enum PostStatus: string
{
    /** Waiting for a person to approve it. */
    case Pending = 'pending';

    /** Approved; a publish job is queued. */
    case Queued = 'queued';

    case Publishing = 'publishing';
    case Published = 'published';
    case Failed = 'failed';

    public function canPublish(): bool
    {
        return in_array($this, [self::Pending, self::Failed], true);
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Pending, self::Failed], true);
    }
}

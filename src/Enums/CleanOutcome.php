<?php

declare(strict_types=1);

namespace Core45\ContentCleaner\Enums;

enum CleanOutcome: string
{
    /** The sidecar answered and changed nothing -- the payload was already clean. */
    case Unchanged = 'unchanged';

    /** The sidecar answered and removed or rewrote at least one character. */
    case Cleaned = 'cleaned';

    /** No call was made: the cheap local check found nothing worth sending. */
    case Skipped = 'skipped';

    /** The package is switched off for this environment. */
    case Disabled = 'disabled';

    /** The sidecar failed and fail_open returned the input untouched. */
    case Failed = 'failed';

    /** Did this payload actually pass through the cleaner successfully? */
    public function isVerified(): bool
    {
        return $this === self::Unchanged || $this === self::Cleaned;
    }
}

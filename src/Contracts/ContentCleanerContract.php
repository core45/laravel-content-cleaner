<?php

declare(strict_types=1);

namespace Core45\ContentCleaner\Contracts;

use Core45\ContentCleaner\DTO\CleanResult;
use Core45\ContentCleaner\Enums\CleanOutcome;

/**
 * The seam the host application depends on.
 *
 * Bind a null implementation in tests, or swap the sidecar for an in-process
 * cleaner later, without touching a single call site.
 */
interface ContentCleanerContract
{
    /**
     * Remove invisible-Unicode marks from a text payload.
     *
     * Implementations must be fail-open by default: an unreachable backend
     * returns the input unchanged with a {@see CleanOutcome::Failed}
     * outcome rather than throwing, so content generation never dies because a
     * post-processor is down.
     *
     * @param  bool  $isHtml  true for rich-editor fragments; enables entity handling
     */
    public function clean(string $text, bool $isHtml = false): CleanResult;

    /**
     * Cheap local check with no network call. False means the payload carries
     * nothing this cleaner would change.
     */
    public function needsCleaning(string $text): bool;
}

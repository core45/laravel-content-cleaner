<?php

declare(strict_types=1);

namespace Core45\ContentCleaner\Exceptions;

use RuntimeException;

/**
 * Thrown only when `fail_open` is disabled. With the default configuration the
 * services swallow this and return the payload untouched.
 */
final class CleanerUnavailableException extends RuntimeException
{
    public static function transport(string $reason): self
    {
        return new self("content cleaner sidecar unreachable: {$reason}");
    }

    public static function badResponse(string $reason): self
    {
        return new self("content cleaner sidecar returned an unusable response: {$reason}");
    }
}

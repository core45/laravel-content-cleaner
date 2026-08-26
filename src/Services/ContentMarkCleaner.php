<?php

declare(strict_types=1);

namespace Core45\ContentCleaner\Services;

use Core45\ContentCleaner\Contracts\ContentCleanerContract;
use Core45\ContentCleaner\DTO\CleanResult;
use Core45\ContentCleaner\Enums\CleanOutcome;
use Core45\ContentCleaner\Exceptions\CleanerUnavailableException;
use Core45\ContentCleaner\Support\InvisibleCharacters;
use Psr\Log\LoggerInterface;

/**
 * Removes invisible-Unicode marks from generated text.
 *
 * What this does NOT do: make the prose read more human. Em-dashes, curly
 * quotes and AI cadence all survive untouched, by design -- they are not
 * watermarks. Measured on a real 7 752-word article, cleaning moved the
 * stylometry score from 0.4155 to 0.4106. Use the humanizer for that job and
 * {@see ContentInspector} to measure it.
 */
final class ContentMarkCleaner implements ContentCleanerContract
{
    /**
     * Always sent as .txt, never .html. The .html route runs the whole-document
     * cleaner, which strips <meta>, JSON-LD and data-ai* attributes -- correct
     * for a saved web page, wrong for a rich-editor fragment. The .txt route
     * applies pure character-level cleaning and leaves markup byte-identical.
     */
    private const string PAYLOAD_NAME = 'content.txt';

    /**
     * @param  array<string, bool>  $options
     */
    public function __construct(
        private readonly WatermarksClient $client,
        private readonly LoggerInterface $logger,
        private readonly bool $enabled,
        private readonly bool $failOpen,
        private readonly bool $preserveNonBreakingSpaces,
        private readonly array $options = [],
    ) {}

    public function clean(string $text, bool $isHtml = false): CleanResult
    {
        if (!$this->enabled) {
            return CleanResult::disabled($text);
        }

        if (!$this->needsCleaning($text)) {
            return CleanResult::skipped($text);
        }

        $protectNonBreakingSpaces = $isHtml && $this->preserveNonBreakingSpaces;

        // Numeric references must be decoded before the call: `&#8203;` is nine
        // ASCII characters to the cleaner but a zero-width space to a browser,
        // so an entity-encoded mark otherwise survives untouched. Verified.
        $payload = InvisibleCharacters::decodeInvisibleReferences($text);

        if ($protectNonBreakingSpaces) {
            $payload = InvisibleCharacters::protectNonBreakingSpaces($payload);
        } elseif ($isHtml) {
            // Not protecting means normalisation is wanted. The cleaner only
            // sees characters, so entity-encoded exotic spaces have to be
            // decoded first or `&#160;` would survive while a literal NBSP in
            // the same document did not.
            $payload = InvisibleCharacters::decodeSpaceReferences($payload);
        }

        try {
            $response = $this->client->clean($payload, self::PAYLOAD_NAME, $this->options);
        } catch (CleanerUnavailableException $e) {
            return $this->handleFailure($text, $e);
        }

        $cleaned = $response['content'];

        if (!mb_check_encoding($cleaned, 'UTF-8')) {
            return $this->handleFailure(
                $text,
                CleanerUnavailableException::badResponse('cleaned text was not valid UTF-8')
            );
        }

        if ($protectNonBreakingSpaces) {
            $cleaned = InvisibleCharacters::restoreNonBreakingSpaces($cleaned);
        }

        return $this->buildResult($cleaned, $response['report']);
    }

    public function needsCleaning(string $text): bool
    {
        return InvisibleCharacters::needsCleaning($text);
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function buildResult(string $cleaned, array $report): CleanResult
    {
        /** @var array<string, mixed> $stats */
        $stats = is_array($report['stats'] ?? null) ? $report['stats'] : [];

        $removedCount = (int) ($stats['removed_count'] ?? 0);
        $replacedCount = (int) ($stats['replaced_count'] ?? 0);

        /** @var array<string, int> $removed */
        $removed = is_array($stats['removed'] ?? null) ? $stats['removed'] : [];
        /** @var array<string, int> $replaced */
        $replaced = is_array($stats['replaced'] ?? null) ? $stats['replaced'] : [];

        return new CleanResult(
            content: $cleaned,
            outcome: $removedCount + $replacedCount > 0 ? CleanOutcome::Cleaned : CleanOutcome::Unchanged,
            removedCount: $removedCount,
            replacedCount: $replacedCount,
            removed: $removed,
            replaced: $replaced,
        );
    }

    private function handleFailure(string $original, CleanerUnavailableException $e): CleanResult
    {
        if (!$this->failOpen) {
            throw $e;
        }

        // Counts and reasons only. The payload never reaches the log.
        $this->logger->warning('content-cleaner: failing open, text stored uncleaned', [
            'reason' => $e->getMessage(),
            'length' => mb_strlen($original),
        ]);

        return CleanResult::failed($original, $e->getMessage());
    }
}

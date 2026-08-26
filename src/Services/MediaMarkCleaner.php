<?php

declare(strict_types=1);

namespace Core45\ContentCleaner\Services;

use Core45\ContentCleaner\DTO\CleanResult;
use Core45\ContentCleaner\Enums\CleanOutcome;
use Core45\ContentCleaner\Exceptions\CleanerUnavailableException;
use Psr\Log\LoggerInterface;

/**
 * Strips AI provenance and metadata from generated image bytes.
 *
 * SCOPE, and it matters: this removes FILE-LEVEL provenance only -- C2PA/JUMBF
 * manifests, XMP and EXIF blocks, generator tags, `digitalSourceType` and
 * `trainedAlgorithmicMedia` markers. Verified against C2PA fixtures in AVIF,
 * HEIC and SVG, ~1 ms each.
 *
 * It does NOT remove pixel-domain watermarks (SynthID and friends), which live
 * in the image data itself and need a diffusion-model backend that is not part
 * of this deployment. Ask {@see WatermarksClient::capabilities()} before telling
 * anyone an image is watermark-free: `pixel_backends.ctrlregen` is false on a
 * stock install, and metadata stripping must never be described as watermark
 * removal.
 *
 * Call this on the ORIGINAL bytes before they are stored. Nothing else strips
 * the original today -- Spatie's Jpegoptim `--strip-all` only runs on
 * conversions that chain ->optimize(), and several conversions do not.
 */
final class MediaMarkCleaner
{
    public function __construct(
        private readonly WatermarksClient $client,
        private readonly LoggerInterface $logger,
        private readonly bool $enabled,
        private readonly bool $failOpen,
        private readonly int $maxBytes,
    ) {}

    /**
     * @param  string  $filename  needs a real extension -- the sidecar routes on it, then on magic bytes
     */
    public function clean(string $bytes, string $filename): CleanResult
    {
        if (!$this->enabled || $bytes === '') {
            return CleanResult::disabled($bytes);
        }

        if (strlen($bytes) > $this->maxBytes) {
            $this->logger->warning('content-cleaner: image exceeds max_bytes, stored uncleaned', [
                'bytes' => strlen($bytes),
                'max_bytes' => $this->maxBytes,
            ]);

            return CleanResult::skipped($bytes);
        }

        try {
            $response = $this->client->clean($bytes, $filename);
        } catch (CleanerUnavailableException $e) {
            if (!$this->failOpen) {
                throw $e;
            }

            $this->logger->warning('content-cleaner: failing open, image stored uncleaned', [
                'reason' => $e->getMessage(),
                'bytes' => strlen($bytes),
            ]);

            return CleanResult::failed($bytes, $e->getMessage());
        }

        return $this->buildResult($response['content'], $response['report']);
    }

    /**
     * Convenience for the common shape returned by the image providers.
     *
     * @param  array{bytes: string, mime_type: string}  $generated
     */
    public function cleanGenerated(array $generated): CleanResult
    {
        return $this->clean(
            $generated['bytes'],
            'generated.'.$this->extensionFor($generated['mime_type'])
        );
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function buildResult(string $cleaned, array $report): CleanResult
    {
        /** @var list<string> $actions */
        $actions = is_array($report['actions'] ?? null)
            ? array_values(array_filter($report['actions'], 'is_string'))
            : [];

        return new CleanResult(
            content: $cleaned,
            outcome: $actions === [] ? CleanOutcome::Unchanged : CleanOutcome::Cleaned,
            actions: $actions,
            stillHasC2pa: isset($report['still_has_c2pa']) ? (bool) $report['still_has_c2pa'] : null,
            stillHasAiMetadata: isset($report['still_has_ai_metadata']) ? (bool) $report['still_has_ai_metadata'] : null,
        );
    }

    private function extensionFor(string $mimeType): string
    {
        return match (strtolower($mimeType)) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            'image/avif' => 'avif',
            'image/heic', 'image/heif' => 'heic',
            'image/gif' => 'gif',
            'image/tiff' => 'tiff',
            'image/svg+xml' => 'svg',
            default => 'png',
        };
    }
}

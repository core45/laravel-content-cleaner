<?php

declare(strict_types=1);

namespace Core45\ContentCleaner\Services;

use Core45\ContentCleaner\DTO\InspectionResult;
use Core45\ContentCleaner\Exceptions\CleanerUnavailableException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Verifies already-stored content.
 *
 * Answers two independent questions that must never be merged into one badge:
 *
 *   1. Are invisible marks or AI provenance still present?  -- structural,
 *      deterministic, free. This is a real pass/fail.
 *   2. How much does the prose read like AI cadence?  -- stylometric, free,
 *      English-only, and NOT comparable to the undetectable.ai score. It is a
 *      diagnostic number, not a detection probability.
 *
 * The "reads as human" claim belongs to the existing AiDetectorService. This
 * class deliberately does not attempt it.
 */
final class ContentInspector
{
    private const string PAYLOAD_NAME = 'content.txt';

    private const string STYLOMETRY_DETECTOR = 'stylometry';

    /**
     * @param  list<string>  $enabledLocales
     */
    public function __construct(
        private readonly WatermarksClient $client,
        private readonly LoggerInterface $logger,
        private readonly bool $enabled,
        private readonly array $enabledLocales,
        private readonly int $scoreScale,
        private readonly int $minimumWords,
    ) {}

    /**
     * Structural check: does the payload still carry marks after cleaning?
     *
     * Use this to prove a clean worked. It is the honest half of verification --
     * deterministic and free.
     */
    public function isStructurallyClean(string $payload, string $name = self::PAYLOAD_NAME): ?bool
    {
        try {
            return !$this->client->inspect($payload, $name)['suspicious'];
        } catch (CleanerUnavailableException $e) {
            $this->logger->warning('content-cleaner: inspection unavailable', [
                'reason' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Stylometric score for prose.
     *
     * Pass PLAIN VISIBLE TEXT, not HTML -- the scorer tokenises tag and
     * attribute words as if they were prose. The host application already has
     * `getAiDetectableText()` for exactly this.
     */
    public function score(string $plainText, string $locale): InspectionResult
    {
        if (!$this->enabled) {
            return InspectionResult::unavailable('stylometry disabled');
        }

        if (!in_array($locale, $this->enabledLocales, true)) {
            // The marker phrase list is English-only; scoring Polish or Spanish
            // prose against it produces a meaningless number, not a low one.
            return InspectionResult::unavailable("stylometry not calibrated for locale '{$locale}'");
        }

        try {
            $detections = $this->client->detect($plainText, self::PAYLOAD_NAME);
        } catch (CleanerUnavailableException $e) {
            $this->logger->warning('content-cleaner: stylometry unavailable', [
                'reason' => $e->getMessage(),
            ]);

            return InspectionResult::unavailable($e->getMessage());
        }

        $stylometry = $this->findStylometry($detections);

        if ($stylometry === null) {
            return InspectionResult::unavailable('no stylometry entry in /detect response');
        }

        return $this->buildResult($stylometry);
    }

    /**
     * @param  list<array<string, mixed>>  $detections
     * @return array<string, mixed>|null
     */
    private function findStylometry(array $detections): ?array
    {
        foreach ($detections as $detection) {
            if (($detection['detector'] ?? null) === self::STYLOMETRY_DETECTOR
                && ($detection['available'] ?? false) === true) {
                return $detection;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $stylometry
     */
    private function buildResult(array $stylometry): InspectionResult
    {
        $wordCount = (int) ($stylometry['word_count'] ?? 0);

        // The scorer reports 0.0-1.0; ai_detections classifies on 0-100
        // (< 50 Human, <= 60 Possible AI). Persisting the raw value would show
        // every result as "Human", so rescale here, at the boundary.
        $rawScore = isset($stylometry['score']) ? (float) $stylometry['score'] : null;

        return new InspectionResult(
            suspicious: false,
            score: $rawScore === null ? null : $rawScore * $this->scoreScale,
            confidenceLevel: is_string($stylometry['confidence_level'] ?? null)
                ? $stylometry['confidence_level']
                : null,
            burstiness: isset($stylometry['burstiness_cv']) ? (float) $stylometry['burstiness_cv'] : null,
            lexicalDiversity: isset($stylometry['lexical_diversity'])
                ? (float) $stylometry['lexical_diversity']
                : null,
            wordCount: $wordCount,
            markers: $this->normaliseMarkers($stylometry['matched_markers'] ?? null),
            // Below the tool's minimum sample the score is always 0 / CLEAN even
            // when markers are present. Callers must render that as "not enough
            // text", never as a clean result.
            scoreAvailable: $wordCount >= $this->minimumWords,
            unavailableReason: $wordCount >= $this->minimumWords
                ? null
                : "sample below {$this->minimumWords} words",
        );
    }

    /**
     * @return list<array{phrase: string, count: int, weight: float}>
     */
    private function normaliseMarkers(mixed $markers): array
    {
        if (!is_array($markers)) {
            return [];
        }

        $normalised = [];

        foreach ($markers as $marker) {
            if (!is_array($marker) || !is_string($marker['phrase'] ?? null)) {
                continue;
            }

            $normalised[] = [
                'phrase' => $marker['phrase'],
                'count' => (int) ($marker['count'] ?? 0),
                'weight' => (float) ($marker['weight'] ?? 0.0),
            ];
        }

        return $normalised;
    }

    /**
     * Is the sidecar reachable, and which optional backends does it have?
     *
     * @return array{healthy: bool, pixel_removal: bool}
     */
    public function capabilities(): array
    {
        try {
            $capabilities = $this->client->capabilities();
        } catch (Throwable) {
            return ['healthy' => false, 'pixel_removal' => false];
        }

        /** @var array<string, mixed> $backends */
        $backends = is_array($capabilities['pixel_backends'] ?? null)
            ? $capabilities['pixel_backends']
            : [];

        return [
            'healthy' => ($capabilities['ok'] ?? false) === true,
            'pixel_removal' => in_array(true, $backends, true),
        ];
    }
}

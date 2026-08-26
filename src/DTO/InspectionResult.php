<?php

declare(strict_types=1);

namespace Core45\ContentCleaner\DTO;

/**
 * Outcome of a verification pass over already-stored content.
 *
 * Two independent claims live here and must not be conflated:
 *
 *   $suspicious  -- structural: invisible carriers or AI provenance metadata
 *                   are still present. Deterministic, trustworthy.
 *   $score       -- stylometric: how much the prose reads like AI cadence.
 *                   English-only, sample-size dependent, and NOT comparable to
 *                   the undetectable.ai score stored alongside it.
 */
final readonly class InspectionResult
{
    /**
     * @param  list<array{phrase: string, count: int, weight: float}>  $markers
     */
    public function __construct(
        public bool $suspicious,
        public ?float $score = null,
        public ?string $confidenceLevel = null,
        public ?float $burstiness = null,
        public ?float $lexicalDiversity = null,
        public int $wordCount = 0,
        public array $markers = [],
        public bool $scoreAvailable = false,
        public ?string $unavailableReason = null,
    ) {}

    public static function unavailable(string $reason): self
    {
        return new self(suspicious: false, scoreAvailable: false, unavailableReason: $reason);
    }

    /**
     * The stylometry score is meaningless below the tool's own minimum sample.
     * Callers must render this as "not enough text", never as a clean result.
     */
    public function hasEnoughText(int $minimumWords = 30): bool
    {
        return $this->wordCount >= $minimumWords;
    }

    /** @return list<string> */
    public function markerPhrases(): array
    {
        return array_map(
            static fn (array $marker): string => $marker['phrase'],
            $this->markers
        );
    }
}

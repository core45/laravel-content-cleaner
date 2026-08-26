<?php

declare(strict_types=1);

namespace Core45\ContentCleaner\DTO;

use Core45\ContentCleaner\Enums\CleanOutcome;

/**
 * @phpstan-type CleanStats array{
 *     removed?: array<string, int>,
 *     replaced?: array<string, int>,
 *     removed_count?: int,
 *     replaced_count?: int,
 *     input_length?: int,
 *     output_length?: int
 * }
 */
final readonly class CleanResult
{
    /**
     * @param  array<string, int>  $removed  label => count, e.g. ['U+200B ZERO WIDTH SPACE (Cf)' => 8]
     * @param  array<string, int>  $replaced  label => count, e.g. ['U+00A0 NO-BREAK SPACE (Zs)' => 1]
     * @param  list<string>  $actions  image/container actions, e.g. ['drop meta sub-box jumb (C2PA/JUMBF)']
     */
    public function __construct(
        public string $content,
        public CleanOutcome $outcome,
        public int $removedCount = 0,
        public int $replacedCount = 0,
        public array $removed = [],
        public array $replaced = [],
        public array $actions = [],
        public ?bool $stillHasC2pa = null,
        public ?bool $stillHasAiMetadata = null,
        public ?string $error = null,
    ) {}

    public static function skipped(string $content): self
    {
        return new self($content, CleanOutcome::Skipped);
    }

    public static function disabled(string $content): self
    {
        return new self($content, CleanOutcome::Disabled);
    }

    public static function failed(string $content, string $error): self
    {
        return new self($content, CleanOutcome::Failed, error: $error);
    }

    public function changed(): bool
    {
        return $this->outcome === CleanOutcome::Cleaned;
    }

    /**
     * True only when the payload demonstrably carries no marks this tool knows about.
     *
     * A skipped payload counts: the local check proved there was nothing to send.
     * A failed payload never counts, even though its content came back intact --
     * that is the difference between "clean" and "not checked".
     */
    public function isClean(): bool
    {
        if ($this->outcome === CleanOutcome::Skipped) {
            return true;
        }

        if (!$this->outcome->isVerified()) {
            return false;
        }

        return $this->stillHasC2pa !== true && $this->stillHasAiMetadata !== true;
    }

    /**
     * Loggable summary. Counts and labels only -- never the payload itself.
     *
     * @return array<string, mixed>
     */
    public function toLogContext(): array
    {
        return array_filter([
            'outcome' => $this->outcome->value,
            'removed_count' => $this->removedCount,
            'replaced_count' => $this->replacedCount,
            'removed' => $this->removed,
            'replaced' => $this->replaced,
            'actions' => $this->actions,
            'still_has_c2pa' => $this->stillHasC2pa,
            'still_has_ai_metadata' => $this->stillHasAiMetadata,
            'error' => $this->error,
        ], static fn (mixed $value): bool => $value !== null && $value !== [] && $value !== 0);
    }
}

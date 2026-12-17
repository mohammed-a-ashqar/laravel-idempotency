<?php

namespace Alashqar\Idempotency;

/**
 * Immutable value object describing the outcome of Store::begin().
 */
final class BeginResult
{
    /**
     * @param  array<string, string|null>  $headers
     */
    public function __construct(
        public readonly Outcome $outcome,
        public readonly ?int $status = null,
        public readonly array $headers = [],
        public readonly ?string $body = null,
    ) {
    }

    public static function fresh(): self
    {
        return new self(Outcome::FRESH);
    }

    public static function inProgress(): self
    {
        return new self(Outcome::IN_PROGRESS);
    }

    public static function mismatch(): self
    {
        return new self(Outcome::MISMATCH);
    }

    /**
     * @param  array<string, string|null>  $headers
     */
    public static function replay(int $status, array $headers, string $body): self
    {
        return new self(Outcome::REPLAY, $status, $headers, $body);
    }
}

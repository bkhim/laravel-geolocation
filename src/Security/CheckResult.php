<?php

namespace Bkhim\Geolocation\Security;

/**
 * Immutable result returned by a SecurityCheck.
 */
final class CheckResult
{
    public function __construct(
        public readonly string $reason,
        public readonly ?int $scoreOverride = null,
        public readonly array $context = [],
    ) {}

    public static function make(string $reason, ?int $score = null, array $context = []): self
    {
        return new self($reason, $score, $context);
    }

    /**
     * Normalise to the shape stored in `login_attempts.reasons`.
     *
     * @return array{reason: string, score: int}
     */
    public function toReason(string $check, int $score): array
    {
        return [
            'check' => $check,
            'score' => $this->scoreOverride ?? $score,
            'reason' => $this->reason,
        ];
    }
}

<?php

namespace Pantono\Core\Security\RateLimit;

final class RateLimitHit
{
    public function __construct(public readonly int $count, public readonly \DateTimeImmutable $windowEndsAt)
    {
    }
}
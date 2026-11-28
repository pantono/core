<?php

namespace Pantono\Core\Security\RateLimit;

interface RateLimitStoreInterface
{
    public function hit(string $key, int $windowSeconds, \DateTimeImmutable $now): RateLimitHit;

    public function prune(\DateTimeImmutable $before): int;

    public function reset(string $key): void;
}
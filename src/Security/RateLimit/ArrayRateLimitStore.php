<?php

namespace Pantono\Core\Security\RateLimit;

final class ArrayRateLimitStore implements RateLimitStoreInterface
{
    private array $windows = [];

    public function hit(string $key, int $windowSeconds, \DateTimeImmutable $now): RateLimitHit
    {
        if ($windowSeconds < 1) {
            throw new \InvalidArgumentException('Window must be positive');
        }
        $start = (int) floor($now->getTimestamp() / $windowSeconds) * $windowSeconds;
        $end = $start + $windowSeconds;
        $count = ($this->windows[$key][$start]['count'] ?? 0) + 1;
        $this->windows[$key][$start] = ['count' => $count, 'end' => $end];
        return new RateLimitHit($count, $now->setTimestamp($end));
    }

    public function prune(\DateTimeImmutable $before): int
    {
        $removed = 0;
        foreach ($this->windows as $key => $windows) {
            foreach ($windows as $start => $window) {
                if ($window['end'] < $before->getTimestamp()) {
                    unset($this->windows[$key][$start]);
                    ++$removed;
                }
            }
        }
        return $removed;
    }

    public function reset(string $key): void
    {
        unset($this->windows[$key]);
    }
}
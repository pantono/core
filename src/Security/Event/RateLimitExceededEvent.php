<?php

namespace Pantono\Core\Security\Event;

final class RateLimitExceededEvent
{
    public function __construct(
        public readonly string $endpointId,
        public readonly string $bucket,
        public readonly string $keyType,
        public readonly string $keyValue,
        public readonly int $limit,
        public readonly int $windowSeconds,
        public readonly int $retryAfterSeconds,
    ) {
    }
}
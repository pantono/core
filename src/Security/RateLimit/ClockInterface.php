<?php

namespace Pantono\Core\Security\RateLimit;

interface ClockInterface
{
    public function now(): \DateTimeImmutable;
}
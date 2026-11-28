<?php

namespace Pantono\Core\Security\Exception;

use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class TooManyRequestsException extends TooManyRequestsHttpException
{
    public function __construct(private readonly int $retryAfterSeconds, string $message = '')
    {
        parent::__construct($retryAfterSeconds, $message ?: sprintf('Too many requests. Please try again in %d seconds.', $retryAfterSeconds));
    }

    public function getRetryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }
}
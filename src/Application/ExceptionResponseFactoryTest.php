<?php

namespace Pantono\Core\Application;

use Pantono\Core\Application\Exception\RequestException;
use Pantono\Core\Security\Exception\TooManyRequestsException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ExceptionResponseFactoryTest extends TestCase
{
    public function testRateLimitResponseIncludesRetryAfter(): void
    {
        $response = (new ExceptionResponseFactory())->fromThrowable(new TooManyRequestsException(37), false);
        self::assertSame(429, $response->getStatusCode());
        self::assertSame('37', $response->headers->get('Retry-After'));
        self::assertSame(37, json_decode((string) $response->getContent(), true)['data']['retry_after']);
    }

    public function testOtherExceptionsKeepTheirResponses(): void
    {
        $factory = new ExceptionResponseFactory();
        $response = $factory->fromThrowable(new HttpException(403, 'Denied', null, ['X-Test' => 'yes']), false);
        self::assertSame(403, $response->getStatusCode());
        self::assertSame('yes', $response->headers->get('X-Test'));
        $response = $factory->fromThrowable(new \RuntimeException('Oops'), false);
        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['data' => ['success' => false, 'error' => 'Oops']], json_decode((string) $response->getContent(), true));
        $response = $factory->fromThrowable(new RequestException('Bad', ['email']), false);
        self::assertSame(['data' => ['success' => false, 'error' => 'Bad', 'fields' => ['email']]], json_decode((string) $response->getContent(), true));
        $response = $factory->fromThrowable(new \PDOException('secret'), false);
        self::assertSame(500, $response->getStatusCode());
        self::assertSame('An Application error occurred. Please try again later.', json_decode((string) $response->getContent(), true)['data']['error']);
    }
}
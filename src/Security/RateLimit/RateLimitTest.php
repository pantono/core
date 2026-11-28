<?php

namespace Pantono\Core\Security\RateLimit;

use Pantono\Config\Config;
use Pantono\Config\File;
use Pantono\Contracts\Endpoint\EndpointDefinitionInterface;
use Pantono\Core\Security\Context\SecurityContext;
use Pantono\Core\Security\Event\RateLimitExceededEvent;
use Pantono\Core\Security\Exception\TooManyRequestsException;
use Pantono\Core\Security\Gate\RateLimited;
use Pantono\Core\CommandLine\Command\PruneRateLimitsCommand;
use Pantono\Database\Adapter\PgsqlDb;
use Pantono\Database\Connection\ConnectionCollection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class RateLimitTestClock implements ClockInterface
{
    public int $time = 100;

    public function now(): \DateTimeImmutable
    {
        return (new \DateTimeImmutable())->setTimestamp($this->time);
    }
}

class RateLimitTest extends TestCase
{
    private ArrayRateLimitStore $store;
    private RateLimitTestClock $clock;
    private EventDispatcher $dispatcher;
    private SecurityContext $context;

    protected function setUp(): void
    {
        Request::setTrustedProxies([], 0);
        $this->store = new ArrayRateLimitStore();
        $this->clock = new RateLimitTestClock();
        $this->dispatcher = new EventDispatcher();
        $this->context = new SecurityContext();
    }

    protected function tearDown(): void
    {
        Request::setTrustedProxies([], 0);
    }

    private function gate(array $config = []): RateLimited
    {
        $mock = $this->createStub(Config::class);
        $mock->method('getApplicationConfig')->willReturn(new File($config));
        return new RateLimited($this->store, $this->clock, $mock, $this->context, $this->dispatcher);
    }

    private function endpoint(string $id = 'login'): EndpointDefinitionInterface
    {
        $endpoint = $this->createStub(EndpointDefinitionInterface::class);
        $endpoint->method('getId')->willReturn($id);
        return $endpoint;
    }

    private function request(string $ip = '192.0.2.1', array $query = [], array $server = []): Request
    {
        return Request::create('/', 'GET', $query, [], [], array_merge(['REMOTE_ADDR' => $ip], $server));
    }

    public function testLimitEventAndWindow(): void
    {
        $gate = $this->gate();
        $options = new ParameterBag(['limit' => 2, 'window_seconds' => 60]);
        $events = [];
        $this->dispatcher->addListener(RateLimitExceededEvent::class, function ($event) use (&$events) { $events[] = $event; });
        $gate->isValid($this->request(), $this->endpoint(), $options);
        $gate->isValid($this->request(), $this->endpoint(), $options);
        try {
            $gate->isValid($this->request(), $this->endpoint(), $options);
            self::fail('Expected rate limit');
        } catch (TooManyRequestsException $e) {
            self::assertSame(20, $e->getRetryAfterSeconds());
            self::assertSame(20, $e->getHeaders()['Retry-After']);
        }
        self::assertCount(1, $events);
        self::assertSame('192.0.2.1', $events[0]->keyValue);
        $this->clock->time = 120;
        $gate->isValid($this->request(), $this->endpoint(), $options);
    }

    public function testKeysAndSharedBucket(): void
    {
        $gate = $this->gate();
        $options = new ParameterBag(['limit' => 1, 'window_seconds' => 60, 'key' => 'field', 'field' => 'email', 'bucket' => 'shared']);
        $gate->isValid($this->request(query: ['email' => ' A@x.com ']), $this->endpoint('one'), $options);
        try {
            $gate->isValid($this->request(query: ['email' => 'a@X.com']), $this->endpoint('two'), $options);
            self::fail('Expected shared field bucket');
        } catch (TooManyRequestsException $e) {
            self::assertSame(20, $e->getRetryAfterSeconds());
        }
        $gate->isValid($this->request('192.0.2.2'), $this->endpoint(), $options);
        $options->set('key', 'user');
        $session = new Session(new MockArraySessionStorage());
        $session->set('user_id', 1);
        $gate->isValid($this->request(), $this->endpoint(), $options, $session);
        $session->set('user_id', 2);
        $gate->isValid($this->request(), $this->endpoint(), $options, $session);
        $options->set('key', 'ip_user');
        $gate->isValid($this->request(), $this->endpoint(), $options, $session);
    }

    public function testProxyAndIpv6(): void
    {
        $gate = $this->gate();
        $options = new ParameterBag(['limit' => 1, 'window_seconds' => 60]);
        $gate->isValid($this->request('2001:db8::1'), $this->endpoint(), $options);
        try {
            $gate->isValid($this->request('2001:db8::2'), $this->endpoint(), $options);
            self::fail('Expected shared IPv6 prefix');
        } catch (TooManyRequestsException $e) { self::assertSame(20, $e->getRetryAfterSeconds()); }
        $gate->isValid($this->request('10.0.0.1', server: ['HTTP_X_FORWARDED_FOR' => '1.2.3.4']), $this->endpoint(), $options);
        try {
            $gate->isValid($this->request('10.0.0.1', server: ['HTTP_X_FORWARDED_FOR' => '1.2.3.5']), $this->endpoint(), $options);
            self::fail('Untrusted header changed key');
        } catch (TooManyRequestsException $e) { self::assertSame(20, $e->getRetryAfterSeconds()); }
        $trusted = $this->gate(['security' => ['rate_limit' => ['trusted_proxies' => ['10.0.0.1']]]]);
        $trusted->isValid($this->request('10.0.0.1', server: ['HTTP_X_FORWARDED_FOR' => '1.2.3.4']), $this->endpoint(), $options);
        $trusted->isValid($this->request('10.0.0.1', server: ['HTTP_X_FORWARDED_FOR' => '1.2.3.5']), $this->endpoint(), $options);
    }

    public function testDisabledAndInvalid(): void
    {
        $this->gate(['security' => ['rate_limit' => ['enabled' => false]]])->isValid($this->request(), $this->endpoint(), new ParameterBag());
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('login');
        $this->gate()->isValid($this->request(), $this->endpoint(), new ParameterBag());
    }

    public function testDatabaseStore(): void
    {
        $db = new PgsqlDb('pdo-sqlite:///:memory:');
        $pdo = $db->getDoctrineConnection()->getNativeConnection();
        self::assertInstanceOf(\PDO::class, $pdo);
        $pdo->exec('CREATE TABLE rate_limit_hit (bucket_key VARCHAR(64), window_start INTEGER, hits INTEGER NOT NULL, expires_at INTEGER NOT NULL, PRIMARY KEY (bucket_key, window_start))');
        $collection = new ConnectionCollection();
        $collection->addConnection('default', 'pgsql', $db, true);
        $store = new DatabaseRateLimitStore($collection);
        $now = (new \DateTimeImmutable())->setTimestamp(100);
        self::assertSame(1, $store->hit('a', 60, $now)->count);
        self::assertSame(2, $store->hit('a', 60, $now)->count);
        self::assertSame(1, $store->hit('a', 60, $now->setTimestamp(120))->count);
        self::assertSame(1, $store->prune($now->setTimestamp(121)));
        $store->reset('a');
        self::assertSame(1, $store->hit('a', 60, $now->setTimestamp(120))->count);
    }

    public function testPruneCommand(): void
    {
        $this->store->hit('a', 60, $this->clock->now());
        $this->clock->time = 121;
        $tester = new CommandTester(new PruneRateLimitsCommand($this->store, $this->clock));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('Removed 1', $tester->getDisplay());
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('Removed 0', $tester->getDisplay());
    }
}
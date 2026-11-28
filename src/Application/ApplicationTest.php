<?php

namespace Pantono\Core\Application;

use Pantono\Container\Container;
use Pantono\Container\StaticContainer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class ApplicationTest extends TestCase
{
    public function testCliSessionRegistersMockSession(): void
    {
        $application = new class ('test', dirname(__DIR__, 2)) extends Application {
            public function run(): int
            {
                return 0;
            }

            public function registerCliSession(): void
            {
                $this->initCliSession();
            }

            public function getContainer(): Container
            {
                return $this->container;
            }
        };

        $application->registerCliSession();

        $session = $application->getContainer()->getService('Session');
        $this->assertInstanceOf(Session::class, $session);
        $storage = new \ReflectionProperty(Session::class, 'storage');
        $this->assertInstanceOf(MockArraySessionStorage::class, $storage->getValue($session));
        $this->assertTrue($session->isStarted());
        $session->set('key', 'value');
        $this->assertSame('value', $session->get('key'));
        $this->assertSame($session, StaticContainer::getSession());
    }
}
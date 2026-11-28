<?php

namespace Pantono\Core\Security\Csrf\Tests;

use Pantono\Authentication\Event\PostUserLoginEvent;
use Pantono\Authentication\Event\PostUserLogoutEvent;
use Pantono\Config\Config;
use Pantono\Config\File;
use Pantono\Contracts\Endpoint\EndpointDefinitionInterface;
use Pantono\Core\Events\Model\EventListenerCollection;
use Pantono\Core\Security\Csrf\CsrfAuthenticationSubscriber;
use Pantono\Core\Security\Csrf\CsrfTokenManager;
use Pantono\Core\Security\Exception\CsrfTokenMismatchException;
use Pantono\Core\Security\Gate\CsrfProtected;
use Pantono\Contracts\Locator\LocatorInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

class CsrfTest extends TestCase
{
    private function config(array $values): Config
    {
        $config = $this->createStub(Config::class);
        $config->method('getApplicationConfig')->willReturn(new File($values));
        return $config;
    }

    public function testTokenAndCookieRotation(): void
    {
        $config = $this->config(['session' => ['cookie_secure' => 'false', 'cookie_samesite' => 'strict', 'lifetime' => 60], 'security' => ['csrf' => ['cookie_name' => 'CUSTOM']]]);
        $manager = new CsrfTokenManager($config);
        $session = new Session(new MockArraySessionStorage());
        self::assertFalse($manager->isValid($session, ''));
        $token = $manager->getToken($session);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        self::assertSame($token, $manager->getToken($session));
        $response = new Response();
        $manager->attachCookie($response, $session);
        $cookie = $response->headers->getCookies()[0];
        self::assertSame('CUSTOM', $cookie->getName());
        self::assertSame($token, $cookie->getValue());
        self::assertFalse($cookie->isHttpOnly());
        self::assertFalse($cookie->isSecure());
        self::assertSame('strict', $cookie->getSameSite());
        self::assertSame('/', $cookie->getPath());
        self::assertGreaterThanOrEqual(time() + 59, $cookie->getExpiresTime());
        $new = $manager->rotate($session);
        self::assertNotSame($token, $new);
        self::assertFalse($manager->isValid($session, $token));
        self::assertTrue($manager->isValid($session, $new));
    }

    public function testGateExemptionsAndValidation(): void
    {
        $config = $this->config(['security' => ['csrf' => ['enabled' => true, 'exempt_endpoints' => ['webhook'], 'header_name' => 'X-Custom']], 'session' => ['cookie_name' => 'CUSTOMSID']]);
        $manager = new CsrfTokenManager($config);
        $gate = new CsrfProtected($config, $manager);
        $session = new Session(new MockArraySessionStorage());
        $endpoint = $this->createStub(EndpointDefinitionInterface::class);
        $endpoint->method('getId')->willReturn('normal');
        $exempt = $this->createStub(EndpointDefinitionInterface::class);
        $exempt->method('getId')->willReturn('webhook');
        $options = new ParameterBag();
        foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
            $gate->isValid(Request::create('/', $method, [], ['CUSTOMSID' => 'id']), $endpoint, $options, $session);
        }
        $gate->isValid(Request::create('/', 'POST'), $endpoint, $options, $session);
        $gate->isValid(Request::create('/', 'POST', [], ['CUSTOMSID' => 'id']), $exempt, $options, $session);
        foreach ([['CUSTOMSID' => 'id'], ['pnto-token' => 'id']] as $cookies) {
            foreach ([null, 'wrong'] as $submitted) {
                $request = Request::create('/', 'POST', [], $cookies);
                if ($submitted !== null) {
                    $request->headers->set('X-Custom', $submitted);
                }
                try {
                    $gate->isValid($request, $endpoint, $options, $session);
                    self::fail('Expected CSRF rejection');
                } catch (CsrfTokenMismatchException $e) {
                    self::assertSame(403, $e->getCode());
                    self::assertSame('Invalid or missing CSRF token', $e->getMessage());
                }
            }
        }
        $request = Request::create('/', 'POST', [], ['CUSTOMSID' => 'id']);
        $request->headers->set('X-Custom', $manager->getToken($session));
        $gate->isValid($request, $endpoint, $options, $session);
        $disabled = $this->config([]);
        (new CsrfProtected($disabled, new CsrfTokenManager($disabled)))->isValid($request, $endpoint, $options, null);
        self::assertTrue(true);
    }

    public function testRegisteredSubscriberRotatesOnBothEvents(): void
    {
        $config = $this->config([]);
        $manager = new CsrfTokenManager($config);
        $subscriber = new CsrfAuthenticationSubscriber($config);
        $locator = $this->createStub(LocatorInterface::class);
        $locator->method('getClassAutoWire')->willReturn($subscriber);
        $dispatcher = new EventDispatcher();
        $collection = new EventListenerCollection($locator, $dispatcher);
        $collection->addEventListener('CsrfAuthenticationSubscriber', ['class' => CsrfAuthenticationSubscriber::class]);
        $collection->registerSubscribers();
        $session = new Session(new MockArraySessionStorage());
        foreach ([new PostUserLoginEvent(), new PostUserLogoutEvent()] as $event) {
            $old = $manager->getToken($session);
            $event->setSession($session);
            $dispatcher->dispatch($event);
            self::assertFalse($manager->isValid($session, $old));
            self::assertTrue($manager->isValid($session, $manager->getToken($session)));
            $event->setSession(null);
            $dispatcher->dispatch($event);
        }
    }
}
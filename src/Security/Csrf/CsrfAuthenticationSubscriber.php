<?php

namespace Pantono\Core\Security\Csrf;

use Pantono\Authentication\Event\PostUserLoginEvent;
use Pantono\Authentication\Event\PostUserLogoutEvent;
use Pantono\Config\Config;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class CsrfAuthenticationSubscriber implements EventSubscriberInterface
{
    public function __construct(private Config $config)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PostUserLoginEvent::class => 'rotateToken',
            PostUserLogoutEvent::class => 'rotateToken',
        ];
    }

    public function rotateToken(PostUserLoginEvent|PostUserLogoutEvent $event): void
    {
        $session = $event->getSession();
        if ($session !== null) {
            (new CsrfTokenManager($this->config))->rotate($session);
        }
    }
}
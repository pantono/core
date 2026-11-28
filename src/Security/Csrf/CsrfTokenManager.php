<?php

namespace Pantono\Core\Security\Csrf;

use Pantono\Config\Config;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;

class CsrfTokenManager
{
    public function __construct(private Config $config)
    {
    }

    public function getToken(Session $session): string
    {
        $token = $session->get('_csrf_token');
        if (!is_string($token) || $token === '') {
            return $this->rotate($session);
        }
        return $token;
    }

    public function rotate(Session $session): string
    {
        $token = bin2hex(random_bytes(32));
        $session->set('_csrf_token', $token);
        return $token;
    }

    public function isValid(Session $session, ?string $submitted): bool
    {
        $token = $session->get('_csrf_token');
        return is_string($token) && $token !== '' && $submitted !== null && hash_equals($token, $submitted);
    }

    public function attachCookie(Response $response, Session $session): void
    {
        $config = $this->config->getApplicationConfig();
        $lifetime = (int)$config->getValue('session.lifetime', $config->getValue('session_time', 86400));
        $sameSite = strtolower((string)$config->getValue('session.cookie_samesite', 'lax'));
        $secure = $config->getBooleanValue('session.cookie_secure', true);
        if (!in_array($sameSite, ['lax', 'strict', 'none'], true) || ($sameSite === 'none' && !$secure)) {
            throw new \InvalidArgumentException('Invalid session cookie SameSite or Secure configuration');
        }
        $cookie = Cookie::create((string)$config->getValue('security.csrf.cookie_name', 'XSRF-TOKEN'))
            ->withValue($this->getToken($session))
            ->withExpires($lifetime > 0 ? time() + $lifetime : 0)
            ->withPath('/')
            ->withSecure($secure)
            ->withHttpOnly(false)
            ->withSameSite($sameSite);
        $response->headers->setCookie($cookie);
    }
}
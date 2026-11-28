<?php

namespace Pantono\Core\Security\Gate;

use Pantono\Authentication\UserAuthentication;
use Pantono\Config\Config;
use Pantono\Contracts\Endpoint\EndpointDefinitionInterface;
use Pantono\Contracts\Security\Gate\SecurityGateInterface;
use Pantono\Core\Security\Csrf\CsrfTokenManager;
use Pantono\Core\Security\Exception\CsrfTokenMismatchException;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;

class CsrfProtected implements SecurityGateInterface
{
    public function __construct(private Config $config, private CsrfTokenManager $tokens)
    {
    }

    public function isValid(Request $request, EndpointDefinitionInterface $endpoint, ParameterBag $options, ?Session $session = null): void
    {
        $config = $this->config->getApplicationConfig();
        if (!$config->getBooleanValue('security.csrf.enabled', false) || in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $exempt = $config->getValue('security.csrf.exempt_endpoints', []);
        if (is_array($exempt) && in_array($endpoint->getId(), $exempt, true)) {
            return;
        }
        $sessionCookie = (string)$config->getValue('session.cookie_name', $config->getValue('session_cookie_name', 'PNTOID'));
        if (!$request->cookies->has($sessionCookie) && !$request->cookies->has(UserAuthentication::COOKIE_NAME)) {
            return;
        }
        $header = (string)$config->getValue('security.csrf.header_name', 'X-XSRF-TOKEN');
        if ($session === null || !$this->tokens->isValid($session, $request->headers->get($header))) {
            throw new CsrfTokenMismatchException();
        }
    }
}
<?php

namespace Pantono\Core\Security\Gate;

use Pantono\Config\Config;
use Pantono\Contracts\Endpoint\EndpointDefinitionInterface;
use Pantono\Contracts\Security\Gate\SecurityGateInterface;
use Pantono\Contracts\Security\SecurityContextInterface;
use Pantono\Core\Security\Event\RateLimitExceededEvent;
use Pantono\Core\Security\Exception\TooManyRequestsException;
use Pantono\Core\Security\RateLimit\ClockInterface;
use Pantono\Core\Security\RateLimit\RateLimitStoreInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;

final class RateLimited implements SecurityGateInterface
{
    public function __construct(
        private readonly RateLimitStoreInterface $store,
        private readonly ClockInterface $clock,
        private readonly Config $config,
        private readonly SecurityContextInterface $context,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    public function isValid(Request $request, EndpointDefinitionInterface $endpoint, ParameterBag $options, ?Session $session = null): void
    {
        $config = $this->config->getApplicationConfig();
        if (!$config->getBooleanValue('security.rate_limit.enabled', true)) {
            return;
        }
        $limit = $options->get('limit');
        $window = $options->get('window_seconds');
        $type = $options->get('key', 'ip');
        $field = $options->get('field');
        $bucket = $options->get('bucket', $endpoint->getId());
        if (!is_int($limit) || $limit < 1 || !is_int($window) || $window < 1 || !in_array($type, ['ip', 'user', 'ip_user', 'field'], true)
            || ($type === 'field' && (!is_string($field) || trim($field) === '')) || !is_string($bucket) || $bucket === '') {
            throw new \InvalidArgumentException('Invalid rate limit configuration for endpoint ' . $endpoint->getId());
        }
        $proxies = $config->getValue('security.rate_limit.trusted_proxies', []);
        if (is_array($proxies) && $proxies !== []) {
            Request::setTrustedProxies($proxies, Request::HEADER_X_FORWARDED_FOR);
        }
        $ip = $request->getClientIp() ?? 'unknown';
        $packed = @inet_pton($ip);
        if ($packed !== false && strlen($packed) === 16) {
            $ip = inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
        }
        $user = $session?->get('user_id');
        if ($user === null) {
            $contextUser = $this->context->get('user');
            $user = is_object($contextUser) && method_exists($contextUser, 'getId') ? $contextUser->getId() : null;
        }
        $value = match ($type) {
            'user' => $user === null ? $ip : (string) $user,
            'ip_user' => $ip . '|' . ($user === null ? 'anon' : (string) $user),
            'field' => $this->fieldValue($request, $field) ?? $ip,
            default => $ip,
        };
        $key = hash('sha256', $bucket . '|' . $type . '|' . $window . '|' . $value);
        $now = $this->clock->now();
        $hit = $this->store->hit($key, $window, $now);
        if ($hit->count > $limit) {
            $retry = max(1, $hit->windowEndsAt->getTimestamp() - $now->getTimestamp());
            $this->dispatcher->dispatch(new RateLimitExceededEvent($endpoint->getId(), $bucket, $type, $value, $limit, $window, $retry));
            throw new TooManyRequestsException($retry);
        }
    }

    private function fieldValue(Request $request, string $field): ?string
    {
        $json = json_decode($request->getContent(), true);
        $value = (is_array($json) ? ($json[$field] ?? null) : null) ?? $request->request->all()[$field] ?? $request->query->all()[$field] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }
}
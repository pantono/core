<?php

namespace Pantono\Core\Application\Session;

use Pantono\Contracts\Config\ConfigInterface;

class SessionOptions
{
    public static function fromConfig(ConfigInterface $config): array
    {
        $settings = $config->getApplicationConfig();
        $lifetime = (int) $settings->getValue('session.lifetime', $settings->getValue('session_time', 86400));
        $secure = $settings->getBooleanValue('session.cookie_secure', true);
        $sameSite = strtolower((string) $settings->getValue('session.cookie_samesite', 'lax'));

        if (!in_array($sameSite, ['lax', 'strict', 'none'], true)) {
            throw new \InvalidArgumentException('Invalid session.cookie_samesite; expected lax, strict or none');
        }
        if ($sameSite === 'none' && !$secure) {
            throw new \InvalidArgumentException('session.cookie_samesite none requires session.cookie_secure');
        }

        $options = [
            'name' => $settings->getValue('session.cookie_name', $settings->getValue('session_cookie_name', 'PNTOID')),
            'gc_maxlifetime' => $lifetime,
            'cookie_lifetime' => $lifetime,
            'cookie_secure' => $secure,
            'cookie_httponly' => $settings->getBooleanValue('session.cookie_httponly', true),
            'cookie_samesite' => $sameSite,
            'cookie_path' => $settings->getValue('session.cookie_path', '/'),
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'use_trans_sid' => 0,
        ];
        $domain = $settings->getValue('session.cookie_domain');
        if ($domain !== null && $domain !== '') {
            $options['cookie_domain'] = $domain;
        }
        return $options;
    }
}
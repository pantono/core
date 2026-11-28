<?php

namespace Pantono\Core\Application\Session;

use Pantono\Config\File;
use Pantono\Contracts\Config\ConfigInterface;
use PHPUnit\Framework\TestCase;

class SessionOptionsTest extends TestCase
{
    private function options(array $data): array
    {
        $config = $this->createStub(ConfigInterface::class);
        $config->method('getApplicationConfig')->willReturn(new File($data));
        return SessionOptions::fromConfig($config);
    }

    public function testDefaults(): void
    {
        $this->assertSame([
            'name' => 'PNTOID',
            'gc_maxlifetime' => 86400,
            'cookie_lifetime' => 86400,
            'cookie_secure' => true,
            'cookie_httponly' => true,
            'cookie_samesite' => 'lax',
            'cookie_path' => '/',
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'use_trans_sid' => 0,
        ], $this->options([]));
    }

    public function testLegacyFallbacksAndNewOverrides(): void
    {
        $legacy = ['session_time' => 123, 'session_cookie_name' => 'OLD'];
        $options = $this->options($legacy);
        $this->assertSame(123, $options['gc_maxlifetime']);
        $this->assertSame(123, $options['cookie_lifetime']);
        $this->assertSame('OLD', $options['name']);

        $options = $this->options($legacy + ['session' => [
            'lifetime' => '456', 'cookie_name' => 'NEW', 'cookie_secure' => 'false',
            'cookie_httponly' => '0', 'cookie_samesite' => 'Strict',
            'cookie_domain' => 'example.com', 'cookie_path' => '/api',
        ]]);
        $this->assertSame(456, $options['gc_maxlifetime']);
        $this->assertSame(456, $options['cookie_lifetime']);
        $this->assertSame('NEW', $options['name']);
        $this->assertFalse($options['cookie_secure']);
        $this->assertFalse($options['cookie_httponly']);
        $this->assertSame('strict', $options['cookie_samesite']);
        $this->assertSame('example.com', $options['cookie_domain']);
        $this->assertSame('/api', $options['cookie_path']);
    }

    public function testNoneWithSecureString(): void
    {
        $options = $this->options(['session' => ['cookie_samesite' => 'None', 'cookie_secure' => 'true', 'cookie_domain' => '']]);
        $this->assertSame('none', $options['cookie_samesite']);
        $this->assertTrue($options['cookie_secure']);
        $this->assertArrayNotHasKey('cookie_domain', $options);
    }

    public function testNoneWithSecureDisabledIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->options(['session' => ['cookie_samesite' => 'none', 'cookie_secure' => 'false']]);
    }

    public function testInvalidSameSiteIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->options(['session' => ['cookie_samesite' => 'invalid']]);
    }
}
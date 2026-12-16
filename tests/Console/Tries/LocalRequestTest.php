<?php

declare(strict_types=1);

namespace Turnout\Tests\Console\Tries;

use PHPUnit\Framework\TestCase;
use Turnout\Console\Tools\Tries\LocalRequest;

final class LocalRequestTest extends TestCase
{
    public function testAllowsTheViewersOwnPage(): void
    {
        self::assertTrue(LocalRequest::allowed(['HTTP_HOST' => '127.0.0.1:8070']));
        self::assertTrue(LocalRequest::allowed(self::from('127.0.0.1:8070', 'http://127.0.0.1:8070')));
        self::assertTrue(LocalRequest::allowed(self::from('localhost:8070', 'http://localhost:8070')));
        self::assertTrue(LocalRequest::allowed(['HTTP_HOST' => '[::1]:8070']));
        self::assertTrue(LocalRequest::allowed(['HTTP_HOST' => 'localhost']));
    }

    public function testRefusesAnotherSitesPageAndAnotherName(): void
    {
        self::assertFalse(LocalRequest::allowed(self::from('127.0.0.1:8070', 'https://example.com')));
        self::assertFalse(LocalRequest::allowed(self::from('127.0.0.1:8070', 'http://127.0.0.1:9000')));
        self::assertFalse(LocalRequest::allowed(['HTTP_HOST' => 'rebound.example.com:8070']), 'DNS rebinding');
        self::assertFalse(LocalRequest::allowed(['HTTP_HOST' => '127.0.0.1.example.com']));
        self::assertFalse(LocalRequest::allowed(['HTTP_HOST' => 'evil.localhost:8070']));
        self::assertFalse(LocalRequest::allowed([]));
    }

    /** @return array<string, string> */
    private static function from(string $host, string $origin): array
    {
        return ['HTTP_HOST' => $host, 'HTTP_ORIGIN' => $origin];
    }
}

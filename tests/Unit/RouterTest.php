<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Router;

final class RouterTest extends TestCase
{
    public function testGetRouteMatchesAndPassesNamedParams(): void
    {
        $router = new Router();
        $captured = null;

        $router->get('/laporan/{id:\d+}/riwayat', static function (array $params) use (&$captured): void {
            $captured = $params;
        });

        self::assertSame(Router::FOUND, $router->dispatch('GET', '/laporan/42/riwayat'));
        self::assertSame(['id' => '42'], $captured);
    }

    public function testTrailingSlashIsNormalized(): void
    {
        $router = new Router();
        $called = false;

        $router->get('/laporan', static function () use (&$called): void {
            $called = true;
        });

        self::assertSame(Router::FOUND, $router->dispatch('GET', '/laporan/'));
        self::assertTrue($called);
    }

    public function testTypedPlaceholderRejectsWrongShape(): void
    {
        $router = new Router();
        $router->get('/laporan/{id:\d+}', static function (): void {});

        self::assertSame(Router::NOT_FOUND, $router->dispatch('GET', '/laporan/abc'));
    }

    public function testWrongMethodReturnsMethodNotAllowed(): void
    {
        $router = new Router();
        $router->get('/laporan', static function (): void {});

        self::assertSame(Router::METHOD_NOT_ALLOWED, $router->dispatch('POST', '/laporan'));
    }

    public function testAnyMatchesAllMethods(): void
    {
        $router = new Router();
        $router->any('/login', static function (): void {});

        self::assertSame(Router::FOUND, $router->dispatch('POST', '/login'));
        self::assertSame(Router::FOUND, $router->dispatch('GET', '/login'));
    }

    public function testHeadUsesGetRoutes(): void
    {
        $router = new Router();
        $router->get('/dashboard', static function (): void {});

        self::assertSame(Router::FOUND, $router->dispatch('HEAD', '/dashboard'));
    }
}

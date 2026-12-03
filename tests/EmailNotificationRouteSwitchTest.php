<?php

declare(strict_types=1);

namespace Glueful\Extensions\EmailNotification\Tests;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Extensions\EmailNotification\EmailNotificationServiceProvider;
use Glueful\Routing\Router;
use Glueful\Routing\RouteSwitches;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The /email/* routes sit behind the `emailnotification.routes.enabled` framework route switch: its value is
 * part of the cached route table's signature, so turning it off in `.env` removes the routes
 * instead of leaving them live under the route cache.
 */
final class EmailNotificationRouteSwitchTest extends TestCase
{
    private const SWITCH = 'emailnotification.routes.enabled';

    public function testRoutesRegisterByDefault(): void
    {
        [$routes, $context] = $this->load([]);

        self::assertNotEmpty($routes);
        self::assertContains('PUT /email/templates/{key}', $routes);
        foreach ($routes as $route) {
            self::assertStringContainsString(' /email/', $route);
        }
        self::assertSame(
            '1',
            $context->routeSignatureInputs()[RouteSwitches::SIGNATURE_PREFIX . self::SWITCH] ?? null
        );
    }

    public function testSwitchingOffRemovesEveryRoute(): void
    {
        [$routes, $context] = $this->load([self::SWITCH => false]);

        self::assertSame([], $routes);
        self::assertSame(
            '0',
            $context->routeSignatureInputs()[RouteSwitches::SIGNATURE_PREFIX . self::SWITCH] ?? null
        );
    }

    public function testTheProviderDeclaresTheSwitchWithTheConfigDefault(): void
    {
        $config = require __DIR__ . '/../config/emailnotification.php';

        self::assertSame(
            [self::SWITCH => (bool) $config['routes']['enabled']],
            EmailNotificationServiceProvider::ROUTE_SWITCHES
        );
    }

    /**
     * @param array<string, bool> $overrides
     * @return array{0: list<string>, 1: ApplicationContext} sorted "METHOD /path" routes
     */
    private function load(array $overrides): array
    {
        $context = new ApplicationContext(basePath: sys_get_temp_dir(), environment: 'testing');
        foreach ($overrides as $key => $value) {
            $context->overrideConfig($key, $value);
        }
        $switches = RouteSwitches::forContext($context);
        foreach (EmailNotificationServiceProvider::ROUTE_SWITCHES as $key => $default) {
            $switches->declare($key, $default);
        }
        // Only the route switches: no ApplicationContext binding keeps the route cache off.
        $container = new class ($switches) implements ContainerInterface {
            public function __construct(private RouteSwitches $switches)
            {
            }

            public function get(string $id): mixed
            {
                if ($id === RouteSwitches::class) {
                    return $this->switches;
                }

                throw new \RuntimeException("Unknown service: {$id}");
            }

            public function has(string $id): bool
            {
                return $id === RouteSwitches::class;
            }
        };

        $router = new Router($container);
        (static function (Router $router, string $path): void {
            require $path;
        })($router, dirname(__DIR__) . '/routes.php');

        $routes = array_map(
            static fn (array $route): string => $route['method'] . ' ' . $route['path'],
            $router->getAllRoutes()
        );
        sort($routes);

        return [$routes, $context];
    }
}

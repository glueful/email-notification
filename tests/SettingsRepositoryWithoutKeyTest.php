<?php

declare(strict_types=1);

namespace Glueful\Extensions\EmailNotification\Tests;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Database\Connection;
use Glueful\Encryption\EncryptionService;
use Glueful\Encryption\Exceptions\KeyNotFoundException;
use Glueful\Extensions\EmailNotification\Database\Migrations\CreateEmailSettingsTable;
use Glueful\Extensions\EmailNotification\EmailNotificationServiceProvider;
use Glueful\Extensions\EmailNotification\Settings\SettingsRepository;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The provider's boot() resolves the email channel, which reads its settings through
 * SettingsRepository. Building the repository must not need the app's encryption key: since
 * glueful/framework 1.99 a throw in boot() stops the boot, so an install with no APP_KEY yet could
 * not run any command, including the one that generates the key. Only storing or reading the
 * SMTP password needs it.
 */
final class SettingsRepositoryWithoutKeyTest extends TestCase
{
    private ?string $previousKey = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousKey = $_ENV['APP_KEY'] ?? null;
        unset($_ENV['APP_KEY']);
        putenv('APP_KEY');
    }

    protected function tearDown(): void
    {
        if ($this->previousKey !== null) {
            $_ENV['APP_KEY'] = $this->previousKey;
            putenv('APP_KEY=' . $this->previousKey);
        }
        parent::tearDown();
    }

    public function testTheContainerBuildsTheRepositoryWithoutAKey(): void
    {
        $repository = $this->repositoryFromTheProvider();

        $repository->set('host', 'smtp.example.test');
        self::assertSame('smtp.example.test', $repository->get('host'));
    }

    public function testStoringThePasswordStillNeedsTheKey(): void
    {
        $repository = $this->repositoryFromTheProvider();

        $this->expectException(KeyNotFoundException::class);
        $repository->set('password', 'secret');
    }

    private function repositoryFromTheProvider(): SettingsRepository
    {
        $definition = EmailNotificationServiceProvider::services()[SettingsRepository::class];
        self::assertArrayHasKey('factory', $definition, 'built by a factory, not autowired');

        $repository = ($definition['factory'])($this->containerWithoutKey());
        self::assertInstanceOf(SettingsRepository::class, $repository);

        return $repository;
    }

    private function containerWithoutKey(): ContainerInterface
    {
        $connection = new Connection([
            'engine' => 'sqlite',
            'sqlite' => ['primary' => ':memory:'],
            'pooling' => ['enabled' => false],
        ]);
        (new CreateEmailSettingsTable())->up($connection->getSchemaBuilder());
        $context = new ApplicationContext(sys_get_temp_dir());
        $context->mergeConfigDefaults('encryption', ['key' => '', 'previous_keys' => []]);

        return new class ($connection, $context) implements ContainerInterface {
            public function __construct(private Connection $connection, private ApplicationContext $context)
            {
            }

            public function get(string $id): mixed
            {
                return match ($id) {
                    Connection::class => $this->connection,
                    // As the framework's CoreProvider builds it: the constructor throws with no key.
                    EncryptionService::class => new EncryptionService($this->context),
                    default => throw new \RuntimeException("Unknown service: {$id}"),
                };
            }

            public function has(string $id): bool
            {
                return in_array($id, [Connection::class, EncryptionService::class], true);
            }
        };
    }
}

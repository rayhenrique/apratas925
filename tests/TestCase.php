<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Executa traits do teste garantindo antes o isolamento do banco de testes.
     *
     * @return array<class-string, class-string>
     */
    protected function setUpTraits(): array
    {
        $this->assertSafeTestingDatabase();

        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSafeTestingDatabase();
    }

    /**
     * Impede que testes automatizados rodem contra o banco principal ou usuário privilegiado.
     */
    protected function assertSafeTestingDatabase(): void
    {
        $connection = (string) config('database.default');
        $database = config("database.connections.{$connection}.database");
        $username = config("database.connections.{$connection}.username");

        self::validateTestingDatabaseConfig(
            environment: $this->app->environment(),
            connection: $connection,
            database: is_string($database) ? $database : null,
            username: is_string($username) ? $username : null,
        );
    }

    public static function validateTestingDatabaseConfig(
        string $environment,
        string $connection,
        ?string $database,
        ?string $username,
    ): void {
        if ($environment !== 'testing') {
            throw new RuntimeException(
                "Execução de testes bloqueada fora do ambiente 'testing' (atual: '{$environment}')."
            );
        }

        if ($connection !== 'mysql') {
            throw new RuntimeException(
                "Os testes devem utilizar a conexão 'mysql' (atual: '{$connection}')."
            );
        }

        $expectedDatabase = 'apratas925_testing';
        if (function_exists('config') && app()->bound('config')) {
            $expectedDatabase = (string) config('store.testing_database', 'apratas925_testing');
        }

        if ($database !== $expectedDatabase || ! str_ends_with((string) $database, '_testing')) {
            throw new RuntimeException(
                "Banco de testes inválido [{$database}]. Esperado exclusivamente [{$expectedDatabase}]."
            );
        }

        $forbiddenUsers = ['root', 'apratas925_app'];
        if ($username === null || $username === '' || in_array($username, $forbiddenUsers, true)) {
            throw new RuntimeException(
                "Usuário de banco não permitido para testes [{$username}]."
            );
        }
    }
}

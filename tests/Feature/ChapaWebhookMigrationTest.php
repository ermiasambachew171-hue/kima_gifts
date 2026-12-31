<?php

namespace Tests\Feature;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Grammars\MySqlGrammar;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PDO;
use Tests\TestCase;

class ChapaWebhookMigrationTest extends TestCase
{
    public function test_mysql_schema_requires_an_explicit_first_received_at_datetime(): void
    {
        $connection = new Connection(new PDO('sqlite::memory:'));
        $connection->setSchemaGrammar(new MySqlGrammar($connection));
        $statements = [];

        Schema::shouldReceive('create')
            ->once()
            ->with('chapa_webhook_calls', Mockery::type(Closure::class))
            ->andReturnUsing(function (string $table, Closure $callback) use ($connection, &$statements): void {
                $blueprint = new Blueprint($connection, $table, $callback);
                $blueprint->create();
                $statements = $blueprint->toSql();
            });

        $migration = require database_path('migrations/2026_12_18_000012_create_chapa_webhook_calls_table.php');
        $migration->up();

        $sql = implode("\n", $statements);
        $this->assertStringContainsString('`first_received_at` datetime not null', $sql);
        $this->assertStringNotContainsString('`first_received_at` timestamp', $sql);
    }
}

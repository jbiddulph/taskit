<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class McpOAuthMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_passport_oauth_tables_are_available(): void
    {
        foreach ([
            'oauth_clients' => ['id', 'secret', 'revoked'],
            'oauth_auth_codes' => ['id', 'user_id', 'client_id', 'revoked', 'expires_at'],
            'oauth_access_tokens' => ['id', 'user_id', 'client_id', 'scopes', 'revoked', 'expires_at'],
            'oauth_refresh_tokens' => ['id', 'access_token_id', 'revoked', 'expires_at'],
        ] as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "Missing OAuth table: {$table}");
            $this->assertTrue(Schema::hasColumns($table, $columns), "Missing OAuth columns: {$table}");
        }

        $this->assertTrue(Schema::hasTable('taskit_users'));
    }
}

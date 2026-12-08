<?php

namespace Tests\Feature;

use App\Models\OAuthUser;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\Guards\TokenGuard;
use Laravel\Passport\Passport;
use Tests\TestCase;

class McpOAuthGuardTest extends TestCase
{
    public function test_oauth_guard_is_isolated_from_existing_user_provider(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        config(['passport.public_key' => openssl_pkey_get_details($key)['key']]);

        $this->assertInstanceOf(TokenGuard::class, Auth::guard('mcp_oauth'));
        $this->assertInstanceOf(OAuthenticatable::class, new OAuthUser);
        $this->assertSame('taskit_users', (new OAuthUser)->getTable());
        $this->assertSame(User::class, config('auth.providers.users.model'));
        $this->assertSame('session', config('auth.guards.web.driver'));
        $this->assertNull(Auth::guard('mcp_oauth')->user());
    }

    public function test_mcp_oauth_scopes_are_explicit_and_write_is_not_default(): void
    {
        $this->assertTrue(Passport::hasScope('tasks.read'));
        $this->assertTrue(Passport::hasScope('projects.read'));
        $this->assertTrue(Passport::hasScope('tasks.write'));
        $this->assertFalse(Passport::hasScope('companies.write'));
        $this->assertNotContains('tasks.write', Passport::defaultScopes());
        $this->assertNotContains('*', Passport::defaultScopes());
    }
}

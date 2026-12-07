<?php

namespace Tests\Feature;

use App\Models\OAuthUser;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\Guards\TokenGuard;
use Tests\TestCase;

class McpOAuthGuardTest extends TestCase
{
    public function test_oauth_guard_is_isolated_from_existing_user_provider(): void
    {
        $this->assertInstanceOf(TokenGuard::class, Auth::guard('mcp_oauth'));
        $this->assertInstanceOf(OAuthenticatable::class, new OAuthUser());
        $this->assertSame('taskit_users', (new OAuthUser())->getTable());
        $this->assertSame(User::class, config('auth.providers.users.model'));
        $this->assertSame('session', config('auth.guards.web.driver'));
        $this->assertNull(Auth::guard('mcp_oauth')->user());
    }
}

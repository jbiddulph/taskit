<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Api\V1\McpOAuthController;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\AccessToken;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMcp
{
    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();
        if ($bearer && str_starts_with($bearer, 'zt_live_')) {
            return app(AuthenticatePlatformApi::class)->handle($request, $next);
        }

        if (McpOAuthController::enabled() && $bearer) {
            $oauthUser = Auth::guard('mcp_oauth')->user();
            $token = $oauthUser?->currentAccessToken();
            if ($token instanceof AccessToken && $token->oauth_client_id === (string) config('mcp.client_id')) {
                $user = User::find($oauthUser->getAuthIdentifier());
                if (! McpOAuthController::canConnect($user) || ! $user->company?->userCanAccess($user)) {
                    return response()->json(['message' => 'Company access is required.'], 403);
                }

                $request->attributes->set('platform_company_id', (int) $user->company_id);
                $request->attributes->set('platform_user', $user);
                $request->attributes->set('mcp_oauth_scopes', $token->oauth_scopes);

                return $next($request);
            }
        }

        $challenge = 'Bearer';
        if (McpOAuthController::enabled()) {
            $challenge .= ' resource_metadata="'.McpOAuthController::url('/.well-known/oauth-protected-resource/api/v1/mcp').'"';
        }

        return response()->json(['message' => 'MCP bearer credentials required.'], 401)
            ->header('WWW-Authenticate', $challenge);
    }
}

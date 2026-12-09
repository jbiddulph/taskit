<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Passport\Client;
use Laravel\Passport\Contracts\AuthorizationViewResponse;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Passport;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Token\Parser;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Response;

class McpOAuthController
{
    private const WRITE_SCOPES = ['tasks.write', 'tasks.delete', 'projects.write'];

    public static function url(string $path = ''): string
    {
        return rtrim(config('app.url'), '/').$path;
    }

    public static function enabled(): bool
    {
        return config('mcp.company_id') > 0
            && (filled(config('mcp.client_id')) || filled(config('mcp.chatgpt_client_id')));
    }

    public static function acceptsClient(mixed $clientId): bool
    {
        return is_string($clientId) && $clientId !== ''
            && in_array($clientId, [(string) config('mcp.client_id'), (string) config('mcp.chatgpt_client_id')], true);
    }

    public static function canConnect(?User $user): bool
    {
        return self::enabled() && $user && (int) $user->company_id === config('mcp.company_id');
    }

    public function resourceMetadata()
    {
        abort_unless(self::enabled(), 404);

        return response()->json([
            'resource' => self::url('/api/v1/mcp'),
            'authorization_servers' => [self::url()],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => Passport::scopeIds(),
        ]);
    }

    public function serverMetadata()
    {
        abort_unless(self::enabled(), 404);

        return response()->json([
            'issuer' => self::url(),
            'authorization_endpoint' => self::url('/oauth/authorize'),
            'token_endpoint' => self::url('/oauth/token'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => Passport::scopeIds(),
        ]);
    }

    public function authorize(
        AuthorizationController $controller,
        ServerRequestInterface $psrRequest,
        Request $request,
        ResponseInterface $response,
        AuthorizationViewResponse $view
    ) {
        abort_unless(self::canConnect($request->user()), 403);
        $clientId = $request->query('client_id');
        $challenge = $request->query('code_challenge');
        $checks = [
            'client_id' => self::acceptsClient($clientId),
            'response_type' => $request->query('response_type') === 'code',
            'code_challenge_method' => $request->query('code_challenge_method') === 'S256',
            'code_challenge' => is_string($challenge) && preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge) === 1,
            'resource' => in_array($request->query('resource'), [null, self::url('/api/v1/mcp')], true),
        ];

        $failedChecks = array_keys($checks, false, true);
        if ($failedChecks !== []) {
            Log::warning('MCP OAuth authorization request rejected', ['failed_checks' => $failedChecks]);
            abort(400);
        }

        $scopes = $request->string('scope')->explode(' ')->filter()->all();
        abort_if(array_diff($scopes, Passport::scopeIds()), 400, 'Select supported MCP scopes.');

        $prompt = $request->string('prompt')->explode(' ')->filter();
        if ($clientId === (string) config('mcp.client_id') && config('mcp.offer_write_scopes') && ! $prompt->contains('none')) {
            $scopes = array_unique([...$scopes, ...Passport::defaultScopes(), ...self::WRITE_SCOPES]);
            $params = $psrRequest->getQueryParams();
            $params['scope'] = implode(' ', $scopes);
            $psrRequest = $psrRequest->withQueryParams($params);
            $request->query->set('prompt', $prompt->push('consent')->unique()->implode(' '));
        }

        $request->session()->put('mcp_consent', [$request->user()->getAuthIdentifier(), $clientId]);

        return $controller->authorize($psrRequest, $request, $response, $view);
    }

    public function approve(ApproveAuthorizationController $controller, Request $request, ResponseInterface $response)
    {
        [$userId, $clientId] = $request->session()->pull('mcp_consent', [null, null]);
        abort_unless(
            self::canConnect($request->user())
                && $userId === $request->user()->getAuthIdentifier()
                && self::acceptsClient($clientId),
            403
        );

        return $controller->approve($request, $response);
    }

    public function token(AccessTokenController $controller, ServerRequestInterface $request, ResponseInterface $response)
    {
        $body = (array) $request->getParsedBody();
        $clientId = $body['client_id'] ?? null;
        if (! self::enabled()
            || ! self::acceptsClient($clientId)
            || ! in_array($body['grant_type'] ?? null, ['authorization_code', 'refresh_token'], true)
            || ! in_array($body['resource'] ?? null, [null, self::url('/api/v1/mcp')], true)) {
            return response()->json(['error' => 'invalid_request'], 400);
        }

        // Serialize exchanges and disconnects so a refresh cannot outlive revocation.
        return DB::transaction(function () use ($controller, $request, $response, $clientId) {
            $client = self::lockClient($clientId);
            if (! $client || $client->revoked || $client->confidential()) {
                return response()->json(['error' => 'invalid_client'], 400);
            }

            $issued = $controller->issueToken($request, $response);

            return $clientId === (string) config('mcp.chatgpt_client_id') || config('mcp.offer_write_scopes')
                ? $this->includeGrantedScopes($issued)
                : $issued;
        });
    }

    private function includeGrantedScopes(Response $issued): Response
    {
        if (! $issued->isSuccessful()) {
            return $issued;
        }

        $payload = json_decode($issued->getContent(), true, flags: JSON_THROW_ON_ERROR);
        // Read the scope claim on the access token just issued by Passport.
        $token = (new Parser(new JoseEncoder))->parse($payload['access_token']);
        $payload['scope'] = implode(' ', $token->claims()->get('scopes'));

        return $issued->setContent(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function settings(Request $request)
    {
        abort_unless(self::canConnect($request->user()), 403);

        return view('oauth.settings', [
            'endpoint' => self::url('/api/v1/mcp'),
            'museEnabled' => filled(config('mcp.client_id')),
            'chatgptEnabled' => filled(config('mcp.chatgpt_client_id')),
        ]);
    }

    public function disconnect(Request $request)
    {
        abort_unless(self::canConnect($request->user()), 403);
        $userId = $request->user()->getAuthIdentifier();

        $connector = $request->input('connector', 'muse');
        abort_unless(in_array($connector, ['muse', 'chatgpt'], true), 400);
        $clientId = (string) config($connector === 'chatgpt' ? 'mcp.chatgpt_client_id' : 'mcp.client_id');
        $name = $connector === 'chatgpt' ? 'ChatGPT' : 'Muse';

        DB::transaction(function () use ($userId, $clientId) {
            $client = self::lockClient($clientId);
            abort_unless($client, 404);

            $tokens = $client->tokens()->where('user_id', $userId);
            Passport::refreshToken()->newQuery()
                ->whereIn('access_token_id', (clone $tokens)->select('id'))
                ->update(['revoked' => true]);
            $tokens->update(['revoked' => true]);
            $client->authCodes()->where('user_id', $userId)->update(['revoked' => true]);
        });

        $request->session()->forget(['mcp_consent', 'authRequest', 'authToken']);

        return redirect()->route('platform.muse.settings')->with('success', $name.' access revoked.');
    }

    private static function lockClient(string $clientId): ?Client
    {
        return Passport::client()->newQuery()->lockForUpdate()->find($clientId);
    }
}

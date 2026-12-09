<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Company;
use App\Models\Project;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\ClientRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class McpIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $code): array
    {
        $company = Company::create(['name' => $code, 'code' => $code, 'subscription_type' => 'MAXI']);
        $user = User::factory()->create(['company_id' => $company->id]);
        $project = Project::create(['name' => $code, 'key' => $code, 'color' => '#000000', 'owner_id' => $user->id, 'company_id' => $company->id, 'is_active' => true]);

        return [$company, $user, $project];
    }

    private function rpc(string $method, array $params = []): array
    {
        return ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params];
    }

    public function test_anonymous_requests_are_rejected(): void
    {
        $this->postJson('/api/v1/mcp', $this->rpc('tools/list'))->assertUnauthorized();
    }

    public function test_scopes_and_invalid_arguments(): void
    {
        [$company, $user] = $this->fixture('MCPA');
        $key = ApiKey::generate($company, 'MCP', $user, ['tasks.read'])['plain_text_key'];
        $this->withToken($key)->postJson('/api/v1/mcp', $this->rpc('initialize'))->assertOk()->assertJsonPath('result.serverInfo.name', 'ZapTask');
        $this->postJson('/api/v1/mcp', $this->rpc('tools/list'))->assertOk()->assertJsonCount(1, 'result.tools')->assertJsonPath('result.tools.0.name', 'list_tasks');
        $this->postJson('/api/v1/mcp', $this->rpc('tools/call', ['name' => 'list_projects']))->assertJsonPath('error.code', -32602);
        $this->postJson('/api/v1/mcp', $this->rpc('tools/call', ['name' => 'list_tasks', 'arguments' => ['company_id' => 999]]))->assertJsonPath('error.code', -32602);
        $this->postJson('/api/v1/mcp', $this->rpc('tools/call', ['name' => 'list_tasks', 'arguments' => ['page' => 0]]))->assertJsonPath('error.code', -32602);
    }

    public function test_reads_are_paginated_and_company_scoped(): void
    {
        [$company, $user, $project] = $this->fixture('MCPB');
        [$other, $outsider, $foreign] = $this->fixture('MCPC');
        foreach (range(1, 21) as $i) {
            Todo::create(['user_id' => $user->id, 'company_id' => $company->id, 'project_id' => $project->id, 'title' => 'Local '.$i, 'description' => 'Private detail', 'priority' => 'Medium', 'status' => 'todo', 'type' => 'Task']);
        }
        Todo::create(['user_id' => $outsider->id, 'company_id' => $other->id, 'project_id' => $foreign->id, 'title' => 'Foreign secret', 'priority' => 'Medium', 'status' => 'todo', 'type' => 'Task']);
        $key = ApiKey::generate($company, 'MCP', $user, ['tasks.read', 'projects.read'])['plain_text_key'];
        $this->withToken($key);
        foreach ([1 => 20, 2 => 1] as $page => $count) {
            $response = $this->postJson('/api/v1/mcp', $this->rpc('tools/call', ['name' => 'list_tasks', 'arguments' => ['page' => $page]]))->assertOk()->assertJsonPath('result.isError', false);
            $data = json_decode($response->json('result.content.0.text'), true, 512, JSON_THROW_ON_ERROR);
            $this->assertCount($count, $data['items']);
            $this->assertSame($page === 1, $data['has_more']);
            foreach ($data['items'] as $item) {
                $this->assertStringStartsWith('Local ', $item['title']);
                $this->assertArrayNotHasKey('description', $item);
            }
        }
        $response = $this->postJson('/api/v1/mcp', $this->rpc('tools/call', ['name' => 'list_projects']))->assertOk();
        $data = json_decode($response->json('result.content.0.text'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([$project->id], array_column($data['items'], 'id'));
    }

    public function test_protocol_negotiation_and_transport_validation(): void
    {
        [$company, $user] = $this->fixture('MCPD');
        $key = ApiKey::generate($company, 'MCP', $user, ['tasks.read'])['plain_text_key'];
        $this->withToken($key);
        foreach (['2025-03-26', '2025-06-18'] as $version) {
            $this->postJson('/api/v1/mcp', $this->rpc('initialize', ['protocolVersion' => $version]))
                ->assertOk()->assertJsonPath('result.protocolVersion', $version);
        }
        $this->postJson('/api/v1/mcp', $this->rpc('initialize', ['protocolVersion' => 'unknown']))
            ->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18');
        $this->postJson('/api/v1/mcp', $this->rpc('ping'), ['MCP-Protocol-Version' => 'unknown'])->assertStatus(400);
        $this->postJson('/api/v1/mcp', $this->rpc('ping'), ['Origin' => 'https://untrusted.example'])->assertForbidden();
        $this->postJson('/api/v1/mcp', ['jsonrpc' => '2.0', 'id' => [], 'method' => 'ping'])->assertJsonPath('error.code', -32600);
        $this->postJson('/api/v1/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
    }

    public static function oauthClients(): array
    {
        return ['Muse' => [false], 'ChatGPT' => [true]];
    }

    #[DataProvider('oauthClients')]
    public function test_oauth_pkce_refresh_write_and_disconnect(bool $chatgpt): void
    {
        [$company, $user, $project] = $this->fixture('MCPO');
        [, $outsider, $foreign] = $this->fixture('MCPF');
        // A project explicitly assigned to another company stays foreign after its owner moves.
        $foreign->update(['owner_id' => $user->id]);

        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
            'Muse', ['https://client.example/callback'], confidential: false
        );
        $chatgptClient = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
            'ChatGPT', ['https://chatgpt.example/callback'], confidential: false
        );
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $private);
        config([
            'mcp.client_id' => $client->id,
            'mcp.chatgpt_client_id' => $chatgptClient->id,
            'mcp.company_id' => $company->id,
            'mcp.offer_write_scopes' => true,
            'mcp.photo_uploads_enabled' => true,
            'passport.private_key' => $private,
            'passport.public_key' => openssl_pkey_get_details($key)['key'],
        ]);

        $this->postJson('/api/v1/mcp', $this->rpc('initialize'))->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer resource_metadata="'.rtrim(config('app.url'), '/').'/.well-known/oauth-protected-resource/api/v1/mcp"');
        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()->assertJsonPath('code_challenge_methods_supported', ['S256']);
        $this->getJson('/.well-known/oauth-protected-resource/api/v1/mcp')
            ->assertOk()->assertJsonPath('bearer_methods_supported', ['header']);

        $client = $chatgpt ? $chatgptClient : $client;
        $verifier = str_repeat('a', 64);
        $query = [
            'response_type' => 'code',
            'client_id' => $client->id,
            'redirect_uri' => $chatgpt ? 'https://chatgpt.example/callback' : 'https://client.example/callback',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'scope' => $chatgpt ? 'projects.read tasks.read tasks.write tasks.delete projects.write' : 'projects.read tasks.read',
            'state' => 'muse-state',
        ];

        $this->actingAs($outsider)->get('/oauth/authorize?'.http_build_query($query))->assertForbidden();
        $this->get('/settings/platform/muse')->assertForbidden();
        $this->actingAs($user)->get('/settings/platform/muse')->assertOk()->assertSee('/api/v1/mcp');
        $this->get('/oauth/authorize?'.http_build_query(['code_challenge_method' => 'plain'] + $query))
            ->assertBadRequest();
        $this->get('/oauth/authorize?'.http_build_query($query))->assertOk()->assertSee($client->name)->assertSee('Create and update tasks')->assertSee('Delete tasks')->assertSee('Create and update projects');
        $redirect = $this->post('/oauth/authorize', ['auth_token' => session('authToken')])->assertRedirect();
        parse_str(parse_url($redirect->headers->get('Location'), PHP_URL_QUERY), $callback);
        $this->assertSame('muse-state', $callback['state']);

        $exchange = [
            'grant_type' => 'authorization_code', 'client_id' => $client->id, 'code' => $callback['code'],
            'redirect_uri' => $query['redirect_uri'], 'code_verifier' => $verifier,
        ];
        $this->post('/oauth/token', ['code_verifier' => str_repeat('b', 64)] + $exchange)
            ->assertStatus(400);
        $issued = $this->post('/oauth/token', $exchange)->assertOk()->json();

        $this->assertContains('tasks.write', explode(' ', $issued['scope']));
        $this->assertContains('tasks.delete', explode(' ', $issued['scope']));
        $this->assertContains('projects.write', explode(' ', $issued['scope']));

        $call = fn (string $name, array $arguments) => $this->rpc('tools/call', compact('name', 'arguments'));
        $this->postJson('/api/v1/mcp', $this->rpc('tools/list'))->assertUnauthorized();
        $this->withToken($issued['access_token']);
        $this->postJson('/api/v1/mcp', $this->rpc('tools/list'))->assertOk()->assertJsonCount(16, 'result.tools');
        $this->postJson('/api/v1/mcp', $call('create_task', ['project_id' => $foreign->id, 'title' => 'Foreign']))
            ->assertJsonPath('result.isError', true);
        $created = $this->postJson('/api/v1/mcp', $call('create_task', ['project_id' => $project->id, 'title' => 'Muse task', 'description' => 'Original notes', 'priority' => 'High', 'assignee_id' => $user->id, 'due_date' => '2027-01-15', 'tags' => 'Maintenance, Compliance', 'location_address' => 'Test address']))
            ->assertOk()->assertJsonPath('result.isError', false);
        $task = json_decode($created->json('result.content.0.text'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['Maintenance', 'Compliance'], $task['tags']);
        $this->assertSame('Original notes', $task['description']);
        $this->assertSame($user->name, $task['assignee']);
        $this->postJson('/api/v1/mcp', $call('update_task', ['task_id' => $task['id'], 'assignee_id' => $outsider->id]))
            ->assertJsonPath('result.isError', true);
        $this->postJson('/api/v1/mcp', $call('update_task', ['task_id' => $task['id'], 'project_id' => $foreign->id]))
            ->assertJsonPath('result.isError', true);
        $this->postJson('/api/v1/mcp', $call('update_task', ['task_id' => $task['id'], 'priority' => 'Critical', 'due_date' => null]))
            ->assertJsonPath('result.isError', false);
        $this->assertDatabaseHas('taskit_todos', ['id' => $task['id'], 'description' => 'Original notes', 'priority' => 'Critical', 'due_date' => null]);
        $this->postJson('/api/v1/mcp', $call('get_task', ['task_id' => $task['id']]))
            ->assertJsonPath('result.isError', false);
        foreach (['in-progress', 'qa-testing', 'done'] as $status) {
            $this->postJson('/api/v1/mcp', $call('update_task', ['task_id' => $task['id'], 'status' => $status]))
                ->assertJsonPath('result.isError', false);
            $this->assertDatabaseHas('taskit_todos', ['id' => $task['id'], 'status' => $status]);
        }
        $this->assertDatabaseHas('taskit_todos', ['id' => $task['id'], 'status' => 'done', 'company_id' => $company->id]);

        $createdProject = $this->postJson('/api/v1/mcp', $call('create_project', ['name' => 'Muse Project']))
            ->assertJsonPath('result.isError', false);
        $newProject = json_decode($createdProject->json('result.content.0.text'), true, 512, JSON_THROW_ON_ERROR);
        $this->postJson('/api/v1/mcp', $call('update_project', ['project_id' => $foreign->id, 'name' => 'Foreign']))
            ->assertJsonPath('result.isError', true);
        $this->postJson('/api/v1/mcp', $call('update_project', ['project_id' => $newProject['id'], 'name' => 'Renamed by Muse']))
            ->assertJsonPath('result.isError', false);
        $this->assertDatabaseHas('taskit_projects', ['id' => $newProject['id'], 'name' => 'Renamed by Muse', 'company_id' => $company->id]);
        $child = Todo::create(['user_id' => $user->id, 'company_id' => $company->id, 'project_id' => $project->id, 'parent_task_id' => $task['id'], 'title' => 'Child', 'priority' => 'Medium', 'status' => 'todo', 'type' => 'Task']);
        $this->postJson('/api/v1/mcp', $call('update_task', ['task_id' => $task['id'], 'project_id' => $newProject['id']]))
            ->assertJsonPath('result.isError', false);
        $this->assertDatabaseHas('taskit_todos', ['id' => $child->id, 'project_id' => $newProject['id']]);
        $this->assertSame(Todo::find($task['id'])->project_group_id, $child->fresh()->project_group_id);
        \Illuminate\Support\Facades\Storage::fake('task_attachments');
        $image = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII=';
        $photoArgs = ['task_id' => $task['id'], 'filename' => 'photo.png', 'image_base64' => $image];
        $this->postJson('/api/v1/mcp', $call('upload_task_photo', ['image_base64' => base64_encode('not an image')] + $photoArgs))
            ->assertJsonPath('result.isError', true);
        $uploaded = $this->postJson('/api/v1/mcp', $call('upload_task_photo', $photoArgs))->assertJsonPath('result.isError', false);
        $photo = json_decode($uploaded->json('result.content.0.text'), true, 512, JSON_THROW_ON_ERROR);
        $attachment = \App\Models\TodoAttachment::findOrFail($photo['id']);
        \Illuminate\Support\Facades\Storage::disk('task_attachments')->assertExists(substr($attachment->file_path, strlen('supabase:')));
        $this->postJson('/api/v1/mcp', $call('replace_task_photo', ['photo_id' => $photo['id']] + $photoArgs))
            ->assertJsonPath('result.isError', false);
        $this->postJson('/api/v1/mcp', $call('remove_task_photo', ['task_id' => $task['id'], 'photo_id' => $photo['id']]))
            ->assertJsonPath('result.isError', false);
        $this->assertDatabaseMissing('taskit_todo_attachments', ['id' => $photo['id']]);
        $this->postJson('/api/v1/mcp', $call('delete_task', ['task_id' => $task['id']]))
            ->assertJsonPath('result.isError', false);
        $this->assertNull(Todo::find($task['id']));

        $refresh = ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'refresh_token' => $issued['refresh_token']];
        $rotated = $this->flushHeaders()->post('/oauth/token', ['scope' => 'tasks.read'] + $refresh)->assertOk()->json();
        $this->assertSame('tasks.read', $rotated['scope']);
        Auth::forgetGuards();
        $this->actingAs($user)->withToken($rotated['access_token'])
            ->postJson('/api/v1/mcp', $this->rpc('tools/list'))->assertOk()->assertJsonCount(1, 'result.tools');
        $this->postJson('/api/v1/mcp', $call('update_task', ['task_id' => $task['id'], 'status' => 'todo']))
            ->assertJsonPath('error.code', -32602);
        $this->postJson('/api/v1/mcp', $call('delete_task', ['task_id' => $task['id']]))
            ->assertJsonPath('error.code', -32602);
        $this->postJson('/api/v1/mcp', $call('create_project', ['name' => 'Read-only connection']))
            ->assertJsonPath('error.code', -32602);
        $this->flushHeaders();
        $this->post('/oauth/token', $refresh)->assertStatus(400);
        $this->delete('/settings/platform/muse', ['connector' => $chatgpt ? 'chatgpt' : 'muse'])->assertRedirect();
        Auth::forgetGuards();
        $this->withToken($rotated['access_token'])->postJson('/api/v1/mcp', $this->rpc('tools/list'))->assertUnauthorized();
        $this->flushHeaders()->post('/oauth/token', ['refresh_token' => $rotated['refresh_token']] + $refresh)->assertStatus(400);
    }
}

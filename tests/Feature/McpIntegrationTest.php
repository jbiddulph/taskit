<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Company;
use App\Models\Project;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}

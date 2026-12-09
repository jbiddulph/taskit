<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Project;
use App\Models\Todo;
use App\Models\User;
use App\Services\TaskInlineImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivateTaskImagesTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $code): array
    {
        $company = Company::create(['name' => $code, 'code' => $code, 'subscription_type' => 'MAXI']);
        $user = User::factory()->create(['company_id' => $company->id]);
        $project = Project::create(['name' => $code, 'key' => $code, 'color' => '#000000', 'owner_id' => $user->id, 'company_id' => $company->id, 'is_active' => true]);

        return [$company, $user, $project];
    }

    private function task(User $user, Project $project, string $description): Todo
    {
        return Todo::create(['user_id' => $user->id, 'company_id' => $user->company_id, 'project_id' => $project->id, 'title' => 'Photo task', 'description' => $description, 'priority' => 'Medium', 'status' => 'todo', 'type' => 'Task']);
    }

    public function test_private_upload_retrieval_and_company_isolation(): void
    {
        Storage::fake('task_attachments');
        [$company, $user, $project] = $this->fixture('IMGA');
        [, $outsider, $otherProject] = $this->fixture('IMGB');

        $response = $this->actingAs($user)->post('/media/task-images', ['image' => UploadedFile::fake()->image('photo.jpg')], ['Accept' => 'application/json'])->assertCreated();
        $url = $response->json('url');
        $key = substr($url, strlen('/media/task-images/'));
        $this->assertStringStartsWith($company->id.'/inline/'.$user->id.'/', $key);
        Storage::disk('task_attachments')->assertExists($key);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $html = '<img src="'.$url.'">';
        $task = $this->task($user, $project, $html);
        $copy = $this->task($user, $project, $html);
        $this->actingAs($outsider)->get($url)->assertNotFound();
        try {
            $this->task($outsider, $otherProject, $html);
            $this->fail('Foreign image accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('description', $e->errors());
        }
        $task->delete();
        app(TaskInlineImageStorage::class)->deleteUnreferenced($key, $company->id);
        Storage::disk('task_attachments')->assertExists($key);
        $copy->delete();
        app(TaskInlineImageStorage::class)->deleteUnreferenced($key, $company->id);
        Storage::disk('task_attachments')->assertMissing($key);
    }

    public function test_legacy_images_remain_visible_to_the_owning_company_only(): void
    {
        config(['services.supabase_storage.url' => 'https://example.supabase.co']);
        Storage::fake('task_attachments');
        [$company, $user, $project] = $this->fixture('IMGC');
        [, $outsider] = $this->fixture('IMGD');
        $file = UploadedFile::fake()->image('old.jpg');
        Storage::disk('task_attachments')->put('todos/old.jpg', $file->getContent());
        $task = Todo::withoutEvents(fn () => $this->task($user, $project, '<img src="https://example.supabase.co/storage/v1/object/public/taskit/todos/old.jpg">'));
        $this->assertStringContainsString('/media/task-images/legacy/old.jpg', $task->description);
        $this->actingAs($user)->get('/media/task-images/legacy/old.jpg')->assertOk();
        $this->actingAs($outsider)->get('/media/task-images/legacy/old.jpg')->assertNotFound();
    }

    public function test_company_logo_is_uploaded_and_served_without_public_storage_url(): void
    {
        Storage::fake('task_attachments');
        [$company, $user] = $this->fixture('IMGE');
        [, $outsider] = $this->fixture('IMGF');
        $this->actingAs($user)->post('/settings/company-logo/upload', ['logo' => UploadedFile::fake()->image('logo.png')])->assertRedirect();
        $company->refresh();
        $this->assertSame('/media/company-logo/'.$company->id, $company->logo_url);
        $this->get($company->logo_url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($outsider)->get($company->logo_url)->assertNotFound();
    }
}

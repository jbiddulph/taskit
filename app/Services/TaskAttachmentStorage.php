<?php

namespace App\Services;

use App\Models\Todo;
use App\Models\TodoAttachment;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class TaskAttachmentStorage
{
    public function path(Todo $task, string $filename): string
    {
        $companyId = $task->company_id ?: $task->user()->value('company_id');
        if (! $companyId || ! $task->project_id || ! $task->id || ! preg_match('/^[a-zA-Z0-9_.-]+$/D', $filename)) {
            throw new RuntimeException('Invalid task attachment path.');
        }

        return 'supabase:'.$companyId.'/tasks/'.$task->project_id.'/'.$task->id.'/'.$filename;
    }

    public function put(string $path, string $bytes, string $mime): bool
    {
        [$disk, $key] = $this->resolve($path);

        return Storage::disk($disk)->put($key, $bytes, ['ContentType' => $mime]);
    }

    public function exists(string $path): bool
    {
        [$disk, $key] = $this->resolve($path);

        return Storage::disk($disk)->exists($key);
    }

    public function get(string $path): ?string
    {
        [$disk, $key] = $this->resolve($path);

        return Storage::disk($disk)->get($key);
    }

    public function download(string $path, string $name)
    {
        [$disk, $key] = $this->resolve($path);

        return Storage::disk($disk)->download($key, $name);
    }

    public function delete(string $path): void
    {
        // Never remove an object still referenced by another attachment.
        if (TodoAttachment::query()->where('file_path', $path)->exists()) {
            return;
        }
        [$disk, $key] = $this->resolve($path);
        if (! Storage::disk($disk)->delete($key)) {
            throw new RuntimeException('Task attachment storage deletion failed.');
        }
    }

    private function resolve(string $path): array
    {
        if (preg_match('#^supabase:([0-9]+/tasks/[0-9]+/[0-9]+/[a-zA-Z0-9_-]+[.][a-zA-Z0-9]+)$#D', $path, $matches)) {
            return ['task_attachments', $matches[1]];
        }
        if (preg_match('#^todo-attachments/[a-zA-Z0-9_.-]+$#D', $path) && ! str_contains($path, '..')) {
            return ['private', $path];
        }

        throw new RuntimeException('Invalid stored task attachment reference.');
    }
}

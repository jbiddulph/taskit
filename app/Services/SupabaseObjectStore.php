<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Stores property photos in Supabase Storage at {company_id}/{site_id}/{filename}.
 * S3 credentials are server-only; no browser RLS permissions are required.
 */
class SupabaseObjectStore
{
    public function put(string $path, string $contents, string $mime): void
    {
        if (! Storage::disk($this->disk())->put($path, $contents, ['ContentType' => $mime])) {
            throw new RuntimeException('Could not store the photo in Supabase.');
        }
    }

    public function get(string $path): ?string
    {
        if ($path === '') {
            return null;
        }
        $disk = Storage::disk(str_starts_with($path, 'site-photos/') ? 'private' : $this->disk());

        return $disk->exists($path) ? $disk->get($path) : null;
    }

    public function delete(string $path): void
    {
        if ($path === '') {
            return;
        }
        $disk = Storage::disk(str_starts_with($path, 'site-photos/') ? 'private' : $this->disk());
        if (! $disk->delete($path)) {
            throw new RuntimeException('Could not delete the photo from Supabase.');
        }
    }

    private function disk(): string
    {
        return app()->environment('testing') ? 'supabase' : 'task_attachments';
    }
}

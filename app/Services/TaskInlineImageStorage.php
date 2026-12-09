<?php

namespace App\Services;

use App\Models\Todo;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TaskInlineImageStorage
{
    private const FILE = '[a-zA-Z0-9-]+\.(?:jpg|jpeg|png|webp|gif)';

    public function upload(User $user, \Illuminate\Http\UploadedFile $file): string
    {
        $extension = match ($file->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            default => throw new \RuntimeException('Unsupported image type.'),
        };
        $path = $user->company_id.'/inline/'.$user->id.'/'.Str::uuid().'.'.$extension;
        if (! Storage::disk('task_attachments')->put($path, $file->getContent(), ['ContentType' => $file->getMimeType()])) {
            throw new \RuntimeException('Image upload failed.');
        }

        return '/media/task-images/'.$path;
    }

    public static function legacyPrefix(): string
    {
        return rtrim((string) config('services.supabase_storage.url'), '/').'/storage/v1/object/public/taskit/';
    }

    public static function rewrite(?string $html): ?string
    {
        if ($html === null || ! config('services.supabase_storage.url')) {
            return $html;
        }

        return preg_replace(
            '~'.preg_quote(self::legacyPrefix().'todos/', '~').'('.self::FILE.')(?=["\x27\s<]|$)~i',
            '/media/task-images/legacy/$1',
            $html
        );
    }

    public static function paths(?string $html): array
    {
        preg_match_all('~(?:^|["\x27\s])(/media/task-images/(?:legacy/'.self::FILE.'|[0-9]+/inline/[0-9]+/'.self::FILE.'))(?=["\x27\s<]|$)~i', self::rewrite($html) ?? '', $matches);

        return array_values(array_unique(array_map(fn ($url) => substr($url, strlen('/media/task-images/')), $matches[1])));
    }

    public static function valid(string $path): bool
    {
        return (bool) preg_match('~^(?:legacy/'.self::FILE.'|[0-9]+/inline/[0-9]+/'.self::FILE.')$~D', $path);
    }

    public function canRead(User $user, string $path): bool
    {
        if (! self::valid($path) || ! $user->company_id || ! $user->company?->userCanAccess($user)) {
            return false;
        }
        $parts = explode('/', $path);
        if ($parts[0] !== 'legacy') {
            if ((int) $parts[0] !== (int) $user->company_id) {
                return false;
            }
            if ((int) $parts[2] === (int) $user->id) {
                return true;
            }
        }
        $found = false;
        foreach ($this->references($path) as $task) {
            $company = (int) ($task->company_id ?: $task->user?->company_id);
            if ($company !== (int) $user->company_id) {
                if ($parts[0] === 'legacy') {
                    return false; // Ambiguous legacy ownership: do not expose.
                }
                continue;
            }
            if ($task->project && $task->project->canAccess($user->id)
                && (! $task->project->company_id || (int) $task->project->company_id === $company)) {
                $found = true;
            }
        }

        return $found;
    }

    public function validateReferences(Todo $todo): void
    {
        $companyId = (int) ($todo->company_id ?: $todo->user?->company_id);
        $new = array_diff(self::paths($todo->getAttributes()['description'] ?? null), self::paths($todo->getRawOriginal('description')));
        foreach ($new as $path) {
            if (str_starts_with($path, $companyId.'/inline/') && $companyId > 0) {
                continue;
            }
            if (str_starts_with($path, 'legacy/')) {
                $owned = false;
                foreach ($this->references($path) as $reference) {
                    if ((int) ($reference->company_id ?: $reference->user?->company_id) !== $companyId) {
                        $owned = false;
                        break;
                    }
                    $owned = true;
                }
                if ($owned && $companyId > 0) {
                    continue;
                }
            }
            throw \Illuminate\Validation\ValidationException::withMessages(['description' => 'Image does not belong to this company.']);
        }
    }

    private function references(string $path): iterable
    {
        // The filename is restricted to safe characters; verify exact parsed references.
        foreach (Todo::query()->where('description', 'like', '%'.basename($path).'%')->with(['user', 'project'])->lazyById(100) as $task) {
            if (in_array($path, self::paths($task->getRawOriginal('description')), true)) {
                yield $task;
            }
        }
    }

    public function response(string $path)
    {
        abort_unless(self::valid($path), 404);
        $key = str_starts_with($path, 'legacy/') ? 'todos/'.basename($path) : $path;
        $disk = Storage::disk('task_attachments');
        abort_unless($disk->exists($key), 404);
        $bytes = $disk->get($key);
        $mime = @getimagesizefromstring($bytes)['mime'] ?? '';
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true), 404);

        return response($bytes, 200, ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function deleteUnreferenced(string $path, int $companyId): void
    {
        if (! self::valid($path) || ! str_starts_with($path, $companyId.'/inline/')) {
            return; // Legacy files lack trustworthy company ownership; migrate separately.
        }
        foreach ($this->references($path) as $task) {
            return;
        }
        if (! Storage::disk('task_attachments')->delete($path)) {
            throw new \RuntimeException('Inline image deletion failed.');
        }
    }
}

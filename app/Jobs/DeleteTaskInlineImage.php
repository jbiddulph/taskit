<?php

namespace App\Jobs;

use App\Services\TaskInlineImageStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeleteTaskInlineImage implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    public function __construct(public string $path, public int $companyId) {}

    public function backoff(): array
    {
        return [60, 300, 900, 3600, 7200, 14400, 28800];
    }

    public function handle(TaskInlineImageStorage $storage): void
    {
        $storage->deleteUnreferenced($this->path, $this->companyId);
    }
}

<?php

namespace App\Jobs;

use App\Services\TaskAttachmentStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeleteTaskAttachmentObject implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    public function backoff(): array
    {
        return [60, 300, 900, 3600, 7200, 14400, 28800];
    }

    public function handle(TaskAttachmentStorage $storage): void
    {
        $storage->delete($this->path);
    }

    public function __construct(public string $path) {}
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Todo extends Model
{
    use HasFactory;

    protected $table = 'taskit_todos';

    protected $fillable = [
        'user_id',
        'project_id',
        'project_group_id',
        'parent_task_id',
        'title',
        'description',
        'priority',
        'type',
        'card_icon',
        'outline_color',
        'tags',
        'assignee',
        'due_date',
        'location_name',
        'location_address',
        'latitude',
        'longitude',
        'checked_in_at',
        'checked_in_latitude',
        'checked_in_longitude',
        'story_points',
        'status',
        'order',
        'company_id',
        'workspace_id',
        'operational_object_id',
        'compliance_requirement_id',
        'source',
        'category',
        'metadata',
        'recurrence',
        'completed_at',
        'inspection_id',
    ];

    protected $casts = [
        'tags' => 'array',
        'metadata' => 'array',
        'recurrence' => 'array',
        'due_date' => 'date',
        'completed_at' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
        'checked_in_at' => 'datetime',
        'checked_in_latitude' => 'float',
        'checked_in_longitude' => 'float',
        'story_points' => 'integer',
    ];

    /**
     * Platform API alias: asset_id maps to operational_object_id.
     */
    public function getAssetIdAttribute(): ?int
    {
        return $this->operational_object_id;
    }

    public function setAssetIdAttribute(?int $value): void
    {
        $this->attributes['operational_object_id'] = $value;
    }

    protected $dates = [
        'due_date',
        'created_at',
        'updated_at',
    ];

    public function getDescriptionAttribute($value): ?string
    {
        return \App\Services\TaskInlineImageStorage::rewrite($value);
    }

    // Relationships
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function projectGroup(): BelongsTo
    {
        return $this->belongsTo(ProjectGroup::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TodoComment::class)->orderBy('created_at', 'desc');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TodoAttachment::class)->orderBy('created_at', 'desc');
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function operationalObject(): BelongsTo
    {
        return $this->belongsTo(OperationalObject::class);
    }

    /**
     * Platform alias for specialised apps — assets are operational objects.
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(OperationalObject::class, 'operational_object_id');
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(TodoChecklistItem::class)->orderBy('position');
    }

    public function complianceRequirement(): BelongsTo
    {
        return $this->belongsTo(ComplianceRequirement::class);
    }

    public function dashboardUrl(): string
    {
        $query = array_filter([
            'todo' => $this->id,
            'project' => $this->project_id,
        ]);

        return '/dashboard'.($query !== [] ? '?'.http_build_query($query) : '');
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    protected static function booted(): void
    {
        static::deleting(function (Todo $todo): void {
            // Delete individually before foreign-key cascades can bypass model events.
            foreach ($todo->subtasks()->get() as $child) {
                $child->delete();
            }
            foreach ($todo->attachments()->get() as $attachment) {
                $attachment->delete();
            }
        });

        static::deleted(function (Todo $todo): void {
            $companyId = (int) ($todo->company_id ?: $todo->user?->company_id);
            foreach (\App\Services\TaskInlineImageStorage::paths($todo->getRawOriginal('description')) as $path) {
                \App\Jobs\DeleteTaskInlineImage::dispatch($path, $companyId)->afterCommit();
            }
        });

        static::updated(function (Todo $todo): void {
            if ($todo->wasChanged('description')) {
                $companyId = (int) ($todo->company_id ?: $todo->user?->company_id);
                $removed = array_diff(
                    \App\Services\TaskInlineImageStorage::paths($todo->getRawOriginal('description')),
                    \App\Services\TaskInlineImageStorage::paths($todo->getAttributes()['description'] ?? null)
                );
                foreach ($removed as $path) {
                    \App\Jobs\DeleteTaskInlineImage::dispatch($path, $companyId)->afterCommit();
                }
            }
        });

        static::saving(function (Todo $todo): void {
            if (! $todo->company_id && $todo->project_id) {
                $todo->company_id = Project::query()->whereKey($todo->project_id)->value('company_id');
            }

            if (! $todo->company_id && $todo->user_id) {
                $todo->company_id = User::query()->whereKey($todo->user_id)->value('company_id');
            }
            if ($todo->isDirty('description')) {
                app(\App\Services\TaskInlineImageStorage::class)->validateReferences($todo);
            }
        });
    }

    // Parent-child relationships for subtasks
    public function parentTask(): BelongsTo
    {
        return $this->belongsTo(Todo::class, 'parent_task_id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(Todo::class, 'parent_task_id')->orderBy('created_at', 'asc');
    }

    // Check if this todo is a subtask
    public function isSubtask(): bool
    {
        return ! is_null($this->parent_task_id);
    }

    // Check if this todo has subtasks
    public function hasSubtasks(): bool
    {
        return $this->subtasks()->count() > 0;
    }

    // Scopes
    public function scopeForUser(Builder $query, User $user): void
    {
        $query->where('user_id', $user->id);
    }

    public function scopeForCompany(Builder $query, int $companyId): void
    {
        $query->where(function (Builder $q) use ($companyId) {
            $q->where('company_id', $companyId)
                ->orWhereHas('user', function ($userQuery) use ($companyId) {
                    $userQuery->where('company_id', $companyId);
                });
        });
    }

    public function scopeForProject(Builder $query, int $projectId): void
    {
        $query->where('project_id', $projectId);
    }

    public function scopeForProjectGroup(Builder $query, int $projectGroupId): void
    {
        $query->where('project_group_id', $projectGroupId);
    }

    public function scopeByStatus(Builder $query, string $status): void
    {
        $query->where('status', $status);
    }

    public function scopeByPriority(Builder $query, string $priority): void
    {
        $query->where('priority', $priority);
    }

    public function scopeByType(Builder $query, string $type): void
    {
        $query->where('type', $type);
    }

    public function scopeByAssignee(Builder $query, string $assignee): void
    {
        $query->where('assignee', $assignee);
    }

    public function scopeOverdue(Builder $query): void
    {
        $query->where('due_date', '<', now()->startOfDay())
            ->where('status', '!=', 'done');
    }

    public function scopeDueToday(Builder $query): void
    {
        $query->whereDate('due_date', now()->toDateString());
    }

    public function scopeWithLocation(Builder $query): void
    {
        $query->whereNotNull('latitude')->whereNotNull('longitude');
    }

    public function scopeForOperationalObject(Builder $query, int $operationalObjectId): void
    {
        $query->where('operational_object_id', $operationalObjectId);
    }

    public function scopeSearch(Builder $query, string $search): void
    {
        $query->where(function ($q) use ($search) {
            $q->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhereJsonContains('tags', $search);
        });
    }

    // Accessors
    public function getIsOverdueAttribute(): bool
    {
        return $this->due_date && $this->due_date->isPast() && $this->status !== 'done';
    }

    public function getDaysUntilDueAttribute(): ?int
    {
        if (! $this->due_date) {
            return null;
        }

        $days = now()->diffInDays($this->due_date, false);

        return $days;
    }

    // Methods
    public function addComment(string $content, User $user, $webSocketService = null): TodoComment
    {
        $comment = $this->comments()->create([
            'user_id' => $user->id,
            'content' => $content,
        ]);

        // Parse mentions and create notifications
        $this->createMentionNotifications($content, $user, $comment, $webSocketService);

        return $comment;
    }

    /**
     * Parse mentions from comment content and create notifications
     */
    protected function createMentionNotifications(string $content, User $commenter, TodoComment $comment, $webSocketService = null): void
    {
        // Try to parse structured mentions first: @[Name](ID)
        preg_match_all('/@\[([^\]]+)\]\((\d+)\)/', $content, $structuredMatches);

        // Also try to parse plain mentions: @Name (capture only immediate name tokens)
        // This captures the shortest reasonable name segment after '@' (1-3 tokens)
        preg_match_all('/@([A-Za-z0-9_]+(?:\s+[A-Za-z0-9_]+){0,2})\b/', $content, $plainMatches);

        \Log::info('Mention parsing', [
            'content' => $content,
            'structured_matches' => $structuredMatches,
            'plain_matches' => $plainMatches,
            'company_id' => $this->user->company_id,
        ]);

        // Process structured mentions first
        if (! empty($structuredMatches[2])) {
            foreach ($structuredMatches[2] as $index => $mentionedUserId) {
                $mentionedName = $structuredMatches[1][$index] ?? '';
                $this->createNotificationForUser($mentionedUserId, $mentionedName, $commenter, $comment, $webSocketService);
            }
        }

        // Process plain mentions
        if (! empty($plainMatches[1])) {
            // Get all company users for matching
            $query = User::query();
            if ($this->user->company_id) {
                $query->where('company_id', $this->user->company_id);
            }
            $companyUsers = $query->where('id', '!=', $commenter->id)->get();

            foreach ($plainMatches[1] as $mentionedRaw) {
                $mentionedName = trim($mentionedRaw);
                $cleanMention = strtolower(preg_replace('/\s+/', ' ', $mentionedName));

                // Prefer prefix match (the mention text should start with the user's name)
                $mentionedUser = $companyUsers->first(function ($u) use ($cleanMention) {
                    $userNameClean = strtolower(preg_replace('/\s+/', ' ', $u->name));

                    return str_starts_with($cleanMention, $userNameClean);
                })
                // Fallback to contains if no prefix match found
                ?: $companyUsers->first(function ($u) use ($cleanMention) {
                    $userNameClean = strtolower(preg_replace('/\s+/', ' ', $u->name));

                    return str_contains($cleanMention, $userNameClean);
                });

                if ($mentionedUser) {
                    $this->createNotificationForUser($mentionedUser->id, $mentionedUser->name, $commenter, $comment, $webSocketService);
                } else {
                    \Log::info('User not found for mention', [
                        'mentioned_name' => $mentionedName,
                        'available_users' => $companyUsers->pluck('name')->toArray(),
                    ]);
                }
            }
        }
    }

    /**
     * Create a notification for a mentioned user
     */
    protected function createNotificationForUser($userId, $userName, User $commenter, TodoComment $comment, $webSocketService = null): void
    {
        $mentionedUser = User::find($userId);

        if ($mentionedUser) {
            \Log::info('Creating mention notification', [
                'mentioned_user_id' => $mentionedUser->id,
                'mentioned_user_name' => $mentionedUser->name,
                'comment_id' => $comment->id,
                'todo_id' => $this->id,
            ]);

            $notification = Notification::create([
                'user_id' => $mentionedUser->id, // The mentioned user receives the notification
                'mentioned_user_id' => $mentionedUser->id, // Store who was mentioned
                'type' => 'mention',
                'title' => 'You were mentioned',
                'message' => "{$commenter->name} mentioned you in a comment",
                'data' => [
                    'comment_id' => $comment->id,
                    'todo_id' => $this->id,
                    'todo_title' => $this->title,
                    'commenter_id' => $commenter->id,
                    'commenter_name' => $commenter->name,
                    'mentioned_user_id' => $mentionedUser->id,
                ],
            ]);

            // Send Pusher notification if webSocketService is available
            if ($webSocketService && method_exists($webSocketService, 'mentionAdded')) {
                $webSocketService->mentionAdded($notification, $mentionedUser->id); // Send to mentioned user
            }
        }
    }

    public function addAttachment(string $filePath, string $originalFilename, string $mimeType, int $fileSize, User $user): TodoAttachment
    {
        return $this->attachments()->create([
            'user_id' => $user->id,
            'filename' => basename($filePath),
            'original_filename' => $originalFilename,
            'mime_type' => $mimeType,
            'file_path' => $filePath,
            'file_size' => $fileSize,
        ]);
    }

    /**
     * Check if user can access this todo
     */
    public function canAccess(User $user): bool
    {
        if ((int) $this->user_id === (int) $user->id) {
            return true;
        }

        if (! $user->company_id) {
            return false;
        }

        // Same company via todo.company_id (preferred) or the creator's company.
        if ($this->company_id && (int) $this->company_id === (int) $user->company_id) {
            return true;
        }

        $creatorCompanyId = $this->relationLoaded('user')
            ? $this->user?->company_id
            : $this->user()->value('company_id');

        return $creatorCompanyId !== null
            && (int) $creatorCompanyId === (int) $user->company_id;
    }
}

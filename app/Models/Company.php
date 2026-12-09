<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Company extends Model
{
    protected $table = 'taskit_companies';
    
    protected $fillable = [
        'name',
        'code',
        'industry',
        'about_text',
        'homepage_tagline',
        'homepage_background_url',
        'homepage_background_attribution',
        'homepage_background_industry',
        'homepage_background_mode',
        'homepage_background_unsplash_id',
        'subscription_type',
        'scheduled_subscription_type',
        'stripe_customer_id',
        'stripe_subscription_id',
        'subscription_ends_at',
        'scheduled_change_date',
        'subscription_status',
        'logo_url',
        'prune_completed_tasks',
        'subdomain',
        'subdomain_url',
        'is_public',
    ];

    protected $casts = [
        'subscription_ends_at' => 'datetime',
        'scheduled_change_date' => 'datetime',
        'prune_completed_tasks' => 'boolean',
        'homepage_background_attribution' => 'array',
    ];

    public function getLogoUrlAttribute($value): ?string
    {
        if ($this->id && \App\Http\Controllers\CompanyLogoController::storedKey($this, $value)) {
            return '/media/company-logo/'.$this->id;
        }

        return $value;
    }

    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($company) {
            if (empty($company->code)) {
                $company->code = static::generateUniqueCode();
            }
        });
    }

    public static function generateUniqueCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (static::where('code', $code)->exists());
        
        return $code;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Get todos for this company through users
     */
    public function todos()
    {
        return \App\Models\Todo::whereHas('user', function ($query) {
            $query->where('company_id', $this->id);
        });
    }

    /**
     * Get projects for this company through users
     */
    public function projects()
    {
        return Project::query()->forCompany($this->id);
    }

    /**
     * Get clients for this company
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Client::class);
    }

    public function operationalObjects(): HasMany
    {
        return $this->hasMany(OperationalObject::class);
    }

    public function complianceRequirements(): HasMany
    {
        return $this->hasMany(ComplianceRequirement::class);
    }

    public function workspaces(): HasMany
    {
        return $this->hasMany(Workspace::class);
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(ApiKey::class);
    }

    public function automations(): HasMany
    {
        return $this->hasMany(Automation::class);
    }

    public function platformApplications(): HasMany
    {
        return $this->hasMany(CompanyApplication::class);
    }

    /**
     * Get visible projects based on subscription tier
     */
    public function visibleProjects()
    {
        $query = $this->projects()->orderBy('viewing_order');
        
        // Apply subscription-based limits
        $limit = $this->getProjectLimit();
        if ($limit !== PHP_INT_MAX) {
            $query->limit($limit);
        }
        
        return $query;
    }

    /**
     * Get accessible users based on subscription tier (first N registered)
     */
    public function accessibleUsers()
    {
        $query = $this->users()->orderBy('created_at');
        
        // Apply subscription-based limits
        $limit = $this->getMemberLimit();
        if ($limit !== PHP_INT_MAX) {
            $query->limit($limit);
        }
        
        return $query;
    }

    /**
     * Check if a specific user can access the system based on subscription limits
     */
    public function userCanAccess(User $user): bool
    {
        if ((int) $user->company_id !== (int) $this->id) {
            return false;
        }

        $accessibleUserIds = $this->accessibleUsers()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return in_array((int) $user->id, $accessibleUserIds, true);
    }

    /**
     * Plan code stored on subscription_type.
     * A manual database update is honoured as written. Scheduled downgrades are ignored
     * until they are copied onto subscription_type, so a MAXI value is not hidden by an old FREE schedule.
     */
    private function planKey(): string
    {
        return strtoupper(trim((string) $this->subscription_type));
    }

    /**
     * Get member limit based on subscription type
     */
    public function getMemberLimit(): int
    {
        return match($this->planKey()) {
            'FREE' => 1,
            'MIDI' => 5,
            'MAXI' => 20,
            'BUSINESS' => PHP_INT_MAX, // Unlimited
            'LTD_SOLO' => 1,
            'LTD_TEAM' => 5,
            'LTD_AGENCY' => 20,
            'LTD_BUSINESS' => 50,
            default => 1
        };
    }

    /**
     * Get project limit based on subscription type
     */
    public function getProjectLimit(): int
    {
        return match($this->planKey()) {
            'FREE' => 3,
            'MIDI' => 20,
            'MAXI' => 100,
            'BUSINESS' => PHP_INT_MAX, // Unlimited per company
            'LTD_SOLO' => 10, // 10 projects total for solo plan
            // For LTD TEAM / AGENCY / BUSINESS we enforce per-client limits instead,
            // so we do not cap total projects at the company level.
            'LTD_TEAM',
            'LTD_AGENCY',
            'LTD_BUSINESS' => PHP_INT_MAX,
            default => 3,
        };
    }

    /**
     * Monthly AI / document extraction allowance for Property Compliance (and future verticals).
     * Public SaaS: FREE / MIDI (Starter £29) / MAXI (Growth £79). Agency £199+ = BUSINESS / LTD_BUSINESS.
     */
    public function getDocumentAiAllowance(): int
    {
        return match ($this->planKey()) {
            'FREE' => 10,
            'LTD_SOLO' => 100,
            'MIDI' => 500, // Starter £29
            'MAXI', 'LTD_TEAM' => 1000, // Growth £79
            'LTD_AGENCY' => 1500,
            'BUSINESS', 'LTD_BUSINESS' => 2000, // Agency £199+
            default => 10,
        };
    }

    public function getDocumentAiAllowanceLabel(): string
    {
        $limit = $this->getDocumentAiAllowance();

        return $limit >= PHP_INT_MAX ? 'Unlimited AI document reads' : "{$limit} AI document reads / month";
    }

    public function getDocumentAiUsageThisMonth(): int
    {
        return DocumentAiUsage::query()
            ->where('company_id', $this->id)
            ->where('created_at', '>=', now()->startOfMonth())
            ->count();
    }

    public function getDocumentAiRemainingThisMonth(): int
    {
        $limit = $this->getDocumentAiAllowance();
        if ($limit >= PHP_INT_MAX) {
            return PHP_INT_MAX;
        }

        return max(0, $limit - $this->getDocumentAiUsageThisMonth());
    }

    public function canConsumeDocumentAi(int $count = 1): bool
    {
        if ($count < 1) {
            return true;
        }

        $limit = $this->getDocumentAiAllowance();
        if ($limit >= PHP_INT_MAX) {
            return true;
        }

        return ($this->getDocumentAiUsageThisMonth() + $count) <= $limit;
    }

    /**
     * @return array{
     *   used: int,
     *   limit: int,
     *   remaining: int,
     *   label: string,
     *   percent_used: int,
     *   resets_at: string,
     *   exceeded: bool,
     *   plan: string
     * }
     */
    public function getDocumentAiUsageSummary(): array
    {
        $limit = $this->getDocumentAiAllowance();
        $used = $this->getDocumentAiUsageThisMonth();
        $remaining = $limit >= PHP_INT_MAX ? PHP_INT_MAX : max(0, $limit - $used);
        $percent = $limit >= PHP_INT_MAX || $limit === 0
            ? 0
            : (int) min(100, round(($used / $limit) * 100));

        return [
            'used' => $used,
            'limit' => $limit,
            'remaining' => $remaining === PHP_INT_MAX ? -1 : $remaining,
            'label' => $this->getDocumentAiAllowanceLabel(),
            'percent_used' => $percent,
            'resets_at' => now()->startOfMonth()->addMonth()->toDateString(),
            'exceeded' => $limit < PHP_INT_MAX && $used >= $limit,
            'plan' => $this->subscription_type,
        ];
    }

    /**
     * @throws \App\Exceptions\DocumentAiAllowanceExceededException
     */
    public function consumeDocumentAi(
        string $kind,
        ?int $userId = null,
        ?Model $reference = null,
        array $metadata = [],
    ): DocumentAiUsage {
        if (! $this->canConsumeDocumentAi()) {
            throw new \App\Exceptions\DocumentAiAllowanceExceededException(
                $this,
                $this->getDocumentAiUsageSummary(),
            );
        }

        return DocumentAiUsage::create([
            'company_id' => $this->id,
            'user_id' => $userId,
            'kind' => $kind,
            'reference_type' => $reference ? $reference->getMorphClass() : null,
            'reference_id' => $reference?->getKey(),
            'metadata' => $metadata ?: null,
        ]);
    }

    /**
     * Get todo limit based on subscription type
     */
    public function getTodoLimit(): int
    {
        return match($this->planKey()) {
            'FREE' => 200,
            'MIDI',
            'MAXI',
            'BUSINESS',
            'LTD_SOLO',
            'LTD_TEAM',
            'LTD_AGENCY',
            'LTD_BUSINESS' => PHP_INT_MAX, // Unlimited
            default => 200
        };
    }

    /**
     * Get client limit based on subscription type
     */
    public function getClientLimit(): int
    {
        return match($this->planKey()) {
            'LTD_SOLO',
            'FREE'               => 0,   // FREE plan has no clients
            'MIDI',
            'LTD_TEAM'           => 10,  // Up to 10 clients
            'MAXI',
            'LTD_AGENCY'         => 30,  // Up to 30 clients
            'LTD_BUSINESS'       => 50,  // Up to 50 clients
            // BUSINESS and other plans currently have no explicit client limit
            default              => PHP_INT_MAX,
        };
    }

    /**
     * Get per-client project limit based on subscription type
     */
    public function getProjectLimitPerClient(): int
    {
        return match($this->planKey()) {
            'MIDI',
            'LTD_TEAM'     => 20,   // Up to 20 projects for each client
            'MAXI',
            'LTD_AGENCY'   => 40,   // Up to 40 projects for each client
            'LTD_BUSINESS' => 100,  // Up to 100 projects for each client
            default => PHP_INT_MAX,
        };
    }

    /**
     * Check if company can accept new members
     */
    public function canAcceptNewMembers(): bool
    {
        $currentMemberCount = $this->users()->count();
        return $currentMemberCount < $this->getMemberLimit();
    }

    /**
     * Check if company can create new projects
     */
    public function canCreateNewProjects(): bool
    {
        $currentProjectCount = $this->projects()->count();
        return $currentProjectCount < $this->getProjectLimit();
    }

    /**
     * Check if company can create new todos
     */
    public function canCreateNewTodos(): bool
    {
        $currentTodoCount = \App\Models\Todo::whereHas('project', function ($query) {
            $query->where('company_id', $this->id);
        })->count();
        return $currentTodoCount < $this->getTodoLimit();
    }

    /**
     * Get current member count
     */
    public function getCurrentMemberCount(): int
    {
        return $this->users()->count();
    }

    /**
     * Get current project count
     */
    public function getCurrentProjectCount(): int
    {
        return $this->projects()->count();
    }

    /**
     * Get current client count
     */
    public function getCurrentClientCount(): int
    {
        return $this->clients()->where('is_active', true)->count();
    }

    /**
     * Get current todo count
     */
    public function getCurrentTodoCount(): int
    {
        return \App\Models\Todo::whereHas('project', function ($query) {
            $query->where('company_id', $this->id);
        })->count();
    }

    /**
     * Subscription plans that can access Sites & Assets.
     *
     * @return list<string>
     */
    public static function sitesAccessPlans(): array
    {
        return ['MAXI', 'LTD_AGENCY', 'LTD_BUSINESS'];
    }

    public function canAccessSites(): bool
    {
        return in_array($this->planKey(), self::sitesAccessPlans(), true);
    }

    public function hasPlatformApplication(string $slug): bool
    {
        return $this->platformApplications()
            ->where('enabled', true)
            ->whereHas('application', fn ($q) => $q->where('slug', $slug))
            ->exists();
    }

    public function enablePlatformApplication(string $slug): CompanyApplication
    {
        $application = PlatformApplication::query()->where('slug', $slug)->firstOrFail();

        return CompanyApplication::query()->updateOrCreate(
            [
                'company_id' => $this->id,
                'application_id' => $application->id,
            ],
            ['enabled' => true]
        );
    }

    /**
     * Check if company is near member limit (at warning threshold)
     */
    public function isNearMemberLimit(): bool
    {
        $current = $this->getCurrentMemberCount();
        $limit = $this->getMemberLimit();
        
        // Show warning at limit - 1 (4 for FREE, 9 for MIDI)
        return $current >= ($limit - 1);
    }

    /**
     * Check if company is near project limit (at warning threshold)
     */
    public function isNearProjectLimit(): bool
    {
        $current = $this->getCurrentProjectCount();
        $limit = $this->getProjectLimit();
        
        // Show warning at 80% of limit
        return $current >= ($limit * 0.8);
    }

    /**
     * Get the effective subscription type (current until scheduled change takes effect)
     */
    public function getEffectiveSubscriptionType(): string
    {
        // If there's a scheduled change and it hasn't taken effect yet, use current subscription
        if ($this->scheduled_subscription_type && 
            $this->scheduled_change_date && 
            $this->scheduled_change_date->isFuture()) {
            return $this->subscription_type;
        }
        
        // If scheduled change date has passed, the scheduled type should have become active
        if ($this->scheduled_subscription_type && 
            $this->scheduled_change_date && 
            $this->scheduled_change_date->isPast()) {
            return $this->scheduled_subscription_type;
        }
        
        return $this->subscription_type;
    }

    /**
     * Check if there's a pending subscription change
     */
    public function hasPendingSubscriptionChange(): bool
    {
        return $this->scheduled_subscription_type && 
               $this->scheduled_change_date && 
               $this->scheduled_change_date->isFuture();
    }

    /**
     * Get pending subscription change info
     */
    public function getPendingSubscriptionChange(): ?array
    {
        if (!$this->hasPendingSubscriptionChange()) {
            return null;
        }
        
        return [
            'current_plan' => $this->subscription_type,
            'scheduled_plan' => $this->scheduled_subscription_type,
            'change_date' => $this->scheduled_change_date,
            'is_downgrade' => $this->isDowngrade($this->subscription_type, $this->scheduled_subscription_type),
        ];
    }

    /**
     * Check if plan change is a downgrade
     */
    protected function isDowngrade(string $currentPlan, string $newPlan): bool
    {
        $planHierarchy = ['FREE' => 0, 'MIDI' => 1, 'MAXI' => 2];
        return ($planHierarchy[$newPlan] ?? 0) < ($planHierarchy[$currentPlan] ?? 0);
    }

    /**
     * Schedule a subscription change
     */
    public function scheduleSubscriptionChange(string $newPlan, \Carbon\Carbon $changeDate): void
    {
        $this->update([
            'scheduled_subscription_type' => $newPlan,
            'scheduled_change_date' => $changeDate,
        ]);
    }

    /**
     * Apply scheduled subscription change (called by webhook or scheduled job)
     */
    public function applyScheduledChange(): bool
    {
        if (!$this->scheduled_subscription_type || !$this->scheduled_change_date) {
            return false;
        }

        // Only apply if the scheduled date has passed
        if ($this->scheduled_change_date->isFuture()) {
            return false;
        }

        $this->update([
            'subscription_type' => $this->scheduled_subscription_type,
            'scheduled_subscription_type' => null,
            'scheduled_change_date' => null,
        ]);

        return true;
    }
}

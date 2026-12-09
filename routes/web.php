<?php

use App\Http\Controllers\CompetitorLandingController;
use App\Http\Controllers\ComplianceController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\OperationalObjectController;
use App\Http\Controllers\IndustryLandingController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SubdomainController;
use App\Http\Middleware\SubdomainMiddleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Models\Todo;

Route::middleware(['auth', 'subscription.access', 'throttle:60,1'])->group(function () {
    Route::post('/media/task-images', [\App\Http\Controllers\TaskInlineImageController::class, 'store']);
    Route::get('/media/task-images/{path}', [\App\Http\Controllers\TaskInlineImageController::class, 'show'])->where('path', '.*');
});

Route::get('/media/company-logo/{company}', [\App\Http\Controllers\CompanyLogoController::class, 'show'])->middleware('throttle:60,1');

Route::get('/', function () {
    return Inertia::render('Welcome');
})->name('home');

Route::get('/demo', function () {
    return Inertia::render('Demo');
})->name('demo');

// Google Ads display path limit is 15 characters; keep a redirect for the old slug.
Route::redirect('/property-compliance', '/prop-compliance', 301);

Route::get('/prop-compliance', function () {
    return Inertia::render('PropertyCompliance');
})->name('property-compliance');

Route::get('/privacy', function () {
    return Inertia::render('Privacy');
})->name('privacy');

Route::get('/cookies', function () {
    return Inertia::render('Cookies');
})->name('cookies');

Route::get('/terms', function () {
    return Inertia::render('Terms');
})->name('terms');

// Marketing pages
Route::get('/competitors', function () {
    return Inertia::render('Competitors');
})->name('competitors');

Route::get('/alternative-to', function () {
    return Inertia::render('AlternativeTo');
})->name('alternative-to');

foreach (config('competitor_landing.comparisons', []) as $competitorSlug) {
    Route::get("/vs/{$competitorSlug}", [CompetitorLandingController::class, 'comparison'])
        ->name("competitors.{$competitorSlug}");
}

foreach (config('competitor_landing.alternatives', []) as $alternativeSlug) {
    Route::get("/alternative-to/{$alternativeSlug}", [CompetitorLandingController::class, 'alternative'])
        ->name("alternative-to.{$alternativeSlug}");
}

Route::get('/for-estate-agents', function () {
    return redirect('/estate-agents', 301);
})->name('for-estate-agents');

foreach (config('industry_landing.slugs', []) as $industrySlug) {
    Route::get("/{$industrySlug}", IndustryLandingController::class)
        ->name("industry.{$industrySlug}");
}

Route::get('/case-studies', function () {
    return Inertia::render('CaseStudies');
})->name('case-studies');

Route::get('/industries', function () {
    return Inertia::render('Industries');
})->name('industries');

Route::get('/contact', [ContactController::class, 'show'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->name('contact.store');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

// LTD redemption temporarily disabled — send users to MIDI/MAXI subscription instead
Route::middleware(['auth'])->group(function () {
    Route::get('/ltd/redeem', function () {
        return redirect()
            ->route('subscription.index')
            ->with('info', 'Lifetime deal redemption is not available right now. Please choose MIDI or MAXI.');
    })->name('ltd.redeem.show');

    Route::post('/ltd/redeem', function () {
        return redirect()
            ->route('subscription.index')
            ->with('info', 'Lifetime deal redemption is not available right now. Please choose MIDI or MAXI.');
    })->name('ltd.redeem');
});

Route::get('dashboard', function () {
    $user = Auth::user();
    $company = $user->company;
    
    return Inertia::render('Dashboard', [
        'user' => $user,
        'company' => $company ? [
            'id' => $company->id,
            'name' => $company->name,
            'code' => $company->code,
            'subscription_type' => $company->subscription_type,
            'current_member_count' => $company->getCurrentMemberCount(),
            'member_limit' => $company->getMemberLimit(),
            'current_project_count' => $company->getCurrentProjectCount(),
            'project_limit' => $company->getProjectLimit(),
        ] : null,
    ]);
})->middleware(['auth', 'verified', 'subscription.access'])->name('dashboard');

// Client and Company management routes
Route::middleware(['auth', 'verified', 'subscription.access'])->group(function () {
    Route::resource('clients', ClientController::class);
    Route::get('companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
    Route::get('companies/{company}/edit', [CompanyController::class, 'edit'])->name('companies.edit');
    Route::put('companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
});

Route::middleware(['auth', 'verified', 'subscription.access', 'sites.access'])->group(function () {
    Route::get('compliance', [ComplianceController::class, 'index'])->name('compliance.index');
    Route::resource('sites', OperationalObjectController::class);
    Route::post('sites/{site}/compliance-template', [OperationalObjectController::class, 'applyComplianceTemplate'])->name('sites.compliance-template');
    Route::patch('sites/{site}/compliance/{requirement}', [OperationalObjectController::class, 'updateComplianceRequirement'])->name('sites.compliance.update');
    Route::delete('sites/{site}/compliance/{requirement}', [OperationalObjectController::class, 'destroyComplianceRequirement'])->name('sites.compliance.destroy');
    Route::post('sites/{site}/compliance/{requirement}/complete', [OperationalObjectController::class, 'completeComplianceRequirement'])->name('sites.compliance.complete');
    Route::delete('sites/{site}/documents/{document}', [OperationalObjectController::class, 'destroyDocument'])->name('sites.documents.destroy');
    Route::get('sites/{site}/documents/{document}/download', [OperationalObjectController::class, 'downloadDocument'])->name('sites.documents.download');
    Route::post('sites/{site}/photos', [OperationalObjectController::class, 'storePhotos'])->name('sites.photos.store');
    Route::get('sites/{site}/photos/{photo}', [OperationalObjectController::class, 'showPhoto'])->name('sites.photos.show');
    Route::patch('sites/{site}/photos/{photo}', [OperationalObjectController::class, 'updatePhoto'])->name('sites.photos.update');
    Route::delete('sites/{site}/photos/{photo}', [OperationalObjectController::class, 'destroyPhoto'])->name('sites.photos.destroy');
    Route::get('sites/{site}/inspections/create', [InspectionController::class, 'create'])->name('sites.inspections.create');
    Route::get('inspections/{inspection}', [InspectionController::class, 'show'])->name('inspections.show');
    Route::delete('inspections/{inspection}', [InspectionController::class, 'destroy'])->name('inspections.destroy');
    Route::get('inspections/{inspection}/pdf', [InspectionController::class, 'downloadPdf'])->name('inspections.pdf');
    Route::get('inspections/{inspection}/photos/{photo}', [InspectionController::class, 'showPhoto'])->name('inspections.photos.show');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
require __DIR__.'/subscription.php';

// Subdomain routes are handled in routes/subdomain.php
// and loaded conditionally by SubdomainMiddleware

// Debug route to test subdomain detection
Route::get('/debug-subdomain', function (Request $request) {
    return response()->json([
        'host' => $request->getHost(),
        'is_subdomain' => $request->attributes->get('isSubdomain', false),
        'company' => $request->attributes->get('company'),
    ]);
});

// Debug route to test www redirect
Route::get('/debug-www', function (Request $request) {
    return response()->json([
        'host' => $request->getHost(),
        'url' => $request->url(),
        'full_url' => $request->fullUrl(),
        'secure' => $request->secure(),
        'headers' => $request->headers->all(),
    ]);
});

// Debug route to test subdomain and public route
Route::get('/debug-public', function (Request $request) {
    $company = \App\Models\Company::where('subdomain', 'moe')->first();
    return response()->json([
        'host' => $request->getHost(),
        'path' => $request->path(),
        'is_subdomain' => $request->attributes->get('isSubdomain', false),
        'company' => $company ? [
            'id' => $company->id,
            'name' => $company->name,
            'subdomain' => $company->subdomain,
            'is_public' => $company->is_public
        ] : null,
        'middleware_processed' => $request->attributes->has('company')
    ]);
});

// Debug route to check environment variables

// Todo detail route (apex domain): redirect to the company's subdomain URL for the todo
Route::get('/todos/{todo}', function (Request $request, Todo $todo) {
    $highlight = $request->query('highlight');

    $user = $todo->user; // author/owner of the todo
    $company = $user?->company;

    // If company has a subdomain, redirect to it to ensure correct SPA routing/auth cookie
    if ($company && $company->subdomain) {
        $host = $request->getHost();
        // Build subdomain host (handles www/apex)
        $baseHost = preg_replace('/^(www\.)?/i', '', $host);
        $targetHost = $company->subdomain . '.' . $baseHost;
        $scheme = $request->isSecure() ? 'https' : 'http';
        $path = "/todos/{$todo->id}" . ($highlight ? "?highlight=" . urlencode($highlight) : '');
        return redirect()->away("{$scheme}://{$targetHost}{$path}");
    }

    // Fallback: render SPA page on apex (requires user to be logged in on apex)
    return Inertia::render('Todos/Show', [
        'todoId' => (int) $todo->id,
        'highlight' => $highlight ? (int) $highlight : null,
    ]);
})->name('todos.show.web');
Route::get('/debug-env', function () {
    return response()->json([
        'heroku_app_name' => env('HEROKU_APP_NAME'),
        'heroku_app_name_config' => config('services.heroku.app_name'),
        'heroku_api_length' => strlen(env('HEROKU_API')),
        'cloudflare_zone_id' => env('CLOUDFLARE_ZONE_ID'),
        'cloudflare_api_length' => strlen(env('CLOUDFLARE_API'))
    ]);
});

Route::get('/.well-known/oauth-protected-resource/api/v1/mcp', [\App\Http\Controllers\Api\V1\McpOAuthController::class, 'resourceMetadata']);
Route::get('/.well-known/oauth-authorization-server', [\App\Http\Controllers\Api\V1\McpOAuthController::class, 'serverMetadata']);

Route::prefix('oauth')->name('passport.')->group(function () {
    Route::post('token', [\App\Http\Controllers\Api\V1\McpOAuthController::class, 'token'])
        ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
        ->middleware('throttle:60,1')
        ->name('token');

    Route::middleware(['auth', 'subscription.access', 'throttle:30,1'])->group(function () {
        Route::get('authorize', [\App\Http\Controllers\Api\V1\McpOAuthController::class, 'authorize'])
            ->name('authorizations.authorize');
        Route::post('authorize', [\App\Http\Controllers\Api\V1\McpOAuthController::class, 'approve'])
            ->name('authorizations.approve');
        Route::delete('authorize', [\Laravel\Passport\Http\Controllers\DenyAuthorizationController::class, 'deny'])
            ->name('authorizations.deny');
    });
});

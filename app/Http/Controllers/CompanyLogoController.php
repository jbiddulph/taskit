<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\TaskInlineImageStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CompanyLogoController extends Controller
{
    public static function storedKey(Company $company, ?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        if (preg_match('~^supabase-logo:('.(int) $company->id.'/branding/[a-zA-Z0-9-]+\.(?:jpg|png|webp))$~D', $value, $match)) {
            return $match[1];
        }
        $prefix = TaskInlineImageStorage::legacyPrefix().'logos/';
        if (config('services.supabase_storage.url') && str_starts_with($value, $prefix)) {
            $file = substr($value, strlen($prefix));
            if (preg_match('~^[a-zA-Z0-9_.-]+\.(?:jpg|jpeg|png|webp|gif)$~iD', $file) && ! str_contains($file, '..')) {
                return 'logos/'.$file;
            }
        }

        return null;
    }

    public function upload(Request $request)
    {
        $user = $request->user();
        $company = $user->company;
        abort_unless($company?->userCanAccess($user) && in_array($company->subscription_type, ['MIDI', 'MAXI'], true), 403);
        $request->validate(['logo' => 'required|image|mimes:png,jpg,jpeg,webp|max:2048']);
        $file = $request->file('logo');
        $extension = match ($file->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => abort(422),
        };
        $key = $company->id.'/branding/'.Str::uuid().'.'.$extension;
        try {
            if (! Storage::disk('task_attachments')->put($key, $file->getContent(), ['ContentType' => $file->getMimeType()])) {
                throw new \RuntimeException('Logo upload failed.');
            }
            $company->update(['logo_url' => 'supabase-logo:'.$key]);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['logo' => 'Failed to upload logo. Please try again.']);
        }

        return back()->with('success', 'Company logo uploaded successfully!');
    }

    public function updateUrl(Request $request)
    {
        // Retired direct client upload endpoint: never trust arbitrary storage URLs.
        abort(410, 'Please upload the logo through ZapTask.');
    }

    public function remove(Request $request)
    {
        $user = $request->user();
        $company = $user->company;
        abort_unless($company?->userCanAccess($user) && in_array($company->subscription_type, ['MIDI', 'MAXI'], true), 403);
        $company->update(['logo_url' => null]);

        return back()->with('success', 'Company logo removed successfully!');
    }

    public function show(Request $request, Company $company)
    {
        $user = $request->user();
        // Public branding only on that company's own recognised subdomain.
        $portal = $request->attributes->get('company');
        abort_unless(($user && $company->userCanAccess($user)) || ($portal instanceof Company && (int) $portal->id === (int) $company->id), 404);
        $key = self::storedKey($company, $company->getRawOriginal('logo_url'));
        abort_unless($key, 404);
        $disk = Storage::disk('task_attachments');
        abort_unless($disk->exists($key), 404);
        $bytes = $disk->get($key);
        $mime = @getimagesizefromstring($bytes)['mime'] ?? '';
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true), 404);

        return response($bytes, 200, ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}

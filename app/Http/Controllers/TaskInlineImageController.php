<?php

namespace App\Http\Controllers;

use App\Services\TaskInlineImageStorage;
use Illuminate\Http\Request;

class TaskInlineImageController extends Controller
{
    public function store(Request $request, TaskInlineImageStorage $storage)
    {
        $user = $request->user();
        abort_unless($user->company?->userCanAccess($user), 403);
        $request->validate(['image' => 'required|image|mimes:jpeg,jpg,png,webp,gif|max:5120']);

        return response()->json(['url' => $storage->upload($user, $request->file('image'))], 201);
    }

    public function show(Request $request, TaskInlineImageStorage $storage, string $path)
    {
        abort_unless($storage->canRead($request->user(), $path), 404);

        return $storage->response($path);
    }
}

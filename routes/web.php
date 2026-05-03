<?php

use Illuminate\Support\Facades\Route;

// Root + /login: redirect ke panel sesuai role, atau ke admin/login sebagai default
Route::get('/', function () {
    if (auth()->check()) {
        $user = auth()->user();
        if ($user->hasAnyRole(['unit_operator', 'unit_manager'])) {
            return redirect('/unit');
        }
        return redirect('/admin');
    }
    return redirect('/admin/login');
});

Route::get('/login', function () {
    if (auth()->check()) {
        $user = auth()->user();
        if ($user->hasAnyRole(['unit_operator', 'unit_manager'])) {
            return redirect('/unit');
        }
        return redirect('/admin');
    }
    return redirect('/admin/login');
});

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/exports/{export}/download', function (\App\Models\Export $export) {
        if (! $export->isOwnedBy(auth()->user())) {
            abort(403);
        }

        $path = $export->getDownloadPath();
        if (! $path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return \Illuminate\Support\Facades\Storage::disk('local')->download($path, basename($path));
    })->name('exports.download');

    Route::get('/exports/{export}/preview', function (\App\Models\Export $export) {
        if (! $export->isOwnedBy(auth()->user())) {
            abort(403);
        }

        $path = $export->getDownloadPath();
        if (! $path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return \Illuminate\Support\Facades\Storage::disk('local')->response($path);
    })->name('exports.preview');
});

Route::get('/private/signatures/{filename}', function ($filename) {
    if (!auth()->check()) {
        abort(403);
    }
    $path = 'signatures/' . $filename;
    if (!\Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
        abort(404);
    }
    return \Illuminate\Support\Facades\Storage::disk('local')->response($path);
})->name('private.signature')->middleware('web');

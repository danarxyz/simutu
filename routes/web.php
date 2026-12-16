<?php

use App\Enums\SettingKey;
use App\Filament\Admin\Pages\FiguraMutu as FiguraMutuPage;
use App\Filament\Pages\Auth\Login;
use App\Http\Controllers\Admin\KamusDocumentController;
use App\Http\Controllers\Auth\SdmLoginController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\WaWebhookController;
use App\Livewire\ExportPreview;
use App\Models\BookIndicator;
use App\Models\Export;
use App\Models\IndicatorUnitMapping;
use App\Models\Scopes\UnitScope;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\LaravelPdf\Facades\Pdf;

// Health check — unauthenticated, untuk external uptime monitor (Uptime Robot, dll)
Route::get('/health', function () {
    $status = ['redis' => 'ok', 'db' => 'ok'];
    $code = 200;

    try {
        Redis::ping();
    } catch (Throwable) {
        $status['redis'] = 'fail';
        $code = 503;
    }

    try {
        DB::select('SELECT 1');
    } catch (Throwable) {
        $status['db'] = 'fail';
        $code = 503;
    }

    return response()->json($status, $code);
})->name('health');

// Login tunggal untuk semua role. Panel tujuan ditentukan LoginResponse.
Route::get('/login', Login::class)
    ->middleware(['panel:admin', DispatchServingFilamentEvent::class])
    ->name('login');

// Login lewat SSO karyawan (Sistem SDM). Password diketik di SDM, bukan di sini.
// Throttle: alur ini memanggil SDM tiap kali, jadi tidak boleh dipakai
// membanjiri portal dari satu IP.
Route::middleware('guest')->group(function () {
    Route::get('auth/sdm/redirect', [SdmLoginController::class, 'redirect'])
        ->middleware('throttle:10,1')
        ->name('sdm.redirect');

    // Pegawai SDM yang belum punya akun SIMUTU mendarat di sini.
    Route::get('auth/sdm/tanpa-akses', [SdmLoginController::class, 'noAccess'])
        ->name('sdm.no-access');
});

Route::get('/', function () {
    if (! Auth::check()) {
        return redirect('/login');
    }

    $panelPath = Auth::user()->homePanelPath();

    if ($panelPath === null) {
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();

        return redirect('/login');
    }

    return redirect($panelPath);
});

// Normal SSO callbacks remain guest-only in practice. An authenticated session
// is admitted solely when it owns the pending signature reauthentication state.
Route::get('auth/sdm/callback', [SdmLoginController::class, 'callback'])
    ->middleware(['sdm.callback.access', 'throttle:10,1'])
    ->name('sdm.callback');

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('auth/sdm/signature/callback', [SdmLoginController::class, 'signatureCallback'])
        ->middleware('throttle:10,1')
        ->name('sdm.signature.callback');
    Route::get('/ping-session', fn () => response()->json(['ok' => true]));

    Route::post('/push/subscribe', [PushSubscriptionController::class, 'store'])->middleware('throttle:20,1')->name('push.subscribe');
    Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:20,1')->name('push.unsubscribe');
    Route::post('/push/test', [PushSubscriptionController::class, 'test'])->middleware('throttle:6,1')->name('push.test');

    Route::get('/exports/{export}/download', function (Export $export) {
        if (! $export->canBeAccessedBy(Auth::user())) {
            abort(403);
        }

        $path = $export->getDownloadPath();
        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        activity('export')
            ->causedBy(Auth::user())
            ->performedOn($export)
            ->withProperties([
                'export_type' => $export->type,
                'file' => basename($path),
            ])
            ->log('downloaded');

        return Storage::disk('local')->download($path, basename($path));
    })->name('exports.download');

    Route::get('/exports/{export}/preview', function (Export $export) {
        if (! $export->canBeAccessedBy(Auth::user())) {
            abort(403);
        }

        $path = $export->getDownloadPath();
        $disk = Storage::disk('local');

        if (! $path || ! $disk->exists($path)) {
            abort(404);
        }

        $lastModified = $disk->lastModified($path);
        $etag = md5($path.$lastModified);

        if (request()->header('If-None-Match') === $etag) {
            return response('', 304);
        }

        $response = $disk->response($path);
        $response->headers->set('Cache-Control', 'private, no-cache');
        $response->headers->set('ETag', $etag);
        $response->headers->set('Last-Modified', gmdate('D, d M Y H:i:s', $lastModified).' GMT');

        return $response;
    })->name('exports.preview');

    Route::get('/exports/{export}/view', ExportPreview::class)->name('exports.view');
});

Route::get('/figura-mutu/{unit}/pdf', function (Unit $unit, Request $request) {
    $user = Auth::user();

    $hasAccess = $user->hasAnyRole(['admin', 'manajemen'])
        || $user->units->contains($unit->id);

    if (! $hasAccess) {
        abort(403);
    }

    $year = (int) ($request->query('year') ?: now()->year);

    $mappings = IndicatorUnitMapping::withoutGlobalScope(UnitScope::class)
        ->where('unit_id', $unit->id)
        ->whereHas('bookIndicator.book', fn ($q) => $q->where('year', $year))
        ->with(['bookIndicator.indicator'])
        ->get();

    $layerMap = [
        'nasional' => ['label' => 'INM',      'slug' => 'nasional'],
        'prioritas_rs' => ['label' => 'IMP-RS',   'slug' => 'prioritas-rs'],
        'prioritas_unit' => ['label' => 'IMP-Unit', 'slug' => 'prioritas-unit'],
        'unit' => ['label' => 'IM-Unit',  'slug' => 'unit'],
    ];

    $rows = $mappings->map(function ($mapping) use ($layerMap) {
        $indicator = $mapping->bookIndicator->indicator;
        // Lewat resolveTarget supaya target buku lama yang sengaja kosong tidak
        // terisi target kamus tahun berjalan.
        ['target' => $target, 'target_type' => $targetType] = BookIndicator::resolveTarget(
            $mapping->bookIndicator->snapshot_data,
            $indicator,
        );
        $layer = $indicator->layer ?? 'unit';
        $layerInfo = $layerMap[$layer] ?? ['label' => $layer, 'slug' => 'unit'];

        return [
            'judul' => $indicator->judul_indikator,
            'kategori' => $layerInfo['label'],
            'layer_slug' => $layerInfo['slug'],
            'target' => $target,
            'target_type' => $targetType,
            'target_label' => $mapping->bookIndicator->targetLabel() ?? '-',
        ];
    })->sortBy(fn ($r) => array_search($r['layer_slug'], ['nasional', 'prioritas-rs', 'prioritas-unit', 'unit']))->values()->all();

    $tmpPath = storage_path('app/private/tmp_figura_'.uniqid().'.pdf');
    @mkdir(dirname($tmpPath), 0755, true);

    $bgDataUri = FiguraMutuPage::backgroundDataUri();

    $contentLayout = [
        'x' => Setting::get(SettingKey::FiguraMutuContentX),
        'y' => Setting::get(SettingKey::FiguraMutuContentY),
        'width' => Setting::get(SettingKey::FiguraMutuContentWidth),
        'height' => Setting::get(SettingKey::FiguraMutuContentHeight),
        'scale' => Setting::get(SettingKey::FiguraMutuContentScale),
    ];

    Pdf::view('exports.figura-mutu-pdf', [
        'unitName' => $unit->name,
        'tahun' => $year,
        'rows' => $rows,
        'generatedAt' => now()->format('d/m/Y H:i'),
        'bgDataUri' => $bgDataUri,
        'contentLayout' => $contentLayout,
    ])
        ->format('a4')
        ->margins(0, 0, 0, 0)
        ->save($tmpPath);

    $filename = 'figura-mutu-'.Str::slug($unit->name).'-'.$year.'.pdf';
    $pdf = file_get_contents($tmpPath);
    @unlink($tmpPath);

    $disposition = $request->boolean('download') ? 'attachment' : 'inline';

    return response($pdf, 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
    ]);
})->name('figura-mutu.pdf')->middleware(['web', 'auth']);

// WhatsApp provider webhooks — no CSRF, no auth, but rate-limited to prevent flood
Route::withoutMiddleware(PreventRequestForgery::class)
    ->middleware(['throttle:wa-webhook'])
    ->prefix('webhook/wa/{secret}')
    ->controller(WaWebhookController::class)
    ->group(function () {
        // Alamat utama: dashboard KaiwaAI hanya punya satu Webhook URL per
        // perangkat, jadi semua event masuk ke sini dan dipilah dari field `event`.
        Route::post('/', 'handle')->name('webhook.wa.handle');

        // Dipertahankan untuk registrasi lama yang memisahkan kedua jenis event.
        Route::post('status', 'status')->name('webhook.wa.status');
        Route::post('device', 'device')->name('webhook.wa.device');
    });

Route::get('/private/signatures/{user}', function (User $user) {
    $authUser = Auth::user();
    if (! $authUser) {
        abort(403);
    }
    if ($authUser->id !== $user->id && ! $authUser->hasRole('admin')) {
        abort(403);
    }
    $disk = Storage::disk('local');
    $sigPath = $user->signature_path;

    if (! $sigPath || ! $disk->exists($sigPath)) {
        abort(404);
    }

    $fullPath = $disk->path($sigPath);
    $mime = str_ends_with($sigPath, '.png') ? 'image/png' : 'image/jpeg';

    $response = response()->file($fullPath, [
        'Content-Type' => $mime,
        // Unit workstations are shared. Never let a browser reuse a previous
        // user's signature image after logout.
        'Cache-Control' => 'private, no-store, max-age=0',
        'Pragma' => 'no-cache',
    ]);

    // BinaryFileResponse defaults to a public response while preparing the
    // file. Explicitly override that default for this user-specific asset.
    $response->setPrivate();

    return $response;
})->name('private.signature')->middleware(['web', 'auth']);

Route::middleware(['web', 'auth'])->prefix('admin')->group(function () {
    // preview-temp HARUS sebelum {document} agar tidak ditangkap model binding
    Route::get('kamus-documents/preview-temp', [KamusDocumentController::class, 'previewTemp'])
        ->name('admin.kamus-documents.preview-temp');
    Route::get('kamus-documents/{document}/preview', [KamusDocumentController::class, 'preview'])
        ->name('admin.kamus-documents.preview');
});

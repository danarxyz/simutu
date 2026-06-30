<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BookKamusDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class KamusDocumentController extends Controller
{
    public function preview(Request $request, BookKamusDocument $document): Response
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'manajemen']), 403);
        abort_unless(Storage::disk('local')->exists($document->file_path), 404);

        return Storage::disk('local')->response($document->file_path, $document->original_name, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.rawurlencode($document->original_name).'"',
        ]);
    }

    public function previewTemp(Request $request): Response
    {
        abort_unless($request->hasValidSignature(), 403);

        $path = $request->query('path', '');
        abort_unless(str_starts_with($path, 'kamus/preview/'), 403);

        $absPath = Storage::disk('local')->path($path);
        abort_unless(file_exists($absPath), 404);

        return response()->file($absPath, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline']);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\RequestFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RequestFileController extends Controller
{
    /**
     * Only these types are ever rendered inline; anything else is offered
     * as a download so the browser never executes uploaded content.
     */
    private const INLINE_MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    public function __invoke(string $id, RequestFile $file): StreamedResponse
    {
        $this->authorizeFile($id, $file);

        return Storage::disk('local')->download($file->storage_path, $file->original_name);
    }

    public function show(string $id, RequestFile $file): StreamedResponse
    {
        $this->authorizeFile($id, $file);

        $mime = Storage::disk('local')->mimeType($file->storage_path);

        abort_unless(in_array($mime, self::INLINE_MIME_TYPES, true), 415);

        return Storage::disk('local')->response($file->storage_path, $file->original_name, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }

    private function authorizeFile(string $id, RequestFile $file): void
    {
        abort_unless(auth()->user()->can('download-request-file', $file), 403);

        abort_unless((int) $id === (int) $file->request_id, 404);

        abort_if($file->request === null || $file->storage_path === null, 404);

        abort_unless(Storage::disk('local')->exists($file->storage_path), 404);
    }
}

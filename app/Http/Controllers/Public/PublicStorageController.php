<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\PathTraversalDetected;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves uploaded public images (slides, logo, favicon) when the public/storage
 * link is missing, e.g. on shared hosting without shell access. With the link in
 * place the web server answers these URLs itself and this never runs.
 *
 * Only the "public" disk is reachable; applicant documents live on "local".
 */
class PublicStorageController extends Controller
{
    public function __invoke(string $path): Response
    {
        $disk = Storage::disk('public');

        try {
            abort_unless($disk->exists($path), 404);
        } catch (PathTraversalDetected) {
            abort(404);
        }

        return $disk->response($path, headers: ['Cache-Control' => 'public, max-age=2592000']);
    }
}

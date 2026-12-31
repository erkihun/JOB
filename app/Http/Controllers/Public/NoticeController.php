<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\PublicNotice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NoticeController extends Controller
{
    public function show(Request $request, PublicNotice $notice): View
    {
        $this->abortUnlessReadable($request, $notice);

        return view('public.notices.show', compact('notice'));
    }

    public function file(Request $request, PublicNotice $notice): StreamedResponse
    {
        $this->abortUnlessReadable($request, $notice);
        $disk = Storage::disk('local');
        abort_unless($notice->attachment_path !== null && $disk->exists($notice->attachment_path), 404);

        return $disk->response($notice->attachment_path, $notice->attachment_name, [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Staff who may publish notices can look at one before the public can. */
    private function abortUnlessReadable(Request $request, PublicNotice $notice): void
    {
        abort_unless($notice->isVisible() || $request->user()?->can(PublicNotice::PERMISSION), 404);
    }
}

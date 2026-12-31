<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Audit\LogAuditAction;
use App\Actions\Notices\SavePublicNoticeAction;
use App\Enums\PublicNoticeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SavePublicNoticeRequest;
use App\Models\PublicNotice;
use App\Services\Notices\NoticeBoard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicNoticeController extends Controller
{
    public function __construct(private readonly NoticeBoard $board) {}

    public function index(Request $request): View
    {
        if (! $this->board->ready()) {
            return view('admin.notices.index', ['notices' => null]);
        }

        $type = PublicNoticeType::tryFrom((string) $request->query('type'));
        $search = trim((string) $request->query('search'));

        // Without the text: it can hold a big table, which MySQL may not be able to sort.
        $notices = PublicNotice::query()->with('author')
            ->select(['id', 'type', 'title', 'is_urgent', 'is_published', 'published_at', 'visible_until', 'created_by', 'created_at'])
            ->when($type, fn ($q) => $q->where('type', $type->value))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('title->am', 'like', "%{$search}%")->orWhere('title->en', 'like', "%{$search}%")))
            ->latest()->paginate(20)->withQueryString();

        return view('admin.notices.index', compact('notices'));
    }

    public function create(): View|RedirectResponse
    {
        return $this->board->ready()
            ? view('admin.notices.create', ['notice' => new PublicNotice(['type' => PublicNoticeType::General])])
            : redirect()->route('admin.notices.index');
    }

    public function store(SavePublicNoticeRequest $request, SavePublicNoticeAction $save): RedirectResponse
    {
        if (! $this->board->ready()) {
            return redirect()->route('admin.notices.index');
        }

        $notice = $save->handle(new PublicNotice, $request->validated(), $request->file('attachment'), $request->publishAt(), $request->user()->id);

        return redirect()->route('admin.notices.index')->with('success', __('notices.saved.'.$notice->state()));
    }

    public function edit(PublicNotice $notice): View
    {
        return view('admin.notices.edit', compact('notice'));
    }

    public function update(SavePublicNoticeRequest $request, PublicNotice $notice, SavePublicNoticeAction $save): RedirectResponse
    {
        $save->handle($notice, $request->validated(), $request->file('attachment'), $request->publishAt(), $request->user()->id);

        return redirect()->route('admin.notices.index')->with('success', __('notices.saved.'.$notice->state()));
    }

    public function destroy(PublicNotice $notice, LogAuditAction $audit): RedirectResponse
    {
        $notice->delete();
        $audit->handle('public_notice_deleted', 'public_notices', $notice->id, ['title' => $notice->getTranslation('title', 'am', false)]);

        return redirect()->route('admin.notices.index')->with('success', __('notices.deleted'));
    }
}

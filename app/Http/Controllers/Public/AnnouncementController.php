<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\RecruitmentAnnouncement;
use App\Services\Notices\NoticeBoard;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(NoticeBoard $board): View
    {
        $announcements = $board->paginate(12);

        return view('public.announcements.index', compact('announcements'));
    }

    public function show(RecruitmentAnnouncement $announcement): View
    {
        abort_unless($announcement->isPublished(), 404);

        $announcement->load(['vacancies' => fn ($q) => $q->where('status', 'open')->with('institution')]);

        return view('public.announcements.show', compact('announcement'));
    }
}

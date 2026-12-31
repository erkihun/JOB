<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\HeroSlider;
use App\Models\RecruitmentAnnouncement;
use App\Models\Vacancy;
use App\Services\Notices\NoticeBoard;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(NoticeBoard $board): View
    {
        $sliders = HeroSlider::active()->get();

        $openVacancies = Vacancy::query()
            ->acceptingApplications();

        $vacancies = (clone $openVacancies)
            ->with(['institution', 'announcement'])
            ->latest('published_at')
            ->limit(6)
            ->get();

        // Deadlines first: the most useful thing to see before scrolling.
        $closingSoon = (clone $openVacancies)
            ->with(['institution', 'announcement'])
            ->orderBy(RecruitmentAnnouncement::select('closing_date')->whereColumn('recruitment_announcements.id', 'vacancies.announcement_id'))
            ->limit(3)
            ->get();

        $departments = (clone $openVacancies)
            ->whereNotNull('department')->where('department', '!=', '')
            ->selectRaw('department, count(*) as vacancies_count, coalesce(sum(number_of_positions), 0) as positions_count')
            ->groupBy('department')
            ->orderByDesc('vacancies_count')->orderBy('department')
            ->limit(6)
            ->get();

        $stats = [
            'vacancies' => (clone $openVacancies)->count(),
            'positions' => (int) (clone $openVacancies)->sum('number_of_positions'),
            'institutions' => (clone $openVacancies)->whereNotNull('institution_id')->distinct()->count('institution_id'),
        ];

        // Urgent notices have their own band at the top of the page.
        $urgentNotices = $board->notices(3, urgentOnly: true);
        $notices = $board->notices(3);
        $announcements = $board->recruitment(3);

        return view('public.home', compact('sliders', 'vacancies', 'closingSoon', 'departments', 'announcements', 'notices', 'urgentNotices', 'stats'));
    }
}

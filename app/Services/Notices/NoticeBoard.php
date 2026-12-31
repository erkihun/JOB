<?php

declare(strict_types=1);

namespace App\Services\Notices;

use App\Models\PublicNotice;
use App\Models\RecruitmentAnnouncement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The public announcements list: recruitment announcements and general notices
 * together, newest first.
 */
class NoticeBoard
{
    private ?bool $ready = null;

    /**
     * New code can be live before its migration has run (shared hosting, where that
     * is a separate manual step). Until then only recruitment announcements show.
     */
    public function ready(): bool
    {
        return $this->ready ??= Schema::hasTable('public_notices');
    }

    /** @return LengthAwarePaginator<int, NoticeBoardItem> */
    public function paginate(int $perPage): LengthAwarePaginator
    {
        $page = $this->entries()->paginate($perPage);

        return $page->setCollection($this->items($page->getCollection()));
    }

    /** @return Collection<int, NoticeBoardItem> */
    public function recruitment(int $limit): Collection
    {
        return $this->newest('announcement', RecruitmentAnnouncement::query()->publiclyVisible(), $limit);
    }

    /** @return Collection<int, NoticeBoardItem> */
    public function notices(int $limit, bool $urgentOnly = false): Collection
    {
        if (! $this->ready()) {
            return collect();
        }

        return $this->newest('notice', PublicNotice::query()->visible()->when($urgentOnly, fn ($query) => $query->where('is_urgent', true)), $limit);
    }

    /**
     * Sorts only ids and dates: MySQL can run out of sort memory when the texts, which may
     * hold a big table, are part of what it sorts.
     *
     * @return Collection<int, NoticeBoardItem>
     */
    private function newest(string $kind, \Illuminate\Database\Eloquent\Builder $query, int $limit): Collection
    {
        return $this->items($query->toBase()->select('id')->selectRaw('? as kind', [$kind])
            ->orderByDesc('published_at')->orderByDesc('id')->limit($limit)->get());
    }

    private function entries(): Builder
    {
        $entries = RecruitmentAnnouncement::query()->publiclyVisible()->toBase()
            ->selectRaw("'announcement' as kind, id, published_at");

        if ($this->ready()) {
            $entries->unionAll(PublicNotice::query()->visible()->toBase()
                ->selectRaw("'notice' as kind, id, published_at"));
        }

        return DB::query()->fromSub($entries, 'board')->orderByDesc('published_at')->orderByDesc('id');
    }

    /**
     * @param  Collection<int, object{kind: string, id: string|int}>  $entries
     * @return Collection<int, NoticeBoardItem>
     */
    private function items(Collection $entries): Collection
    {
        $ids = fn (string $kind) => $entries->where('kind', $kind)->pluck('id');
        $announcements = $ids('announcement')->isEmpty() ? collect()
            : RecruitmentAnnouncement::query()->findMany($ids('announcement'))->keyBy('id');
        $notices = $ids('notice')->isEmpty() ? collect()
            : PublicNotice::query()->findMany($ids('notice'))->keyBy('id');

        return $entries->map(fn (object $entry): ?NoticeBoardItem => match ($entry->kind) {
            'notice' => $notices->has($entry->id) ? NoticeBoardItem::fromNotice($notices[$entry->id]) : null,
            default => $announcements->has($entry->id) ? NoticeBoardItem::fromAnnouncement($announcements[$entry->id]) : null,
        })->filter()->values();
    }
}

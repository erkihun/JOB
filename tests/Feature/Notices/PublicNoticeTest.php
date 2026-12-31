<?php

declare(strict_types=1);

use App\Enums\PublicNoticeType;
use App\Http\Requests\Admin\SavePublicNoticeRequest;
use App\Models\AuditLog;
use App\Models\PublicNotice;
use App\Models\RecruitmentAnnouncement;
use App\Models\User;
use App\Services\SanitizeHtml;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
    $this->admin = User::factory()->admin()->create();
});

function noticePayload(array $overrides = []): array
{
    return $overrides + [
        'type' => 'exam_call',
        'title' => ['am' => 'የጽሑፍ ፈተና ጥሪ', 'en' => ''],
        'content' => ['am' => '<p>ፈተናው በአዲስ አበባ ይሰጣል።</p>', 'en' => ''],
        'mode' => 'now',
    ];
}

test('a notice posted now is public straight away, without logging in', function (): void {
    $this->actingAs($this->admin)->post(route('admin.notices.store'), noticePayload())
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.notices.index'));
    $notice = PublicNotice::sole();
    expect($notice->type)->toBe(PublicNoticeType::ExamCall)
        ->and($notice->created_by)->toBe($this->admin->id)
        ->and(AuditLog::where('action', 'public_notice_created')->where('record_id', $notice->id)->exists())->toBeTrue();

    auth()->logout();
    foreach ([route('home'), route('announcements.index'), route('announcements.notices.show', $notice)] as $url) {
        $this->get($url)->assertOk()->assertSee('የጽሑፍ ፈተና ጥሪ')->assertSee('ፈተናው በአዲስ አበባ ይሰጣል።');
    }
});

test('hidden, scheduled and ended notices are not public, but staff can preview them', function (array $state): void {
    $notice = PublicNotice::factory()->create($state + ['title' => ['am' => 'ሚስጥራዊ ማስታወቂያ', 'en' => ''], 'is_urgent' => true]);

    $this->get(route('home'))->assertOk()->assertDontSee('ሚስጥራዊ ማስታወቂያ');
    $this->get(route('announcements.index'))->assertOk()->assertDontSee('ሚስጥራዊ ማስታወቂያ');
    $this->get(route('announcements.notices.show', $notice))->assertNotFound();
    $this->get(route('announcements.notices.file', $notice))->assertNotFound();

    $this->actingAs($this->admin)->get(route('announcements.notices.show', $notice))
        ->assertOk()->assertSee(__('notices.preview_note'));
})->with([
    'hidden' => [['is_published' => false]],
    'scheduled' => [fn () => ['published_at' => now()->addDay()]],
    'ended' => [fn () => ['visible_until' => now(PublicNotice::TIMEZONE)->subDay()->toDateString()]],
]);

test('a notice stays up through its last day in Ethiopia and then disappears by itself', function (): void {
    $this->travelTo('2027-01-10 08:00:00');
    $notice = PublicNotice::factory()->create(['visible_until' => '2027-01-12']);

    // 23:30 in Addis Ababa on the last day.
    $this->travelTo('2027-01-12 20:30:00');
    $this->get(route('announcements.notices.show', $notice))->assertOk();

    // 00:30 in Addis Ababa on the next day.
    $this->travelTo('2027-01-12 21:30:00');
    $this->get(route('announcements.notices.show', $notice))->assertNotFound();
    $this->get(route('announcements.index'))->assertDontSee($notice->getTranslation('title', 'am'));
});

test('a scheduled time is read as Ethiopian wall-clock time', function (): void {
    $this->travelTo('2027-01-10 08:00:00');
    $this->actingAs($this->admin)->post(route('admin.notices.store'),
        noticePayload(['mode' => 'schedule', 'publish_date' => '2027-01-11', 'publish_time' => '09:00']))
        ->assertSessionHasNoErrors();
    $notice = PublicNotice::sole();
    expect($notice->state())->toBe('scheduled')
        ->and($notice->published_at->utc()->format('Y-m-d H:i'))->toBe('2027-01-11 06:00');

    // Editing shows the time that was typed, and saving it again does not move it.
    $this->get(route('admin.notices.edit', $notice))->assertOk()
        ->assertSee('value="2027-01-11"', false)->assertSee('value="09:00"', false);

    auth()->logout();
    $this->travelTo('2027-01-11 06:01:00');
    $this->get(route('announcements.notices.show', $notice))->assertOk();
});

test('wrong input is refused with a clear message', function (array $input, string $field): void {
    $this->actingAs($this->admin)->post(route('admin.notices.store'), noticePayload($input))->assertSessionHasErrors($field);
    expect(PublicNotice::count())->toBe(0);
})->with([
    'no Amharic title' => [['title' => ['am' => '', 'en' => 'English only']], 'title.am'],
    'no text and no file' => [['content' => ['am' => '']], 'content.am'],
    'unknown type' => [['type' => 'party'], 'type'],
    'schedule without a date' => [['mode' => 'schedule'], 'publish_date'],
    'schedule in the past' => [['mode' => 'schedule', 'publish_date' => '2020-01-01', 'publish_time' => '09:00'], 'publish_date'],
    'end date missing' => [['has_end' => '1'], 'visible_until'],
    'end date in the past' => [['has_end' => '1', 'visible_until' => '2020-01-01'], 'visible_until'],
    'ends before it appears' => [fn () => ['mode' => 'schedule', 'publish_date' => now()->addDays(5)->toDateString(), 'publish_time' => '09:00', 'has_end' => '1', 'visible_until' => now()->addDays(2)->toDateString()], 'visible_until'],
    'a program as attachment' => [fn () => ['attachment' => UploadedFile::fake()->create('virus.exe', 10)], 'attachment'],
    'a file that is too large' => [fn () => ['attachment' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')], 'attachment'],
]);

test('a notice can be just a file, which is private until the notice is public', function (): void {
    $this->actingAs($this->admin)->post(route('admin.notices.store'), noticePayload([
        'content' => ['am' => ''], 'mode' => 'hidden',
        'attachment' => UploadedFile::fake()->create('ውጤት.pdf', 20, 'application/pdf'),
    ]))->assertSessionHasNoErrors();
    $notice = PublicNotice::sole();
    Storage::disk('local')->assertExists($notice->attachment_path);

    auth()->logout();
    $this->get(route('announcements.notices.file', $notice))->assertNotFound();

    $notice->update(['is_published' => true, 'published_at' => now()]);
    $this->get(route('announcements.notices.file', $notice))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(route('announcements.notices.show', $notice))->assertOk()->assertSee('ውጤት.pdf');
});

test('editing keeps the first publish date, and replacing or removing a file deletes the old one', function (): void {
    $this->actingAs($this->admin);
    $this->post(route('admin.notices.store'), noticePayload(['attachment' => UploadedFile::fake()->image('a.png')]));
    $notice = PublicNotice::sole();
    [$published, $first] = [$notice->published_at, $notice->attachment_path];

    $this->travel(2)->days();
    $this->flushSession(); // the old session has timed out
    $this->actingAs($this->admin);
    $this->put(route('admin.notices.update', $notice), noticePayload(['title' => ['am' => 'የተስተካከለ', 'en' => ''], 'attachment' => UploadedFile::fake()->image('b.png')]))
        ->assertSessionHasNoErrors();
    $notice->refresh();
    expect($notice->text('title'))->toBe('የተስተካከለ')->and($notice->published_at->equalTo($published))->toBeTrue();
    Storage::disk('local')->assertMissing($first);
    Storage::disk('local')->assertExists($notice->attachment_path);

    $second = $notice->attachment_path;
    $this->put(route('admin.notices.update', $notice), noticePayload(['remove_attachment' => '1', 'mode' => 'hidden']))->assertSessionHasNoErrors();
    expect($notice->refresh()->attachment_path)->toBeNull()->and($notice->state())->toBe('hidden');
    Storage::disk('local')->assertMissing($second);
});

test('an ended notice can be corrected without moving its end date', function (): void {
    $notice = PublicNotice::factory()->create(['published_at' => now()->subWeek(), 'visible_until' => now()->subDays(2)->toDateString()]);

    $this->actingAs($this->admin)->put(route('admin.notices.update', $notice),
        noticePayload(['has_end' => '1', 'visible_until' => $notice->visible_until->toDateString()]))->assertSessionHasNoErrors();
    expect($notice->refresh()->state())->toBe('expired');
});

test('the list mixes recruitment announcements and notices, newest first', function (): void {
    RecruitmentAnnouncement::factory()->create(['subject' => 'Oldest recruitment', 'published_at' => now()->subDays(3)]);
    PublicNotice::factory()->create(['type' => 'result', 'title' => ['am' => 'የፈተና ውጤት', 'en' => 'Middle results'], 'published_at' => now()->subDays(2)]);
    RecruitmentAnnouncement::factory()->create(['subject' => 'Newest recruitment', 'published_at' => now()->subDay()]);

    $this->get(route('announcements.index'))->assertOk()->assertSeeInOrder(['Newest recruitment', 'Middle results', 'Oldest recruitment']);
});

test('the list is split into pages across both kinds', function (): void {
    RecruitmentAnnouncement::factory()->count(7)->create(['published_at' => now()->subDays(2)]);
    PublicNotice::factory()->count(7)->create();

    $this->get(route('announcements.index'))->assertViewHas('announcements', fn ($p) => $p->total() === 14 && $p->count() === 12);
    $this->get(route('announcements.index', ['page' => 2]))->assertViewHas('announcements', fn ($p) => $p->count() === 2);
});

test('an urgent notice is above everything else on the home page', function (): void {
    PublicNotice::factory()->create(['is_urgent' => true, 'title' => ['am' => 'የፈተና ቀን ተቀይሯል', 'en' => '']]);

    $this->get(route('home'))->assertOk()
        ->assertSeeInOrder([__('notices.urgent_heading'), 'የፈተና ቀን ተቀይሯል', 'role="search"'], false);
});

test('visitors without a translation see the other language', function (): void {
    $notice = PublicNotice::factory()->create(['title' => ['am' => 'የአማርኛ ርዕስ', 'en' => 'English title'], 'content' => ['am' => '<p>የአማርኛ ጽሑፍ</p>', 'en' => '']]);
    $url = route('announcements.notices.show', $notice);

    $this->withSession(['locale' => 'en'])->get($url)->assertSee('English title')->assertSee('የአማርኛ ጽሑፍ');
    $this->withSession(['locale' => 'am'])->get($url)->assertSee('የአማርኛ ርዕስ')->assertDontSee('English title');
});

test('scripts are removed from the text', function (): void {
    $this->actingAs($this->admin)->post(route('admin.notices.store'),
        noticePayload(['content' => ['am' => '<p onclick="x()">ደህና</p><script>alert("xss-check")</script>']]))->assertSessionHasNoErrors();

    $this->get(route('announcements.notices.show', PublicNotice::sole()))->assertOk()
        ->assertSee('ደህና')->assertDontSee('xss-check')->assertDontSee('onclick="x()"', false);
});

test('deleting a notice takes it off the site', function (): void {
    $notice = PublicNotice::factory()->create();

    $this->actingAs($this->admin)->delete(route('admin.notices.destroy', $notice))->assertRedirect(route('admin.notices.index'));
    $this->get(route('announcements.notices.show', $notice))->assertNotFound();
    $this->get(route('home'))->assertDontSee($notice->getTranslation('title', 'am'));
});

test('only staff who may publish announcements can manage notices', function (): void {
    $notice = PublicNotice::factory()->create();
    $officer = User::factory()->screeningOfficer()->create();

    $this->actingAs($officer)->get(route('admin.notices.index'))->assertForbidden();
    $this->actingAs($officer)->post(route('admin.notices.store'), noticePayload())->assertForbidden();
    $this->actingAs($officer)->put(route('admin.notices.update', $notice), noticePayload())->assertForbidden();
    $this->actingAs($officer)->delete(route('admin.notices.destroy', $notice))->assertForbidden();
    expect(PublicNotice::count())->toBe(1);
});

test('the admin list and forms work in both languages', function (string $locale): void {
    $notice = PublicNotice::factory()->create(['visible_until' => now()->addWeek()->toDateString()]);
    PublicNotice::factory()->create(['published_at' => now()->addDay()]);
    $this->admin->update(['preferred_locale' => $locale]);
    $this->actingAs($this->admin)->withSession(['locale' => $locale]);

    $this->get(route('admin.notices.index'))->assertOk()->assertSee(__('notices.state.visible', [], $locale))->assertSee(__('notices.state.scheduled', [], $locale));
    $this->get(route('admin.notices.index', ['search' => 'የለም', 'type' => 'general']))->assertOk()->assertSee(__('messages.empty_filtered', [], $locale));
    $this->get(route('admin.notices.create'))->assertOk()->assertSee('name="title[am]"', false);
    $this->get(route('admin.notices.edit', $notice))->assertOk()->assertSee($notice->getTranslation('title', 'am'));
})->with(['am', 'en']);

test('the site keeps working when the migration has not run yet', function (): void {
    RecruitmentAnnouncement::factory()->create(['subject' => 'Recruitment still here']);
    Schema::drop('public_notices');

    $this->get(route('home'))->assertOk()->assertSee('Recruitment still here');
    $this->get(route('announcements.index'))->assertOk()->assertSee('Recruitment still here');

    $this->actingAs($this->admin)->get(route('admin.notices.index'))->assertOk()->assertSee('migrate --force');
    $this->get(route('admin.notices.create'))->assertRedirect(route('admin.notices.index'));
    $this->post(route('admin.notices.store'), noticePayload())->assertRedirect(route('admin.notices.index'));
});

test('both languages have the same notice texts', function (): void {
    $keys = fn (string $locale) => array_keys(Arr::dot(require lang_path("{$locale}/notices.php")));

    expect($keys('am'))->toBe($keys('en'));
});

test('tables keep their column widths and merged cells, and scroll on narrow screens', function (): void {
    $table = '<table style="width: 100%;"><colgroup><col style="width: 10%;"><col style="width: 90%;"></colgroup>'
        .'<tbody><tr><td width="90">ተ.ቁ</td><td width="300">ስም</td></tr><tr><td colspan="2" onclick="x()">ድምር</td></tr></tbody></table>';
    $this->actingAs($this->admin)->post(route('admin.notices.store'), noticePayload(['content' => ['am' => $table]]))->assertSessionHasNoErrors();
    $announcement = RecruitmentAnnouncement::factory()->create(['content' => $table]);

    foreach ([route('announcements.notices.show', PublicNotice::sole()), route('announcements.show', $announcement)] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        expect($html)->toContain('<div class="table-scroll"><table')
            ->and($html)->toMatch('/<col style="width:10%;?"\s*\/?>/')
            ->and($html)->toContain('<td width="90">ተ.ቁ</td>')
            ->and($html)->toContain('<td colspan="2">ድምር</td>')
            ->and($html)->toContain('.announcement-content .table-scroll');
    }

    // The wrapper is only added for display, so the editor gets the plain table back.
    expect(PublicNotice::sole()->text('content'))->not->toContain('table-scroll');
});

test('the home page shows general notices right after the hero, apart from recruitment announcements', function (): void {
    foreach (range(1, 4) as $day) {
        PublicNotice::factory()->create(['title' => ['am' => "ማስታወቂያ-{$day}", 'en' => ''], 'is_urgent' => false, 'published_at' => now()->subDays(10 - $day)]);
    }
    // Newer recruitment announcements must not push the notices off the page.
    RecruitmentAnnouncement::factory()->count(3)->create(['subject' => 'የቅጥር-ርዕስ', 'published_at' => now()->subMinute()]);

    $this->withSession(['locale' => 'am'])->get(route('home'))->assertOk()
        ->assertSeeInOrder(['id="closing-heading"', 'id="notices-heading"', 'ማስታወቂያ-4', 'ማስታወቂያ-3', 'ማስታወቂያ-2', 'id="open-vacancies-heading"', 'id="announcements-heading"', 'የቅጥር-ርዕስ'], false)
        ->assertDontSee('ማስታወቂያ-1');
});

test('the home page has no notices section when there is nothing to show', function (): void {
    $this->get(route('home'))->assertOk()->assertDontSee('notices-heading');
});

test('a notice that is only a file shows the file name on the home page', function (): void {
    PublicNotice::factory()->create(['content' => ['am' => '', 'en' => ''], 'attachment_path' => 'notices/a.pdf', 'attachment_name' => 'የተጠሩ ዝርዝር.pdf']);

    $this->get(route('home'))->assertOk()->assertSee('የተጠሩ ዝርዝር.pdf');
});

test('a table of a thousand people pasted from Word can be posted and read', function (): void {
    $row = fn (int $i): string => '<tr>'.str_repeat("<td valign=\"top\" width=\"90\">\n<p class=\"MsoNormal\">የሰው ሀብት ባለሙያ</p>\n</td>", 7)."<td><p>ሰው-{$i}-መጨረሻ</p></td></tr>";
    $table = '<table class="MsoTableGrid"><tbody>'.implode('', array_map($row, range(1, 1000))).'</tbody></table>';
    expect(mb_strlen($table))->toBeGreaterThan(200000);

    $this->actingAs($this->admin)->post(route('admin.notices.store'), noticePayload(['content' => ['am' => $table]]))->assertSessionHasNoErrors();

    $notice = PublicNotice::sole();
    foreach (range(1, 2) as $_) {
        $this->get(route('announcements.notices.show', $notice))->assertOk()->assertSee('ሰው-1-መጨረሻ')->assertSee('ሰው-1000-መጨረሻ');
    }
    $this->get(route('home'))->assertOk();
    $this->get(route('admin.notices.edit', $notice))->assertOk()->assertSee('ሰው-1000-መጨረሻ');

    // An edit shows at once, although big texts are kept ready for visitors.
    $this->put(route('admin.notices.update', $notice), noticePayload(['content' => ['am' => str_replace('ሰው-1000-', 'ሌላ-1000-', $table)]]))->assertSessionHasNoErrors();
    $this->get(route('announcements.notices.show', $notice))->assertSee('ሌላ-1000-መጨረሻ')->assertDontSee('ሰው-1000-መጨረሻ');
});

test('a text beyond the limit is refused with advice', function (): void {
    $this->actingAs($this->admin)->post(route('admin.notices.store'), noticePayload(['content' => ['am' => str_repeat('a', SavePublicNoticeRequest::MAX_CONTENT + 1)]]))
        ->assertSessionHasErrors(['content.am' => __('notices.text_too_long')]);
});

test('big texts are cleaned of scripts, also from the cache', function (): void {
    $html = '<p>'.str_repeat('ረጅም ጽሑፍ ', 5000).'</p><script>alert(1)</script><p onclick="x()">መጨረሻ</p>';

    foreach (range(1, 2) as $_) {
        expect(app(SanitizeHtml::class)->forDisplay($html))->toContain('<p>መጨረሻ</p>')->not->toContain('script')->not->toContain('onclick');
    }
});

test('big tables lose only markup that shows nothing', function (): void {
    $filler = str_repeat("<tr>\n<td class=\"a\" valign=\"top\" width=\"90\" lang=\"AM\">\n<p class=\"MsoNormal\">ሙላ</p>\n</td>\n</tr>\n", 1000);
    $html = '<p>መግቢያ <b>ደማቅ</b> ጽሑፍ</p><table class="MsoTableGrid"><tbody>'.$filler
        .'<tr><td colspan="2" class="x"><p>አንድ</p><p>ሁለት</p></td><td><p style="text-align:center;">መሃል</p></td><td><p class="y"><b>ሀ</b> &lt; <i>ለ</i></p></td></tr>'
        .'<tr><td><p>ውጭ</p><table><tbody><tr><td><p>ውስጥ</p></td></tr></tbody></table></td></tr></tbody></table><p>መጨረሻ</p>';

    $clean = app(SanitizeHtml::class)->clean($html);

    expect(substr_count($clean, '<td width="90">ሙላ</td>'))->toBe(1000)
        ->and($clean)->toContain('<p>መግቢያ <b>ደማቅ</b> ጽሑፍ</p>')
        ->toContain('<td colspan="2"><p>አንድ</p><p>ሁለት</p></td>')
        ->toContain('<td><p style="text-align:center;">መሃል</p></td>')
        ->toContain('<td><b>ሀ</b> &lt; <i>ለ</i></td>')
        ->toContain('<td><p>ውጭ</p><table><tbody><tr><td>ውስጥ</td></tr></tbody></table></td>')
        ->toContain('<p>መጨረሻ</p>')
        ->not->toContain('Mso')->not->toContain('valign');
});

test('lists never load or sort by the texts, which can hold big tables', function (): void {
    PublicNotice::factory()->create(['is_urgent' => true]);
    RecruitmentAnnouncement::factory()->create();
    $sorting = [];
    DB::listen(function ($query) use (&$sorting): void {
        if (preg_match('/^select \* from "(public_notices|recruitment_announcements)" .*order by/', $query->sql)) {
            $sorting[] = $query->sql;
        }
    });

    $this->actingAs($this->admin)->get(route('admin.notices.index'))->assertOk();
    $this->get(route('home'))->assertOk();
    $this->get(route('announcements.index'))->assertOk();

    expect($sorting)->toBe([]);
});

test('before a notice is opened its table shows as a table, not as one line of words', function (): void {
    $rows = implode('', array_map(fn (int $i): string => "<tr><td>ሰው-{$i}</td><td onclick=\"x()\">ክፍል</td></tr>", range(1, 40)));
    PublicNotice::factory()->create(['content' => ['am' => "<p>ፈተናው ታህሳስ 27 ይሰጣል።</p><table><tbody>{$rows}</tbody></table><p>ከታች</p>", 'en' => '']]);
    RecruitmentAnnouncement::factory()->create(['content' => '<table><tbody><tr><td>ብቸኛ-ረድፍ</td></tr></tbody></table><p>ከሰንጠረዥ በኋላ</p>']);

    foreach (['home', 'announcements.index'] as $page) {
        $html = $this->withSession(['locale' => 'am'])->get(route($page))->assertOk()
            ->assertSee('<td>ሰው-6</td>', false)->assertDontSee('ሰው-7')->assertDontSee('onclick="x()"', false)
            ->assertSee('+ 34 ተጨማሪ ረድፎች')
            ->assertSee('<td>ብቸኛ-ረድፍ</td>', false)->assertSee('ከሰንጠረዥ በኋላ')
            ->getContent();
        // Once in the table, and not again in the text above it.
        expect(substr_count($html, 'ሰው-1<'))->toBe(1)
            ->and($html)->toMatch('~ፈተናው ታህሳስ 27 ይሰጣል።\s*</p>~u');
    }
});

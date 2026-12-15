<?php

namespace Tests\Feature;

use App\Models\Paper;
use App\Models\Setting;
use App\Models\Submit;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class PaperSummaryDueDateTest extends TestCase
{
    public function test_only_past_due_dates_are_highlighted(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(23, 59));
        $user = User::findOrFail(1);
        $this->actingAs($user);
        Gate::before(fn () => true);
        Setting::setval('show_aec_name', '0');

        $paper = Paper::findOrFail(1);
        $paper->pdf_file_id = 0;
        $paper->setRelation('paperowner', $user);
        $paper->setRelation('currentstatus', (object) ['name' => 'Reviewing']);
        $reviews = collect([
            (object) ['id' => 10001, 'status' => 1, 'user' => $user, 'task' => (object) ['due_date' => '2026-12-14']],
            (object) ['id' => 10002, 'status' => 1, 'user' => $user, 'task' => (object) ['due_date' => '2026-12-15']],
            (object) ['id' => 10003, 'status' => 1, 'user' => $user, 'task' => (object) ['due_date' => '2026-12-16']],
            (object) ['id' => 10004, 'status' => 1, 'user' => $user, 'task' => (object) ['due_date' => null]],
            (object) ['id' => 10005, 'status' => 1, 'user' => $user, 'task' => null],
            (object) ['id' => 10006, 'status' => 1, 'user' => $user, 'task' => (object) ['due_date' => '2026-12-01']],
        ]);
        $submit = Submit::factory()->create(['paper_id' => $paper->id]);
        $submit->round = 1;
        $submit->setRelation('reviews', $reviews);
        $paper->setRelation('currentsubmit', $submit);

        $html = Blade::render('<x-paper.psummarytable2 :all="$papers" />', ['papers' => [$paper]]);
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($document);

        foreach ([
            '2026-12-14 (+1)' => true,
            '2026-12-01 (+14)' => true,
            '2026-12-15' => false,
            '2026-12-16' => false,
        ] as $text => $overdue) {
            $spans = $xpath->query("//span[normalize-space(.)='$text']");
            $this->assertCount(1, $spans);
            $this->assertSame($overdue, str_contains($spans->item(0)->getAttribute('class'), 'bg-red-700'));
        }
        $this->assertCount(2, $xpath->query("//span[contains(@class, 'bg-red-700')]"));
    }
}

<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\File;
use App\Models\LogAccess;
use App\Models\Paper;
use App\Models\RevConflict;
use App\Models\Review;
use App\Models\Role;
use App\Models\Score;
use App\Models\Submit;
use App\Models\Task;
use App\Models\User;
use App\Models\Viewpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
// use PHPUnit\Framework\TestCase;
use Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class ReviewTest extends TestCase
{

    /**
     *
     */
    public function test_review(): void
    {
        $rev1 = User::factory()->create();
        $rev1->roles()->attach(4); // 4=reviewer
        $rev1->test_revconflict(); // Biddingをする
        // Reviewを作成する
        $revconfs = RevConflict::with('bidding')->where('user_id', $rev1->id)->get();
        foreach ($revconfs as $rv) {
            if ($rv->bidding_id > 3) {
                $paper = Paper::find($rv->paper_id);
                Review::firstOrCreate([
                    'submit_id' => $paper->submits->first()->id,
                    'paper_id' => $rv->paper_id,
                    'user_id' => $rev1->id,
                    'category_id' => $paper->category_id,
                    'ismeta' => false,
                ]);
            }
        }
        //つくったReviewについて、それぞれスコアを設定する
        $reviews = Review::where('user_id', $rev1->id)->get();
        foreach($reviews as $rv){
            $paper = Paper::find($rv->paper_id);
            $score_viewpointid = Viewpoint::where('category_id', $paper->category_id)->whereRaw("target & ? != 0", [$rv->target + 1])->where("name","score")->first()->id;
            $scr = Score::firstOrCreate([
                'review_id' => $rv->id,
                'user_id' => $rev1->id,
                'viewpoint_id' => $score_viewpointid,
                'value' => 5+($paper->id % 3),
            ]);
        }

        $suball = Submit::where('score','!=', null)->get()->toArray();
        foreach($suball as $sub){
            $this->assertTrue($sub['score'] == 5+($sub['paper_id']%3));
            $this->assertTrue($sub['stddevscore'] == 0);
        }

        $rev2 = User::factory()->create();
        $rev2->roles()->attach(4); // 4=reviewer
        $rev2->test_revconflict(); // Biddingをする
        // Reviewを作成する
        $revconfs = RevConflict::with('bidding')->where('user_id', $rev2->id)->get();
        foreach ($revconfs as $rv) {
            if ($rv->bidding_id > 3) {
                $paper = Paper::find($rv->paper_id);
                Review::firstOrCreate([
                    'submit_id' => $paper->submits->first()->id,
                    'paper_id' => $rv->paper_id,
                    'user_id' => $rev2->id,
                    'category_id' => $paper->category_id,
                    'ismeta' => false,
                ]);
            }
        }
        //つくったReviewについて、それぞれスコアを設定する
        $reviews = Review::where('user_id', $rev2->id)->get();
        foreach($reviews as $rv){
            $paper = Paper::find($rv->paper_id);
            $score_viewpointid = Viewpoint::where('category_id', $paper->category_id)->whereRaw("target & ? != 0", [$rv->target + 1])->where("name","score")->first()->id;
            // $score_viewpointid = Viewpoint::where('category_id', $paper->category_id)->where("name","score")->first()->id;
            $scr = Score::firstOrCreate([
                'review_id' => $rv->id,
                'user_id' => $rev2->id,
                'viewpoint_id' => $score_viewpointid,
                'value' => 4+($paper->id % 3),
            ]);
        }
        $suball = Submit::where('score','!=', null)->get()->toArray();
        foreach($suball as $sub){
            $this->assertTrue($sub['score'] == 4.5+($sub['paper_id']%3));
            // dump($sub['stddevscore']);
            $this->assertTrue($sub['stddevscore'] == 0.5);
        }
    }

    public function test_urllink_preserves_ampersands_in_query_strings(): void
    {
        $url = 'https://example.com/?first=1&second=2';

        foreach ([$url, htmlspecialchars($url, ENT_QUOTES, 'UTF-8')] as $input) {
            $linked = Review::urllink($input);

            $this->assertStringContainsString('href="https://example.com/?first=1&amp;second=2"', $linked);
            $this->assertStringNotContainsString('&amp;amp;', $linked);
        }
    }

    public function test_urllink_supports_japanese_query_strings(): void
    {
        $url = 'https://tce.eplang.jp/index.php?記事査読の手引き';

        $linked = Review::urllink($url);

        $this->assertStringContainsString('href="' . $url . '"', $linked);
        $this->assertStringContainsString('>' . $url . '</a>', $linked);
    }

    public function test_downloaded_at_is_not_reported_for_a_different_or_unknown_pdf_round(): void
    {
        [$review, $pdf] = $this->reviewWithPdf();
        $review->forceFill(['downloaded_at' => '2026-12-01 10:00:00'])->save();
        $task = Task::create(['submit_id' => $review->submit_id, 'workflow_id' => 4, 'started' => true]);
        $task->forceFill(['review_id' => $review->id])->save();

        foreach ([1, null] as $round) {
            $pdf->round = $round;
            if ($round === null) $pdf->created_at = '2000-01-01 00:00:00';
            $pdf->save();
            $review->unsetRelation('paper');
            $task->unsetRelation('review');

            $this->assertNull($review->updateReviewDownloadedAt());
            $this->assertNull($task->updateReviewDownloadedAt());
            $this->assertSame('2026-12-01 10:00:00', $review->fresh()->downloaded_at);
        }
    }

    public function test_downloaded_at_uses_first_access_on_or_after_the_request(): void
    {
        [$review, $pdf] = $this->reviewWithPdf();
        $review->forceFill([
            'request_at' => '2026-12-02 10:00:00',
            'downloaded_at' => '2026-12-01 10:00:00',
        ])->save();

        foreach (['2026-12-01 10:00:00', '2026-12-02 10:00:00', '2026-12-03 10:00:00'] as $date) {
            LogAccess::create([
                'uid' => $review->user_id,
                'url' => "/file/{$pdf->id}/show/test",
                'method' => 'GET',
            ])->forceFill(['created_at' => $date])->save();
        }

        $this->assertSame('2026-12-02 10:00', $review->updateReviewDownloadedAt());
        $this->assertSame('2026-12-02 10:00:00', $review->fresh()->downloaded_at);
        $this->assertSame('2026-12-02 10:00', $review->updateReviewDownloadedAt());
        $task = Task::create(['submit_id' => $review->submit_id, 'workflow_id' => 4, 'started' => true]);
        $task->forceFill(['review_id' => $review->id])->save();
        $this->assertSame('2026-12-02 10:00:00', $task->updateReviewDownloadedAt());
    }

    public function test_downloaded_at_ignores_old_round_files_and_accesses_before_request(): void
    {
        [$review, $pdf] = $this->reviewWithPdf();
        $review->forceFill([
            'request_at' => '2026-12-02 10:00:00',
            'downloaded_at' => '2026-12-01 10:00:00',
        ])->save();
        $review->submit->forceFill(['receiptsent_at' => '2026-12-02 09:00:00'])->save();
        $pdf->forceFill(['created_at' => '2026-12-02 08:00:00'])->save();
        $oldPdf = new File();
        $oldPdf->forceFill([
            'fname' => 'old.pdf',
            'paper_id' => $review->paper_id,
            'filetype_id' => 1,
            'round' => 1,
            'created_at' => '2026-12-01 08:00:00',
        ])->save();
        foreach ([$pdf, $oldPdf] as $file) {
            $date = $file->id === $pdf->id ? '2026-12-01 10:00:00' : '2026-12-03 10:00:00';
            LogAccess::create([
                'uid' => $review->user_id,
                'url' => "/file/{$file->id}/show/test",
                'method' => 'GET',
            ])->forceFill(['created_at' => $date])->save();
        }

        $this->assertNull($review->updateReviewDownloadedAt());
        $this->assertNull($review->fresh()->downloaded_at);
    }

    public function test_downloaded_at_can_use_a_previous_file_in_the_same_round(): void
    {
        [$review] = $this->reviewWithPdf();
        $review->forceFill(['request_at' => '2026-12-02 10:00:00'])->save();
        $review->submit->forceFill(['receiptsent_at' => '2026-12-02 09:00:00'])->save();
        $previousPdf = new File();
        $previousPdf->forceFill([
            'fname' => 'previous.pdf',
            'paper_id' => $review->paper_id,
            'filetype_id' => 1,
            'round' => 2,
            'created_at' => '2026-12-01 08:00:00',
        ])->save();
        LogAccess::create([
            'uid' => $review->user_id,
            'url' => "/file/{$previousPdf->id}/show/test",
            'method' => 'GET',
        ])->forceFill(['created_at' => '2026-12-02 11:00:00'])->save();

        $this->assertSame('2026-12-02 11:00', $review->updateReviewDownloadedAt());
    }

    private function reviewWithPdf(): array
    {
        $paper = Paper::factory()->create();
        $submit = $paper->submits()->first();
        $submit->forceFill(['round' => 2])->save();
        $pdf = new File();
        $pdf->forceFill([
            'fname' => 'review.pdf',
            'paper_id' => $paper->id,
            'filetype_id' => 1,
            'round' => 2,
        ])->save();
        $paper->pdf_file_id = $pdf->id;
        $paper->save();
        $review = Review::create([
            'paper_id' => $paper->id,
            'submit_id' => $submit->id,
            'user_id' => User::factory()->create()->id,
            'category_id' => $paper->category_id,
            'target' => 0,
            'status' => 0,
        ]);

        return [$review, $pdf];
    }
}

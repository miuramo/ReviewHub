<?php

namespace Tests\Feature;

use App\Models\Bb;
use App\Models\File;
use App\Models\Paper;
use App\Models\Review;
use App\Models\Role;
use App\Models\Submit;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReviewRoundTest extends TestCase
{
    private function rounds(): array
    {
        $this->travelTo(now()->subDays(30));
        $paper = Paper::factory()->cat(1)->create();
        $first = $paper->currentsubmit;
        $first->forceFill(['submitted_at' => now()->addDays(8)])->save();
        $this->travel(10)->days();
        $second = Submit::factory()->create([
            'paper_id' => $paper->id,
            'category_id' => $paper->category_id,
            'round' => 2,
            'submitted_at' => null,
        ]);
        $paper->refresh();
        return [$paper, $first, $second];
    }

    private function file(Paper $paper, array $attributes = []): File
    {
        $file = new File();
        $file->forceFill(array_merge([
            'fname' => 'file.pdf',
            'paper_id' => $paper->id,
        ], $attributes))->save();
        return $file;
    }

    public function test_legacy_file_round_is_inferred_from_submit_creation_and_saved(): void
    {
        [$paper, $first, $second] = $this->rounds();
        $file = $this->file($paper, ['created_at' => $second->created_at->copy()->addDay()]);
        $this->assertSame(2, $file->guessReviewRound());
        $this->assertDatabaseHas('files', ['id' => $file->id, 'round' => 2, 'submit_id' => $second->id]);

        $beforeSecond = $this->file($paper, ['created_at' => $second->created_at->copy()->subSecond()]);
        $this->assertSame(1, $beforeSecond->guessReviewRound());
        $this->assertDatabaseHas('files', ['id' => $beforeSecond->id, 'round' => 1, 'submit_id' => $first->id]);

        $linked = $this->file($paper, ['submit_id' => $first->id]);
        $this->assertSame(1, $linked->guessReviewRound());
        $this->assertDatabaseHas('files', ['id' => $linked->id, 'round' => 1, 'submit_id' => $first->id]);

        $unknown = $this->file($paper, ['created_at' => $first->created_at->copy()->subDay()]);
        $this->assertNull($unknown->guessReviewRound());
        $this->assertStringContainsString('_runknown_', $unknown->downloadName());
        $this->assertDatabaseHas('files', ['id' => $unknown->id, 'round' => null, 'submit_id' => null]);
    }

    public function test_ambiguous_submit_creation_times_are_not_guessed(): void
    {
        [$paper, $first, $second] = $this->rounds();
        $second->forceFill(['created_at' => $first->created_at])->save();
        $file = $this->file($paper, ['created_at' => $first->created_at->copy()->addDay()]);

        $this->assertNull($file->guessReviewRound());
        $this->assertDatabaseHas('files', ['id' => $file->id, 'round' => null, 'submit_id' => null]);
    }

    public function test_answer_file_is_selected_for_the_requested_round(): void
    {
        [$paper, $first, $second] = $this->rounds();
        $firstAnswer = $this->file($paper, [
            'filetype_id' => 2,
            'created_at' => $first->created_at->copy()->addDay(),
        ]);
        $secondAnswer = $this->file($paper, ['filetype_id' => 2, 'round' => 2]);

        $this->assertSame($firstAnswer->id, $paper->answer_file($first)->id);
        $this->assertDatabaseHas('files', ['id' => $firstAnswer->id, 'round' => 1, 'submit_id' => $first->id]);
        $this->assertSame($secondAnswer->id, $paper->answer_file($second)->id);
        $secondAnswer->delete();
        $this->assertNull($paper->answer_file($second));
    }

    public function test_review_results_use_the_pdf_and_thumbnail_from_the_reviewed_round(): void
    {
        [$paper, $first, $second] = $this->rounds();
        $oldPdf = $this->file($paper, [
            'filetype_id' => 1,
            'archived' => 1,
            'key' => 'oldpdf1234567890',
            'created_at' => $first->created_at->copy()->addDay(),
        ]);
        $currentPdf = $this->file($paper, [
            'filetype_id' => 1,
            'submit_id' => $second->id,
            'round' => 2,
            'key' => 'newpdf1234567890',
        ]);
        $this->file($paper, [
            'filetype_id' => 1,
            'submit_id' => $first->id,
            'round' => 1,
            'pending' => 1,
        ]);
        $this->file($paper, [
            'filetype_id' => 1,
            'submit_id' => $second->id,
            'round' => 1,
        ]);
        $paper->forceFill(['pdf_file_id' => $currentPdf->id])->save();
        $user = User::findOrFail(2);
        $oldLink = route('file.showhash', ['file' => $oldPdf->id, 'hash' => substr($oldPdf->key, 0, 8)]);
        $oldThumbnail = route('file.altimgshow', ['file' => $oldPdf->id, 'hash' => substr($oldPdf->key, 0, 8)]);
        $currentLink = route('file.showhash', ['file' => $currentPdf->id, 'hash' => substr($currentPdf->key, 0, 8)]);
        $currentThumbnail = route('file.altimgshow', ['file' => $currentPdf->id, 'hash' => substr($currentPdf->key, 0, 8)]);

        $this->actingAs($user)->get(route('review.commentsubmit', ['sub' => $first->id, 'token' => $first->token()]))
            ->assertOk()->assertSee($oldLink)->assertSee($oldThumbnail)
            ->assertDontSee($currentLink)->assertDontSee($currentThumbnail);
        $this->assertDatabaseHas('files', ['id' => $oldPdf->id, 'round' => 1, 'submit_id' => $first->id]);
        $this->actingAs($user)->get(route('review.commentpaper', [
            'cat' => $paper->category_id, 'paper' => $paper->id, 'token' => $first->token(),
        ]))->assertOk()->assertSee($oldLink)->assertSee($oldThumbnail);
        $this->actingAs($user)->get(route('review.commentsubmit', ['sub' => $second->id, 'token' => $second->token()]))
            ->assertOk()->assertSee($currentLink)->assertSee($currentThumbnail)->assertDontSee($oldLink);
    }

    public function test_review_results_report_when_the_round_pdf_is_unavailable(): void
    {
        [$paper, $first, $second] = $this->rounds();
        $currentPdf = $this->file($paper, [
            'filetype_id' => 1,
            'submit_id' => $second->id,
            'round' => 2,
            'key' => 'newpdf1234567890',
        ]);
        $paper->forceFill(['pdf_file_id' => $currentPdf->id])->save();
        $currentLink = route('file.showhash', ['file' => $currentPdf->id, 'hash' => substr($currentPdf->key, 0, 8)]);
        $currentThumbnail = route('file.altimgshow', ['file' => $currentPdf->id, 'hash' => substr($currentPdf->key, 0, 8)]);

        $this->actingAs(User::findOrFail(2))
            ->get(route('review.commentsubmit', ['sub' => $first->id, 'token' => $first->token()]))
            ->assertOk()->assertSee('この査読ラウンドの論文PDFが見つかりません。')
            ->assertDontSee($currentLink)->assertDontSee($currentThumbnail);
    }

    public function test_old_review_request_is_rejected_without_changing_review_or_creating_tasks(): void
    {
        [$paper, $first] = $this->rounds();
        $review = Review::create([
            'paper_id' => $paper->id,
            'submit_id' => $first->id,
            'user_id' => User::factory()->create()->id,
            'category_id' => $paper->category_id,
            'target' => 0,
            'status' => 0,
        ]);

        $this->post(route('review.req_confirm_post', ['review' => $review, 'token' => $review->token_for_request()]), [
            'action' => 'accept',
        ])->assertStatus(409);
        $this->assertSame(0, $review->fresh()->status);
        $this->assertDatabaseMissing('tasks', ['subject_id' => $review->user_id, 'workflow_id' => 4]);
        $this->actingAs(User::findOrFail(2))
            ->get(route('task.create', ['review' => $review->id]))
            ->assertStatus(409);
    }

    public function test_current_review_task_is_created_for_its_submit(): void
    {
        [$paper, , $second] = $this->rounds();
        $review = Review::create([
            'paper_id' => $paper->id,
            'submit_id' => $second->id,
            'user_id' => User::factory()->create()->id,
            'category_id' => $paper->category_id,
            'target' => 0,
            'status' => 0,
        ]);

        $this->assertTrue($review->do_assign());
        $this->assertDatabaseHas('tasks', ['submit_id' => $second->id, 'subject_id' => $review->user_id, 'workflow_id' => 4]);
    }

    public function test_board_adoption_requires_current_round_and_records_its_identity(): void
    {
        Mail::fake();
        [$paper, $first, $second] = $this->rounds();
        $file = $this->file($paper, ['pending' => 1]);
        $oldBoard = Bb::create(['paper_id' => $paper->id, 'submit_id' => $first->id, 'type' => 4, 'key' => 'oldkey']);
        $newBoard = Bb::create(['paper_id' => $paper->id, 'submit_id' => $second->id, 'type' => 4, 'key' => 'newkey']);
        $user = User::findOrFail(2);
        $data = ['file_id' => $file->id, 'ftype' => 'pdf'];

        $this->actingAs($user)->post(route('bb.adopt', ['bb' => $oldBoard->id, 'key' => $oldBoard->key]), $data)
            ->assertSessionHas('feedback.error');
        $this->assertDatabaseHas('files', ['id' => $file->id, 'submit_id' => null, 'round' => null, 'pending' => 1]);

        $this->actingAs($user)->post(route('bb.adopt', ['bb' => $newBoard->id, 'key' => $newBoard->key]), $data)
            ->assertSessionHas('feedback.success');
        $this->assertDatabaseHas('files', ['id' => $file->id, 'submit_id' => $second->id, 'round' => 2, 'filetype_id' => 1, 'pending' => 0]);
        $this->assertDatabaseHas('papers', ['id' => $paper->id, 'pdf_file_id' => $file->id]);
    }

    public function test_assignment_map_uses_current_submit_instead_of_paper_id(): void
    {
        [$paper, $first, $second] = $this->rounds();
        $this->assertNotEquals($paper->id, $second->id);
        $reviewer = User::factory()->create();
        $oldReviewer = User::factory()->create();
        Review::create(['paper_id' => $paper->id, 'submit_id' => $first->id, 'user_id' => $oldReviewer->id, 'target' => 0]);
        $this->assertArrayNotHasKey($oldReviewer->id, Review::arr_pu_star([$paper])[$paper->id] ?? []);
        $role = Role::findByIdOrName('rev');
        $url = route('role.revassignpost', ['role' => $role, 'cat' => $paper->category_id]);
        $data = ['paper_id' => $paper->id, 'user_id' => $reviewer->id, 'status' => 1];

        $this->actingAs(User::findOrFail(2))->post($url, $data)->assertOk()->assertSee('★');
        $this->assertDatabaseHas('reviews', ['paper_id' => $paper->id, 'submit_id' => $second->id, 'user_id' => $reviewer->id]);
        $this->assertDatabaseMissing('reviews', ['submit_id' => $first->id, 'user_id' => $reviewer->id]);
        $this->actingAs(User::findOrFail(2))->post($url, array_merge($data, ['status' => 0]))->assertOk();
        $this->assertSoftDeleted('reviews', ['submit_id' => $second->id, 'user_id' => $reviewer->id]);
    }
}

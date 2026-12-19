<?php

namespace Tests\Unit;

use App\Models\File;
use App\Models\Paper;
use App\Models\Review;
use App\Models\Task;
use App\Models\User;
use Tests\TestCase;

class SubmitTest extends TestCase
{
    public function test_task_warnings_load_reviewers_and_resolve_unlinked_reviews(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
        $paper = Paper::factory()->create();
        $submit = $paper->submits()->first();
        $pdf = new File();
        $pdf->forceFill(['fname' => 'review.pdf', 'paper_id' => $paper->id, 'round' => $submit->round])->save();
        $paper->pdf_file_id = $pdf->id;
        $paper->save();
        $users = User::factory()->count(2)->create();
        $reviews = $users->map(function ($user) use ($submit, $paper) {
            $review = Review::create([
                'submit_id' => $submit->id,
                'paper_id' => $paper->id,
                'user_id' => $user->id,
                'target' => 0,
            ]);
            $review->forceFill(['downloaded_at' => '2026-12-01 10:00:00'])->save();
            return $review;
        });

        $linked = Task::create([
            'submit_id' => $submit->id,
            'workflow_id' => 4,
            'subject_id' => $users[0]->id,
            'due_date' => '2026-12-14',
        ]);
        $linked->forceFill(['review_id' => $reviews[0]->id])->save();
        $unlinked = Task::create([
            'submit_id' => $submit->id,
            'workflow_id' => 4,
            'subject_id' => $users[1]->id,
            'due_date' => '2026-12-15',
        ]);
        Task::create(['submit_id' => $submit->id, 'workflow_id' => 4, 'due_date' => '2026-12-14']);
        Task::create(['submit_id' => $submit->id, 'workflow_id' => 4, 'due_date' => '2026-12-17']);
        Task::create(['submit_id' => $submit->id, 'workflow_id' => 4]);
        Task::create(['submit_id' => $submit->id, 'workflow_id' => 1]);

        $warnings = $submit->warningsByTask();

        $this->assertSame([
            $users[0]->name . '様へ：査読報告の編集がまだ開始されていません。',
            $users[1]->name . '様へ：査読報告の編集がまだ開始されていません。',
            '(査読未設定)',
        ], $warnings);
        $this->assertDatabaseHas('tasks', ['id' => $unlinked->id, 'review_id' => $reviews[1]->id]);
        foreach ($submit->tasks->where('workflow_id', 4)->whereNotNull('review_id') as $task) {
            $this->assertTrue($task->relationLoaded('review'));
            $this->assertTrue($task->review->relationLoaded('user'));
        }
    }
}

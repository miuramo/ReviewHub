<?php

namespace Tests\Feature;

use App\Livewire\TaskDuedate;
use App\Models\Task;
use DOMDocument;
use DOMXPath;
use Livewire\Livewire;
use Tests\TestCase;

class TaskDuedateTest extends TestCase
{
    public function test_overdue_dates_are_highlighted_with_elapsed_days(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->setTime(23, 59));

        foreach ([
            ['2026-12-14', '2026-12-14 (+1)', true],
            ['2026-12-01', '2026-12-01 (+14)', true],
            ['2026-12-15', '2026-12-15', false],
            ['2026-12-16', '2026-12-16', false],
            [null, '未設定', false],
        ] as [$date, $text, $overdue]) {
            $task = Task::factory()->create(['due_date' => $date]);
            $component = Livewire::test(TaskDuedate::class, ['task' => $task]);

            $document = new DOMDocument();
            $document->loadHTML('<?xml encoding="UTF-8">'.$component->html());
            $spans = (new DOMXPath($document))->query("//button/span[normalize-space(.)='$text']");
            $this->assertCount(1, $spans);
            $this->assertSame($overdue, str_contains($spans->item(0)->getAttribute('class'), 'bg-red-700'));

            $component->set('is_editing', true)->assertSee('wire:model.live="due_date"', false);
        }
    }
}

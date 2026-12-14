<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class EnqueteItemViewTest extends TestCase
{
    public function test_unanswered_items_use_color_based_on_whether_they_are_mandatory(): void
    {
        foreach ([true => 'text-red-600', false => 'text-blue-600'] as $mandatory => $color) {
            $item = (object) [
                'content' => 'Question;text',
                'contentafter' => '',
                'desc' => 'Question',
                'name' => 'question',
                'is_mandatory' => $mandatory,
            ];
            $html = Blade::render(
                '<x-enquete.itmview :itm="$item" :loop="$iteration" :current="$answer" />',
                ['item' => $item, 'iteration' => (object) ['iteration' => 1], 'answer' => null],
            );

            $this->assertStringContainsString('<span class="'.$color.' font-extrabold text-sm">(未入力)</span>', $html);
        }
    }
}

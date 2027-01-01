<?php

namespace Tests\Feature;

use App\Livewire\QuestionInsightsDisplay;
use App\Models\Set;
use Livewire\Livewire;
use Tests\TestCase;

class QuestionInsightsDisplayTest extends TestCase
{
    public function test_it_renders_when_the_set_author_has_been_deleted(): void
    {
        $question = $this->CreateQuestion(['set_id' => Set::factory()->create()->id]);
        $question->set->user->delete();

        Livewire::test(QuestionInsightsDisplay::class, ['question' => $question->fresh()])
            ->assertOk();
    }

    public function test_it_shows_the_author_when_present(): void
    {
        $question = $this->CreateQuestion(['set_id' => Set::factory()->create()->id]);

        Livewire::test(QuestionInsightsDisplay::class, ['question' => $question])
            ->assertSee($question->set->user->name);
    }
}

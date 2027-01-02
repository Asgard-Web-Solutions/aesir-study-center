<?php

namespace Tests\Feature;

use App\Actions\ExamSession\AwardCreditsForMastery;
use App\Enums\Mastery;
use App\Models\Credit;
use App\Models\Set;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MasteryCreditsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{Mastery, Mastery, string}> */
    public static function masteryLevels(): array
    {
        return [
            'familiar' => [Mastery::Unskilled, Mastery::Familiar, 'familiar'],
            'proficient' => [Mastery::Familiar, Mastery::Proficient, 'proficient'],
            'mastered' => [Mastery::Proficient, Mastery::Mastered, 'mastered'],
        ];
    }

    #[DataProvider('masteryLevels')]
    public function test_mastery_bonus_goes_to_the_learner_who_earned_it(Mastery $from, Mastery $to, string $level): void
    {
        $someoneElse = $this->userWithCredits();
        $learner = $this->userWithCredits();
        $examSet = Set::factory()->create(['user_id' => $learner->id]);

        AwardCreditsForMastery::execute($learner, $examSet, $from->value, $to->value);

        $this->assertCredits($someoneElse, 5, 5);
        $this->assertCredits(
            $learner,
            5 + config("test.add_{$level}_architect_credits"),
            5 + config("test.add_{$level}_study_credits"),
        );
    }

    public function test_the_exam_author_still_gets_the_author_bonus(): void
    {
        $someoneElse = $this->userWithCredits();
        $author = $this->userWithCredits();
        $learner = $this->userWithCredits();
        $examSet = Set::factory()->create(['user_id' => $author->id]);

        AwardCreditsForMastery::execute($learner, $examSet, Mastery::Proficient->value, Mastery::Mastered->value);

        $this->assertCredits($someoneElse, 5, 5);
        $this->assertCredits(
            $author,
            5 + config('test.award_the_architect_architect_credits') * 0.5,
            5 + config('test.award_the_architect_study_credits') * 0.5,
        );
    }

    private function userWithCredits(): User
    {
        $user = User::factory()->create();
        Credit::where('user_id', $user->id)->delete();
        $user->credit()->save(new Credit(['architect' => 5, 'study' => 5]));

        return $user->fresh();
    }

    private function assertCredits(User $user, float $architect, float $study): void
    {
        $credit = Credit::where('user_id', $user->id)->sole();

        $this->assertEqualsWithDelta($architect, $credit->architect, 0.001);
        $this->assertEqualsWithDelta($study, $credit->study, 0.001);
    }
}

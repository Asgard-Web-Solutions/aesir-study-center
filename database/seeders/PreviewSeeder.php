<?php

namespace Database\Seeders;

use App\Enums\Mastery;
use App\Enums\Visibility;
use App\Models\Answer;
use App\Models\Conversation;
use App\Models\Dialog;
use App\Models\ExamPractice;
use App\Models\Group;
use App\Models\Insight;
use App\Models\Lesson;
use App\Models\Product;
use App\Models\Question;
use App\Models\Set;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Test accounts and sample data for preview environments.
 *
 * Seeds only when TEST_USER_PASSWORD is set, and only into a database with no users.
 * Once the test accounts exist it never touches the database again, so anything
 * changed or deleted while testing stays that way.
 */
class PreviewSeeder extends Seeder
{
    public const ADMIN = 'delivered+admin@resend.dev';

    public const AUTHOR = 'delivered+author@resend.dev';

    public const LEARNER = 'delivered+learner@resend.dev';

    public const NEW_LEARNER = 'delivered+newbie@resend.dev';

    private const ACCOUNTS = [
        self::ADMIN => 'Preview Admin',
        self::AUTHOR => 'Preview Author Wilhelmina Featherstonehaugh',
        self::LEARNER => 'Preview Learner',
        self::NEW_LEARNER => 'Preview New Learner',
    ];

    public function run(): void
    {
        $password = (string) config('seeding.test_user_password');

        if ($password === '') {
            $this->command?->info('PreviewSeeder: TEST_USER_PASSWORD is not set, nothing seeded.');

            return;
        }

        if (User::whereIn('email', array_keys(self::ACCOUNTS))->exists()) {
            $this->command?->info('PreviewSeeder: test accounts already exist, leaving the database as it is.');

            return;
        }

        if (User::exists()) {
            $this->command?->info('PreviewSeeder: the database already has other users, nothing seeded.');

            return;
        }

        DB::transaction(fn () => $this->seed(Hash::make($password)));

        $this->command?->info('PreviewSeeder: test accounts and sample data created.');
    }

    private function seed(string $passwordHash): void
    {
        $users = $this->createUsers($passwordHash);
        $author = $users[self::AUTHOR];
        $learner = $users[self::LEARNER];
        $data = require __DIR__.'/data/preview-exams.php';

        $elements = $this->createSet($author, $data['elements'], 60);
        $capitals = $this->createSet($author, $data['capitals'], 50);
        $this->createSet($author, $data['kitchen'], 12);
        $notes = $this->createSet($learner, $data['notes'], 8);

        $this->createInsights($elements, $author);
        $this->createLearnerHistory($learner, $elements, $capitals, $notes);
        $this->createCredits($author, $learner, $elements, $capitals, $notes);

        // Hidden from the pricing page (no Stripe product); lets an admin try the "gift credits" screen.
        Product::forceCreate([
            'name' => 'Preview Gift Pack',
            'description' => 'Sample package for gifting credits on preview environments.',
            'price' => 0,
            'isActive' => 0,
            'architect_credits' => 2,
            'study_credits' => 5,
        ]);
    }

    /**
     * @return array<string, User> keyed by email
     */
    private function createUsers(string $passwordHash): array
    {
        $users = [];

        foreach (self::ACCOUNTS as $email => $name) {
            $joined = $email === self::NEW_LEARNER ? now() : now()->subDays(75);

            $users[$email] = User::forceCreate([
                'name' => $name,
                'email' => $email,
                'password' => $passwordHash,
                'email_verified_at' => $joined,
                'isAdmin' => $email === self::ADMIN ? 1 : 0,
                'showTutorial' => 1,
                'created_at' => $joined,
            ]);
        }

        return $users;
    }

    private function createSet(User $owner, array $data, int $daysAgo): Set
    {
        $created = now()->subDays($daysAgo);

        $set = Set::forceCreate([
            'name' => $data['name'],
            'description' => $data['description'],
            'user_id' => $owner->id,
            'visibility' => $data['public'] ? Visibility::isPublic->value : Visibility::isPrivate->value,
            'multi_lesson_exam' => isset($data['lessons']),
            'created_at' => $created,
        ]);

        $lessons = [];
        foreach ($data['lessons'] ?? [] as $name) {
            $lessons[$name] = Lesson::forceCreate(['set_id' => $set->id, 'name' => $name, 'created_at' => $created])->id;
        }

        foreach ($data['questions'] ?? [] as $question) {
            $this->createQuestion($set, $question['text'], $question['answers'], 0, $lessons[$question['lesson'] ?? ''] ?? null);
        }

        foreach ($data['groups'] ?? [] as $groupData) {
            $group = Group::forceCreate([
                'set_id' => $set->id,
                'name' => $groupData['name'],
                'question' => $groupData['question'],
                'lesson_id' => $lessons[$groupData['lesson'] ?? ''] ?? null,
                'created_at' => $created,
            ]);

            foreach ($groupData['pairs'] as $text => $answer) {
                $this->createQuestion($set, $text, [[$answer, true]], $group->id, $group->lesson_id);
            }
        }

        return $set;
    }

    private function createQuestion(Set $set, string $text, array $answers, int $groupId, ?int $lessonId): void
    {
        $question = Question::forceCreate([
            'set_id' => $set->id,
            'text' => $text,
            'group_id' => $groupId,
            'lesson_id' => $lessonId,
            'created_at' => $set->created_at,
        ]);

        foreach ($answers as [$answer, $correct]) {
            Answer::forceCreate(['question_id' => $question->id, 'text' => $answer, 'correct' => $correct]);
        }
    }

    /**
     * Hand-written insights and one chat, all on the first Elements question.
     */
    private function createInsights(Set $elements, User $author): void
    {
        $data = require __DIR__.'/data/preview-insights.php';
        $question = $elements->questions()->orderBy('id')->firstOrFail();

        foreach ($data['insights'] as $personality => $text) {
            Insight::forceCreate([
                'question_id' => $question->id,
                'user_id' => $author->id,
                'ai_generated' => $personality,
                'insight_text' => $text,
                'created_at' => now()->subDays(20),
            ]);
        }

        $learner = User::where('email', self::LEARNER)->firstOrFail();
        $insight = Insight::where('question_id', $question->id)->where('ai_generated', $data['chat_personality'])->firstOrFail();
        $started = now()->subDays(2);

        $conversation = Conversation::forceCreate([
            'insight_id' => $insight->id,
            'user_id' => $learner->id,
            'title' => 'New Conversation',
            'last_message_date' => $started->copy()->addMinutes(count($data['chat'])),
            'created_at' => $started,
        ]);

        foreach ($data['chat'] as $minute => [$fromLearner, $message]) {
            Dialog::forceCreate([
                'conversation_id' => $conversation->id,
                'personality_id' => $fromLearner ? 0 : $data['chat_personality'],
                'user_id' => $fromLearner ? $learner->id : null,
                'message' => $message,
                'created_at' => $started->copy()->addMinutes($minute),
            ]);
        }
    }

    private function createLearnerHistory(User $learner, Set $elements, Set $capitals, Set $notes): void
    {
        $mastered = (int) config('test.grade_mastered');
        $proficient = (int) config('test.grade_proficient');
        $familiar = (int) config('test.grade_familiar');
        $apprentice = (int) config('test.grade_apprentice');

        // Elements: a spread of levels. Capitals: everything Proficient or better.
        $this->createProgress($learner, $elements, [$mastered, $proficient, $proficient, $familiar, $familiar, $apprentice, $apprentice], [30 => 40, 14 => 60, 3 => 80]);
        $this->createProgress($learner, $capitals, [$mastered, $mastered, $proficient], [20 => 70, 7 => 90]);

        // Enrolled but never taken.
        $this->createProgress($learner, $notes, [0], []);

        // An exam stopped part way, resuming on the question that has insights and a chat.
        $ids = $elements->questions()->orderBy('id')->pluck('id');
        $order = $ids->slice(1, 9)->values();
        $order->splice(3, 0, [$ids->first()]);

        $this->createExamSession($learner, $elements, $order->all(), 3, 2, null, now()->subHours(3));

        // A flash card session in progress.
        $cards = $capitals->questions()->orderBy('id')->limit(12)->pluck('id');

        ExamPractice::forceCreate([
            'user_id' => $learner->id,
            'exam_id' => $capitals->id,
            'question_count' => $cards->count(),
            'question_index' => 2,
            'question_order' => $cards->toJson(),
            'created_at' => now()->subDay(),
        ]);
    }

    /**
     * Per-question scores, completed exams and the exam record that summarises them.
     *
     * @param  array<int, int>  $scores  repeated across the questions in order
     * @param  array<int, int>  $sessions  days ago => grade, oldest first
     */
    private function createProgress(User $learner, Set $set, array $scores, array $sessions): void
    {
        $questionIds = $set->questions()->orderBy('id')->pluck('id');
        $enrolled = now()->subDays(45);
        $rows = [];

        foreach ($questionIds as $index => $questionId) {
            $score = $scores[$index % count($scores)];
            $missed = $score > 0 && $score <= config('test.grade_apprentice');

            $rows[] = [
                'user_id' => $learner->id,
                'question_id' => $questionId,
                'set_id' => $set->id,
                'score' => $score,
                // Most are due now, so an exam can be started straight away.
                'next_at' => $score >= config('test.grade_mastered') ? now()->addDays(14) : now()->subDay(),
                'reviewFlagged' => $score > 0 && $index % 9 === 0,
                'last_incorrect_at' => $missed ? now()->subDays(3) : null,
                'incorrect_count' => $missed ? 1 : 0,
                'correct_count' => $missed || $score === 0 ? 0 : 2,
                'created_at' => $enrolled,
                'updated_at' => $enrolled,
            ];
        }

        DB::table('user_question')->insert($rows);

        foreach ($sessions as $daysAgo => $grade) {
            $this->createExamSession($learner, $set, $questionIds->take(10)->all(), 10, $grade / 10, $grade, now()->subDays($daysAgo));
        }

        $reached = fn (Mastery $level) => collect($rows)->where('score', '>=', config('test.grade_'.strtolower($level->name)))->count();
        $highest = collect(Mastery::cases())
            ->filter(fn (Mastery $level) => $level !== Mastery::Unskilled && $reached($level) === count($rows))
            ->max('value') ?? Mastery::Unskilled->value;

        DB::table('exam_records')->insert([
            'user_id' => $learner->id,
            'set_id' => $set->id,
            'times_taken' => count($sessions),
            'recent_average' => $sessions ? (int) round(array_sum($sessions) / count($sessions)) : 0,
            'mastery_apprentice_count' => $reached(Mastery::Apprentice),
            'mastery_familiar_count' => $reached(Mastery::Familiar),
            'mastery_proficient_count' => $reached(Mastery::Proficient),
            'mastery_mastered_count' => $reached(Mastery::Mastered),
            'highest_mastery' => $highest,
            'last_completed' => $sessions ? now()->subDays(array_key_last($sessions)) : null,
            'available_at' => $sessions ? now()->subDay() : null,
            'created_at' => $enrolled,
            'updated_at' => $enrolled,
        ]);
    }

    /**
     * @param  array<int, int>  $questionIds
     * @param  int|null  $grade  null leaves the exam in progress
     */
    private function createExamSession(User $learner, Set $set, array $questionIds, int $answered, int $correct, ?int $grade, CarbonInterface $when): void
    {
        DB::table('exam_sessions')->insert([
            'user_id' => $learner->id,
            'set_id' => $set->id,
            'question_count' => count($questionIds),
            'questions_array' => json_encode($questionIds),
            'current_question' => $answered,
            'correct_answers' => $correct,
            'incorrect_answers' => $answered - $correct,
            'grade' => $grade,
            'date_completed' => $grade === null ? null : $when->toDateString(),
            'created_at' => $when,
            'updated_at' => $when,
        ]);
    }

    private function createCredits(User $author, User $learner, Set $elements, Set $capitals, Set $notes): void
    {
        // user, days ago, title, reason, architect change, study change, set
        $history = [
            [$author, 70, "Keeper's Gift", 'Extra credits to help you build your exam library.', 3, 0, null],
            [$author, 60, 'Exam Created', 'Exam created and added to your account.', -1, 0, $elements],
            [$author, 50, 'Exam Created', 'Exam created and added to your account.', -1, 0, $capitals],
            [$author, 20, 'Author Mastery Bonus', 'Bonus credits for someone leveling up their mastery on an exam you authored!', 0.6, 0.6, $capitals],
            [$learner, 46, "Keeper's Gift", 'A welcome bonus from the Keeper for trying out the Academy, with enough words to wrap in the history table.', 0, 5, null],
            [$learner, 45, 'Exam Enrollment', 'This exam was added to your account.', 0, -1, $elements],
            [$learner, 45, 'Exam Enrollment', 'This exam was added to your account.', 0, -1, $capitals],
            [$learner, 8, 'Exam Created', 'Exam created and added to your account.', -1, 0, $notes],
            [$learner, 7, 'Profciency Bonus', 'Bonus credits for achieving proficient in an exam set.', 0.2, 0.5, $capitals],
        ];

        // Backdate the enrolment entries the user observer recorded.
        DB::table('credit_histories')->whereIn('user_id', [$author->id, $learner->id])
            ->update(['created_at' => now()->subDays(75), 'updated_at' => now()->subDays(75)]);

        foreach ($history as [$user, $daysAgo, $title, $reason, $architect, $study, $set]) {
            DB::table('credit_histories')->insert([
                'user_id' => $user->id,
                'title' => $title,
                'reason' => $reason,
                'architect_change' => $architect,
                'study_change' => $study,
                'set_id' => $set?->id,
                'created_at' => now()->subDays($daysAgo),
                'updated_at' => now()->subDays($daysAgo),
            ]);
        }

        foreach ([$author, $learner] as $user) {
            $user->credit->architect = $user->creditHistory()->sum('architect_change');
            $user->credit->study = $user->creditHistory()->sum('study_change');
            $user->credit->save();
        }
    }
}

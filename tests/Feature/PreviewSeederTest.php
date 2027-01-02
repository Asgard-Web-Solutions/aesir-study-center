<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PreviewSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PreviewSeederTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'seeder-test-only-value';

    private const TABLES = [
        'users', 'sets', 'lessons', 'groups', 'questions', 'answers', 'insights', 'conversations', 'dialogs',
        'user_question', 'exam_records', 'exam_sessions', 'exam_practices', 'credits', 'credit_histories', 'products',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config(['seeding.test_user_password' => self::PASSWORD]);
        Http::preventStrayRequests();
        Mail::fake();
    }

    public function test_nothing_is_seeded_without_a_password(): void
    {
        config(['seeding.test_user_password' => null]);

        $this->artisan('db:seed', ['--force' => true])
            ->expectsOutputToContain('TEST_USER_PASSWORD is not set')
            ->assertSuccessful();

        foreach (self::TABLES as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_nothing_is_seeded_when_other_users_exist(): void
    {
        User::factory()->create();

        $this->seed();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('sets', 0);
    }

    public function test_seeded_accounts_can_log_in_and_are_already_verified(): void
    {
        $this->seed();

        // A verified address means the accounts work whether or not the email_verification flag is on.
        foreach ([PreviewSeeder::ADMIN, PreviewSeeder::AUTHOR, PreviewSeeder::LEARNER, PreviewSeeder::NEW_LEARNER] as $email) {
            $this->post(route('login'), ['email' => $email, 'password' => self::PASSWORD])->assertRedirect('/profile/exams');
            $this->assertAuthenticatedAs(User::where('email', $email)->first());
            $this->assertTrue(auth()->user()->hasVerifiedEmail());
            auth()->logout();
        }

        $this->assertTrue((bool) User::where('email', PreviewSeeder::ADMIN)->value('isAdmin'));
        Mail::assertNothingSent();
    }

    public function test_seeding_again_creates_nothing_and_keeps_changes(): void
    {
        $this->seed();
        $counts = $this->tableCounts();

        $learner = User::where('email', PreviewSeeder::LEARNER)->first();
        $learner->forceFill(['name' => 'Renamed', 'password' => Hash::make('changed-by-tester')])->save();
        DB::table('exam_practices')->delete();

        $this->seed();

        $this->assertSame(array_merge($counts, ['exam_practices' => 0]), $this->tableCounts());
        $this->assertSame('Renamed', $learner->fresh()->name);
        $this->assertTrue(Hash::check('changed-by-tester', $learner->fresh()->password));
    }

    public function test_the_learner_has_history_and_the_main_screens_load(): void
    {
        $this->seed();
        $learner = User::where('email', PreviewSeeder::LEARNER)->first();
        $elements = DB::table('sets')->where('name', 'Elements and Their Symbols')->value('id');
        $capitals = DB::table('sets')->where('name', 'World Capitals')->value('id');

        // Public exams must meet the app's own minimum, or saving their settings would unpublish them.
        foreach ([$elements, $capitals] as $set) {
            $this->assertGreaterThanOrEqual(config('test.min_public_questions'), DB::table('questions')->where('set_id', $set)->count());
        }

        $this->actingAs($learner);

        $this->get(route('profile.exams'))->assertOk()->assertSee('World Capitals')->assertSee('My Study Notes');
        $this->get(route('profile.view', $learner))->assertOk()->assertSee('Elements and Their Symbols');
        $this->get(route('exam.view', $elements))->assertOk();
        $this->get(route('exam-session.summary', $capitals))->assertOk();
        $this->get(route('practice.review', $capitals))->assertOk();
        $this->get(route('exam-session.configure', $capitals))->assertOk();

        $this->get(route('exam-session.test', $elements))->assertOk()->assertSee('universal solvent');
    }

    public function test_the_new_learner_has_an_empty_library(): void
    {
        $this->seed();

        $this->actingAs(User::where('email', PreviewSeeder::NEW_LEARNER)->first())
            ->get(route('profile.exams'))
            ->assertOk()
            ->assertSee('You have not taken a test yet');
    }

    public function test_instructor_insights_and_chat_show_on_the_answer_screen(): void
    {
        $this->seed();
        $learner = User::where('email', PreviewSeeder::LEARNER)->first();
        $elements = DB::table('sets')->where('name', 'Elements and Their Symbols')->value('id');
        $session = DB::table('exam_sessions')->where('set_id', $elements)->whereNull('date_completed')->first();
        $questionId = json_decode($session->questions_array)[$session->current_question];
        $answers = DB::table('answers')->where('question_id', $questionId)->get();

        $this->actingAs($learner)
            ->post(route('exam-session.answer', $elements), [
                'question' => $questionId,
                'order' => $answers->pluck('id')->toJson(),
                'answer' => $answers->where('correct', 1)->mapWithKeys(fn ($answer) => [$answer->id => 'on'])->all(),
            ])
            ->assertOk()
            ->assertSee('Correct')
            ->assertSee('Two facts carry this question.')
            ->assertSee('Your salad has been teaching you chemistry all along.');
    }

    /**
     * @return array<string, int>
     */
    private function tableCounts(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
    }
}

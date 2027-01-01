<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurgeSpamUsersTest extends TestCase
{
    private function spam(array $attributes = []): User
    {
        return User::factory()->unverified()->create(array_merge(['created_at' => now()->subDays(40)], $attributes));
    }

    private function purge(array $options = ['--force' => true]): void
    {
        $this->artisan('app:purge-spam-users', $options)->assertExitCode(0);
    }

    public function test_spam_user_and_their_data_are_deleted(): void
    {
        $spam = $this->spam();
        $set = $this->CreateSet();
        DB::table('user_question')->insert(['user_id' => $spam->id, 'set_id' => $set->id, 'question_id' => 1, 'score' => 0, 'next_at' => now()]);
        DB::table('password_reset_tokens')->insert(['email' => $spam->email, 'token' => 'x']);
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $spam->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('features')->insert(['name' => 'captcha', 'scope' => User::class.'|'.$spam->id, 'value' => 'true']);

        $this->purge();

        $this->assertDatabaseMissing('users', ['id' => $spam->id]);
        $this->assertDatabaseMissing('credits', ['user_id' => $spam->id]);
        $this->assertDatabaseMissing('credit_histories', ['user_id' => $spam->id]);
        $this->assertDatabaseMissing('user_question', ['user_id' => $spam->id]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $spam->email]);
        $this->assertDatabaseMissing('sessions', ['id' => 's1']);
        $this->assertDatabaseMissing('features', ['name' => 'captcha']);
    }

    public function test_test_question_rows_of_deleted_users_tests_are_removed(): void
    {
        $spam = $this->spam();
        $keeper = $this->CreateUser();
        $mine = DB::table('tests')->insertGetId(['user_id' => $spam->id, 'set_id' => 1, 'result' => 1, 'num_questions' => 1]);
        $theirs = DB::table('tests')->insertGetId(['user_id' => $keeper->id, 'set_id' => 1, 'result' => 1, 'num_questions' => 1]);
        DB::table('test_question')->insert([['test_id' => $mine, 'question_id' => 1, 'result' => 1], ['test_id' => $theirs, 'question_id' => 1, 'result' => 1]]);

        $this->purge();

        $this->assertDatabaseMissing('test_question', ['test_id' => $mine]);
        $this->assertDatabaseHas('test_question', ['test_id' => $theirs]);
    }

    public function test_verified_user_is_kept(): void
    {
        $user = $this->spam(['email_verified_at' => now()->subDays(50)]);
        $this->purge();
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_user_with_exam_session_is_kept(): void
    {
        $user = $this->spam();
        $this->StartExamSession($user, $this->CreateSet());
        $this->purge();
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_user_with_subscription_is_kept(): void
    {
        $user = $this->spam();
        DB::table('subscriptions')->insert(['user_id' => $user->id, 'type' => 'default', 'stripe_id' => 'sub_1', 'stripe_status' => 'active']);
        $this->purge();
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_recent_user_is_kept(): void
    {
        $user = $this->spam(['created_at' => now()->subDays(10)]);
        $this->purge();
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_admin_is_kept(): void
    {
        $admin = $this->spam(['isAdmin' => 1]);
        $this->purge();
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_user_who_authored_a_set_is_skipped_and_reported(): void
    {
        $author = $this->spam();
        $this->CreateSet(['user_id' => $author->id]);
        $other = $this->spam();

        $this->artisan('app:purge-spam-users', ['--force' => true])
            ->expectsOutputToContain("user {$author->id}: sets")
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', ['id' => $author->id]);
        $this->assertDatabaseHas('sets', ['user_id' => $author->id]);
        $this->assertDatabaseMissing('users', ['id' => $other->id]);
    }

    public function test_user_with_an_order_is_skipped(): void
    {
        $user = $this->spam();
        DB::table('orders')->insert(['user_id' => $user->id, 'product_id' => 1, 'status' => 'paid', 'stripe_session' => 's']);
        $this->purge();
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_dry_run_deletes_nothing_and_prints_count(): void
    {
        $spam = $this->spam();
        $this->artisan('app:purge-spam-users', ['--dry-run' => true])
            ->expectsOutputToContain('Would delete: 1')
            ->assertExitCode(0);
        $this->assertDatabaseHas('users', ['id' => $spam->id]);
    }

    public function test_without_force_declined_confirmation_deletes_nothing(): void
    {
        $spam = $this->spam();
        $this->artisan('app:purge-spam-users')->expectsConfirmation('Permanently delete 1 users?', 'no')->assertExitCode(1);
        $this->assertDatabaseHas('users', ['id' => $spam->id]);
    }
}

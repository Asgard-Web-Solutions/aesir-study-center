<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes abandoned spam registrations (PRD #390, issue #396).
 *
 * A user is spam only when ALL of these hold: email never verified, no exam
 * sessions, no subscriptions, account older than 30 days, and not an admin.
 * Spam-rule users that own content other people may rely on (sets, insights)
 * or financial records (orders) are skipped and reported, never deleted.
 */
class PurgeSpamUsers extends Command
{
    protected $signature = 'app:purge-spam-users {--dry-run : Report what would be deleted, delete nothing} {--force : Delete without the confirmation prompt} {--days=30 : Minimum account age in days}';

    protected $description = 'Delete unverified, inactive, non-admin users older than 30 days (and their own data).';

    public function handle(): int
    {
        $cutoff = now()->subDays((int) $this->option('days'));

        $candidates = User::query()
            ->whereNull('email_verified_at')
            ->where('created_at', '<', $cutoff)
            ->where(fn ($q) => $q->whereNull('isAdmin')->orWhere('isAdmin', 0))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('exam_sessions')->whereColumn('exam_sessions.user_id', 'users.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('subscriptions')->whereColumn('subscriptions.user_id', 'users.id'))
            ->orderBy('id')
            ->get(['id', 'email', 'created_at']);

        $blocked = [];
        foreach ($candidates as $user) {
            $reasons = [];
            foreach (['sets' => 'sets', 'insights' => 'insights', 'orders' => 'orders'] as $table => $label) {
                if (DB::table($table)->where('user_id', $user->id)->exists()) {
                    $reasons[] = $label;
                }
            }
            if ($reasons) {
                $blocked[$user->id] = $reasons;
            }
        }

        $deletable = $candidates->reject(fn ($u) => isset($blocked[$u->id]))->values();

        $this->info("Spam candidates: {$candidates->count()}");
        $this->info("Skipped (own sets, insights or orders): ".count($blocked));
        foreach ($blocked as $id => $reasons) {
            $this->line("  user {$id}: ".implode(', ', $reasons));
        }
        $this->info("Would delete: {$deletable->count()}");

        foreach ($deletable->take(5) as $user) {
            $this->line("  sample id {$user->id}, created {$user->created_at}");
        }

        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing was deleted.');

            return self::SUCCESS;
        }

        if ($deletable->isEmpty()) {
            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Permanently delete {$deletable->count()} users?")) {
            $this->warn('Aborted.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($deletable) {
            foreach ($deletable->chunk(500) as $chunk) {
                $this->deleteUsers($chunk->pluck('id')->all(), $chunk->pluck('email')->all());
            }
        });

        $this->info("Deleted {$deletable->count()} users.");

        return self::SUCCESS;
    }

    /**
     * Every table referencing users, handled explicitly (several have no FK):
     * dialogs, conversations, credit_histories, credits, tests, user_question,
     * test_question (via tests), exam_practices, exam_records (FK cascade, also done here incl. soft
     * deleted rows), sessions, password_reset_tokens (by email), Pennant
     * features (by scope) and per-user Pulse rows. exam_sessions, subscriptions,
     * sets, insights and orders are guaranteed empty for these users.
     */
    private function deleteUsers(array $ids, array $emails): void
    {
        $conversationIds = DB::table('conversations')->whereIn('user_id', $ids)->pluck('id')->all();
        DB::table('dialogs')->where(fn ($q) => $q->whereIn('user_id', $ids)->orWhereIn('conversation_id', $conversationIds))->delete();
        DB::table('conversations')->whereIn('id', $conversationIds)->delete();

        // test_question has no user_id or FK: it is keyed by the tests being deleted.
        $testIds = DB::table('tests')->whereIn('user_id', $ids)->pluck('id')->all();
        DB::table('test_question')->whereIn('test_id', $testIds)->delete();

        foreach (['credit_histories', 'credits', 'tests', 'user_question', 'exam_practices', 'exam_records'] as $table) {
            DB::table($table)->whereIn('user_id', $ids)->delete();
        }

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->whereIn('user_id', $ids)->delete();
        }
        if (Schema::hasTable('password_reset_tokens')) {
            DB::table('password_reset_tokens')->whereIn('email', $emails)->delete();
        }
        if (Schema::hasTable('features')) {
            DB::table('features')->whereIn('scope', array_map(fn ($id) => User::class.'|'.$id, $ids))->delete();
        }
        foreach (['pulse_entries', 'pulse_aggregates', 'pulse_values'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->whereIn('type', ['user_request', 'user_job'])->whereIn('key', array_map('strval', $ids))->delete();
            }
        }

        DB::table('users')->whereIn('id', $ids)->delete();
    }
}

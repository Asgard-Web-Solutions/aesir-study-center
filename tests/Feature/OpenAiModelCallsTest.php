<?php

namespace Tests\Feature;

use App\Actions\MasteryInsights\HaveInsightDialogWithAI;
use App\Actions\MasteryInsights\RequestNewInsightFromAI;
use App\Actions\MasteryInsights\StartInsightDialogWithAI;
use App\Jobs\SendConversationToInstructor;
use App\Models\Conversation;
use App\Models\Dialog;
use App\Models\Insight;
use App\Models\Set;
use GuzzleHttp\Psr7\Response;
use OpenAI\Laravel\Facades\OpenAI;
use OpenAI\Resources\Chat;
use OpenAI\Responses\Chat\CreateResponse;
use OpenAI\Exceptions\ErrorException;
use OpenAI\Exceptions\RateLimitException;
use Tests\TestCase;

class OpenAiModelCallsTest extends TestCase
{
    private function fakeReply(string $content = 'Hello from the model'): CreateResponse
    {
        return CreateResponse::fake([
            'choices' => [['message' => ['role' => 'assistant', 'content' => $content]]],
        ]);
    }

    private function conversation(): Conversation
    {
        $user = $this->CreateUserAndAuthenticate();
        $question = $this->CreateQuestion(['set_id' => Set::factory()->create()->id]);

        $insight = new Insight;
        $insight->question_id = $question->id;
        $insight->user_id = $user->id;
        $insight->insight_text = 'Some insight';
        $insight->ai_generated = 1;
        $insight->save();

        return Conversation::create(['insight_id' => $insight->id, 'user_id' => $user->id, 'title' => 't']);
    }

    private function assertRequestUsedModel(string $model): void
    {
        OpenAI::assertSent(Chat::class, fn (string $method, array $parameters) => $parameters['model'] === $model);
    }

    public function test_model_none_returns_fake_response_without_calling_openai(): void
    {
        config(['personalities.model' => 'none']);
        $question = $this->conversation()->insight->question;
        OpenAI::fake([]);

        $result = RequestNewInsightFromAI::execute($question, 1);

        $this->assertTrue($result['success']);
        $this->assertSame('This is a fake response that would be delivered from AI.', $result['data']);
        OpenAI::assertNothingSent();
    }

    public function test_request_new_insight_uses_configured_model_and_returns_content(): void
    {
        config(['personalities.model' => 'test-model-a']);
        $conversation = $this->conversation();
        OpenAI::fake([$this->fakeReply('New insight text')]);

        $result = RequestNewInsightFromAI::execute($conversation->insight->question, 1);

        $this->assertTrue($result['success']);
        $this->assertSame('New insight text', $result['data']);
        $this->assertRequestUsedModel('test-model-a');
    }

    public function test_start_dialog_uses_configured_model_and_returns_content(): void
    {
        config(['personalities.model' => 'test-model-b']);
        $conversation = $this->conversation();
        OpenAI::fake([$this->fakeReply('Welcome, Acolyte')]);

        $result = StartInsightDialogWithAI::execute($conversation);

        $this->assertTrue($result['success']);
        $this->assertSame('Welcome, Acolyte', $result['data']);
        $this->assertRequestUsedModel('test-model-b');
    }

    public function test_have_dialog_uses_configured_model_and_returns_content(): void
    {
        config(['personalities.model' => 'test-model-c']);
        $conversation = $this->conversation();
        Dialog::create(['conversation_id' => $conversation->id, 'user_id' => $conversation->user_id, 'message' => 'Why?']);
        OpenAI::fake([$this->fakeReply('Because.')]);

        $result = HaveInsightDialogWithAI::execute($conversation->fresh());

        $this->assertTrue($result['success']);
        $this->assertSame('Because.', $result['data']);
        $this->assertRequestUsedModel('test-model-c');
    }

    public function test_instructor_job_uses_configured_model_and_stores_reply(): void
    {
        config(['personalities.model' => 'test-model-d']);
        $conversation = $this->conversation();
        OpenAI::fake([$this->fakeReply('Instructor reply')]);

        (new SendConversationToInstructor($conversation, $conversation->user_id))->handle();

        $this->assertDatabaseHas('dialogs', [
            'conversation_id' => $conversation->id,
            'message' => 'Instructor reply',
        ]);
        $this->assertRequestUsedModel('test-model-d');
    }

    public function test_api_and_rate_limit_errors_give_friendly_message(): void
    {
        config(['personalities.model' => 'test-model-e']);
        $question = $this->conversation()->insight->question;

        foreach ([
            new ErrorException(['message' => 'boom', 'type' => 'server_error', 'code' => null], new Response(500)),
            new RateLimitException(new Response(429)),
        ] as $exception) {
            OpenAI::fake([$exception]);

            $result = RequestNewInsightFromAI::execute($question, 1);

            $this->assertFalse($result['success']);
            $this->assertSame('There was an issue with the OpenAI API. Please try again later.', $result['error']);
        }
    }

    public function test_instructor_job_is_queued_with_flex_safe_settings(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $conversation = $this->conversation();
        $dialog = Dialog::create(['conversation_id' => $conversation->id, 'personality_id' => 0, 'user_id' => $conversation->user_id, 'message' => 'Hi']);

        SendConversationToInstructor::dispatch($conversation, $conversation->user_id, $dialog->id);

        \Illuminate\Support\Facades\Queue::assertPushed(SendConversationToInstructor::class, function ($job) use ($dialog) {
            return $job->triggerDialogId === $dialog->id && $job->timeout < 90 && $job->tries > 1;
        });
    }

    private function userMessage(Conversation $conversation, string $text = 'Hi'): Dialog
    {
        return Dialog::create(['conversation_id' => $conversation->id, 'personality_id' => 0, 'user_id' => $conversation->user_id, 'message' => $text]);
    }

    private function repliesTo(Dialog $message)
    {
        return Dialog::where('in_reply_to_dialog_id', $message->id);
    }

    public function test_duplicate_delivery_stores_only_one_reply(): void
    {
        config(['personalities.model' => 'test-model-f']);
        $conversation = $this->conversation();
        $dialog = $this->userMessage($conversation);
        OpenAI::fake([$this->fakeReply('Only once'), $this->fakeReply('Second')]);

        (new SendConversationToInstructor($conversation, $conversation->user_id, $dialog->id))->handle();
        (new SendConversationToInstructor($conversation, $conversation->user_id, $dialog->id))->handle();

        $this->assertSame(1, $this->repliesTo($dialog)->count());
        $this->assertSame('Only once', $this->repliesTo($dialog)->first()->message);
    }

    public function test_reply_to_first_message_arriving_late_does_not_block_second_message(): void
    {
        config(['personalities.model' => 'test-model-g']);
        $conversation = $this->conversation();
        $msg1 = $this->userMessage($conversation, 'one');
        $msg2 = $this->userMessage($conversation, 'two');
        OpenAI::fake([$this->fakeReply('reply one'), $this->fakeReply('reply two')]);

        // msg1's reply lands after msg2 was sent.
        (new SendConversationToInstructor($conversation, $conversation->user_id, $msg1->id))->handle();
        (new SendConversationToInstructor($conversation, $conversation->user_id, $msg2->id))->handle();

        $this->assertSame('reply one', $this->repliesTo($msg1)->first()->message);
        $this->assertSame('reply two', $this->repliesTo($msg2)->first()->message);
    }

    public function test_duplicate_delivery_while_lock_is_held_is_dropped(): void
    {
        config(['personalities.model' => 'test-model-h']);
        $conversation = $this->conversation();
        $dialog = $this->userMessage($conversation);
        OpenAI::fake([$this->fakeReply('should not be used')]);

        $job = new SendConversationToInstructor($conversation, $conversation->user_id, $dialog->id);
        $middleware = $job->middleware()[0];
        $lock = \Illuminate\Support\Facades\Cache::lock($middleware->getLockKey($job), 65);
        $this->assertTrue($lock->get());

        dispatch_sync($job);

        OpenAI::assertNothingSent();
        $this->assertSame(0, $this->repliesTo($dialog)->count());
        $lock->release();

        dispatch_sync($job);
        $this->assertSame(1, $this->repliesTo($dialog)->count());
    }

    public function test_lock_is_not_released_back_to_queue_and_expires_just_after_timeout(): void
    {
        $conversation = $this->conversation();
        $job = new SendConversationToInstructor($conversation, $conversation->user_id, 1);
        $middleware = $job->middleware()[0];

        $this->assertNull($middleware->releaseAfter);
        $this->assertGreaterThan($job->timeout, $middleware->expiresAfter);
        $this->assertLessThan(90, $middleware->expiresAfter);
    }

    public function test_failed_after_a_successful_reply_writes_nothing(): void
    {
        config(['personalities.model' => 'test-model-i']);
        $conversation = $this->conversation();
        $dialog = $this->userMessage($conversation);
        OpenAI::fake([$this->fakeReply('Good')]);
        $job = new SendConversationToInstructor($conversation, $conversation->user_id, $dialog->id);

        $job->handle();
        $job->failed(new \RuntimeException('late'));

        $this->assertSame(1, $this->repliesTo($dialog)->count());
        $this->assertSame('Good', $this->repliesTo($dialog)->first()->message);
    }

    public function test_transient_openai_error_is_rethrown_and_final_failure_posts_one_error(): void
    {
        config(['personalities.model' => 'test-model-j']);
        $conversation = $this->conversation();
        $dialog = $this->userMessage($conversation);
        OpenAI::fake([new RateLimitException(new Response(429))]);
        $job = new SendConversationToInstructor($conversation, $conversation->user_id, $dialog->id);

        try {
            $job->handle();
            $this->fail('Transient error should propagate so the queue retries.');
        } catch (RateLimitException $e) {
            $this->assertSame(0, $this->repliesTo($dialog)->count());
        }

        $job->failed(new RateLimitException(new Response(429)));
        $job->failed(new RateLimitException(new Response(429)));

        $this->assertSame(1, $this->repliesTo($dialog)->count());
        $this->assertSame('There was an issue with the OpenAI API. Please try again later.', $this->repliesTo($dialog)->first()->message);
    }

    public function test_chat_only_polls_while_a_user_message_is_pending(): void
    {
        $conversation = $this->conversation();
        $insight = $conversation->insight;
        $personality = ['name' => 'X', 'avatarUrl' => ''];

        $dialog = $this->userMessage($conversation);
        \Livewire\Livewire::test(\App\Livewire\QuestionInsightsConversation::class, ['personality' => $personality, 'insight' => $insight])
            ->assertSeeHtml('wire:poll');

        Dialog::create(['conversation_id' => $conversation->id, 'personality_id' => 0, 'in_reply_to_dialog_id' => $dialog->id, 'message' => 'error']);
        \Livewire\Livewire::test(\App\Livewire\QuestionInsightsConversation::class, ['personality' => $personality, 'insight' => $insight])
            ->assertDontSeeHtml('wire:poll');
    }
}

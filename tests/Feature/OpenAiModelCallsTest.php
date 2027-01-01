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

    public function test_duplicate_delivery_stores_only_one_reply(): void
    {
        config(['personalities.model' => 'test-model-f']);
        $conversation = $this->conversation();
        $dialog = Dialog::create(['conversation_id' => $conversation->id, 'personality_id' => 0, 'user_id' => $conversation->user_id, 'message' => 'Hi']);
        OpenAI::fake([$this->fakeReply('Only once'), $this->fakeReply('Second')]);

        (new SendConversationToInstructor($conversation, $conversation->user_id, $dialog->id))->handle();
        (new SendConversationToInstructor($conversation, $conversation->user_id, $dialog->id))->handle();

        $this->assertSame(1, Dialog::where('conversation_id', $conversation->id)->where('message', 'Only once')->count());
        $this->assertSame(2, Dialog::where('conversation_id', $conversation->id)->count());
    }

    public function test_failed_job_leaves_an_error_reply_once(): void
    {
        $conversation = $this->conversation();
        $dialog = Dialog::create(['conversation_id' => $conversation->id, 'personality_id' => 0, 'user_id' => $conversation->user_id, 'message' => 'Hi']);
        $job = new SendConversationToInstructor($conversation, $conversation->user_id, $dialog->id);

        $job->failed(new \RuntimeException('boom'));
        $job->failed(new \RuntimeException('boom'));

        $this->assertSame(2, Dialog::where('conversation_id', $conversation->id)->count());
        $this->assertDatabaseHas('dialogs', ['conversation_id' => $conversation->id, 'personality_id' => 0, 'user_id' => null]);
    }
}

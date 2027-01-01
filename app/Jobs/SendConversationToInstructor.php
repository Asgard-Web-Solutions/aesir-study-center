<?php

namespace App\Jobs;

use App\Actions\MasteryInsights\FormatAnswersForAI;
use App\Actions\MasteryInsights\GenerateFakeAIResponse;
use App\Actions\MasteryInsights\GetAIPersonality;
use App\Models\Conversation;
use App\Models\Dialog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;
use App\Models\User;
use Carbon\Carbon;
use OpenAI\Laravel\Facades\OpenAI;



class SendConversationToInstructor implements ShouldQueue
{
    use Queueable;

    public ?User $user = null;

    // Cloud Flex queues cut jobs off at 90s and deliver at least once.
    public int $timeout = 60;

    public int $tries = 3;

    public function backoff(): array
    {
        return [10, 30];
    }

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Conversation $conversation,
        $userid,
        public ?int $triggerDialogId = null,
    )
    {
        $this->user = User::find($userid);
    }

    /**
     * One run per user message at a time, so a duplicate delivery waits
     * for (and then sees) the first run's reply.
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('instructor-reply-' . $this->conversation->id . '-' . ($this->triggerDialogId ?? 'x')))
                ->dontRelease()
                ->expireAfter(65),
        ];
    }

    /**
     * A reply (success or error) is a dialog that answers this exact message.
     */
    private function alreadyReplied(): bool
    {
        if ($this->triggerDialogId === null) {
            return false;
        }

        return Dialog::where('conversation_id', $this->conversation->id)
            ->where('in_reply_to_dialog_id', $this->triggerDialogId)
            ->exists();
    }

    /**
     * Called when retries are exhausted: leave an error reply, not a dangling spinner.
     */
    public function failed(?Throwable $exception): void
    {
        if ($this->alreadyReplied()) {
            return;
        }

        Dialog::create([
            'conversation_id' => $this->conversation->id,
            'personality_id' => 0,
            'in_reply_to_dialog_id' => $this->triggerDialogId,
            'message' => 'There was an issue with the OpenAI API. Please try again later.',
        ]);
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if ($this->alreadyReplied()) {
            return;
        }

        $personality = GetAIPersonality::execute($this->conversation->insight->ai_generated);
        $question = $this->conversation->insight->question;
        $answers = FormatAnswersForAI::execute($question);
        $dialogMessages = array();
        $users[$this->user->id] = $this->user->name;

        foreach ($this->conversation->dialogs as $dialog) {

            if ($dialog->user_id && !isset($users[$dialog->user_id])) {
                $thisUser = User::find($dialog->user_id)->first();
                $users[$thisUser->id] = $thisUser->name;
            }

            if ($dialog->user_id) {
                $dialogMessages[] = [
                    'role' => 'user',
                    'content' => 'User: ' . $users[$dialog->user_id] . '\nMessage: ' . $dialog->message,
                ];
            } else {
                $dialogMessages[] = [
                    'role' => 'assistant',
                    'content' => $dialog->message,
                ];
            }
        }

        $systemMessages = [
            [
                'role' => 'system',
                'content' =>
                    config('personalities.task_have_dialog') . '\n' .
                    config('personalities.context') . '\n' .
                    config('personalities.format_have_dialog') . '\n' .
                    $personality['persona'] . '\n' .
                    $personality['tone'] . '\n'
            ],
            [
                'role' => 'user',
                'content' =>
                    'Exam: ' . $question->set->name .
                    '\nExam Description: ' . $question->set->description
            ],
            [
                'role' => 'assistant',
                'content' => 'This is the Insight that you gave for the question at hand which should include the question and some of the answers:\n\n' . $this->conversation->insight->insight_text,
            ],
        ];

        $messages = array_merge($systemMessages, $dialogMessages);

        $response = $this->ContactAI($messages, true);

        if ($this->alreadyReplied()) {
            return;
        }

        if ($response['success']) {
            $dialog = Dialog::create([
                'conversation_id' => $this->conversation->id,
                'personality_id' => $this->conversation->insight->ai_generated,
                'in_reply_to_dialog_id' => $this->triggerDialogId,
                'message' => $response['data'],
            ]);

            $this->conversation->last_message_date = Carbon::now();
            $this->conversation->save();
        } else {
            $dialog = Dialog::create([
                'conversation_id' => $this->conversation->id,
                'personality_id' => 0,
                'in_reply_to_dialog_id' => $this->triggerDialogId,
                'message' => $response['error'] . $response['details'],
            ]);

            $this->conversation->last_message_date = Carbon::now();
            $this->conversation->save();
        }
    }

    public function ContactAI($messages, bool $rethrowTransient = false) {
        try {
            if (config('personalities.model') == 'none') {
                return GenerateFakeAIResponse::execute();
            }

            $result = OpenAI::chat()->create([
                'model' => config('personalities.model'),
                'messages' => $messages,
            ]);

            return [
                'success' => true,
                'data' => $result->choices[0]->message->content,
            ];
        } catch (\OpenAI\Exceptions\RateLimitException|\OpenAI\Exceptions\ServerException|\OpenAI\Exceptions\TransporterException $e) {
            if ($rethrowTransient) {
                // Let the queue retry (tries/backoff); failed() posts the error at the end.
                throw $e;
            }
            logger()->error('OpenAI API Error: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'There was an issue with the OpenAI API. Please try again later.',
                'details' => $e->getMessage(),
            ];
        } catch (\OpenAI\Exceptions\ErrorException|\OpenAI\Exceptions\RateLimitException|\OpenAI\Exceptions\ServerException $e) {
            logger()->error('OpenAI API Error: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'There was an issue with the OpenAI API. Please try again later.',
                'details' => $e->getMessage(),
            ];
        } catch (\Exception $e) {
            logger()->error('General Error: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'An unexpected error occurred.',
                'details' => $e->getMessage(),
            ];
        }
    }
}

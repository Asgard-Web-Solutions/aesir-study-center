<?php

namespace Tests;

use App\Models\Question;
use App\Models\Set;
use App\Models\User;
use Carbon\Carbon;
use DB;

trait StartExamSession
{
    public function StartExamSession(User $user, Set $exam)
    {
        $record = DB::table('exam_records')->where('set_id', $exam->id)->where('user_id', $user->id)->first();
        if (! $record) {
            DB::table('exam_records')->insert([
                'set_id' => $exam->id,
                'user_id' => $user->id,
            ]);
        }

        // Question ids are not 1..10 on engines whose auto-increment survives
        // transaction rollbacks (MySQL), so map the order onto this set's real ids.
        $setQuestionIds = Question::where('set_id', $exam->id)->orderBy('id')->pluck('id')->all();
        $questionsArray = array_map(fn ($position) => $setQuestionIds[$position - 1], [7, 4, 2, 5, 1]);

        DB::table('exam_sessions')->insert([
            'user_id' => $user->id,
            'set_id' => $exam->id,
            'question_count' => 5,
            'questions_array' => json_encode($questionsArray),
            'current_question' => 0,
            'correct_answers' => 0,
            'incorrect_answers' => 0,
        ]);

        $session = DB::table('exam_sessions')->where('user_id', $user->id)->where('set_id', $exam->id)->where('date_completed', null)->first();

        $questions = Question::where('set_id', $exam->id)->get();
        foreach ($questions as $question) {
            DB::table('user_question')->insert([
                'user_id' => $user->id,
                'set_id' => $exam->id,
                'question_id' => $question->id,
                'score' => 2,
                'next_at' => Carbon::now(),
            ]);
        }

        return $session;
    }
}

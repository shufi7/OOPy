<?php

namespace App\Http\Controllers\Learning;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quiz\StartQuizRequest;
use App\Http\Requests\Quiz\SubmitQuizRequest;
use App\Models\QuizAttempt;
use App\Services\Learning\ChapterQuizScoring;
use App\Services\Learning\ChapterQuizService;
use App\Services\Learning\QuizGradingService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuizController extends Controller
{
    public function __construct(private ChapterQuizService $quizzes, private QuizGradingService $grading) {}

    public function start(StartQuizRequest $request, string $slug): JsonResponse
    {
        return $this->respond(function () use ($request, $slug) {
            $quiz = $this->quizzes->quiz($slug);
            $attempt = $this->quizzes->start($quiz, $request->user());

            return [
                'attempt_id' => $attempt->id,
                'submit_url' => route('quiz.submit', [$slug, $attempt->id]),
                'questions' => $this->quizzes->publicQuestions($quiz, $request->user(), $attempt),
                'scoring' => ChapterQuizScoring::summary($this->quizzes->attemptQuestions($quiz, $attempt)->count()),
            ];
        });
    }

    public function submit(SubmitQuizRequest $request, string $slug, QuizAttempt $attempt): JsonResponse
    {
        return $this->respond(fn () => $this->grading->submit(
            $this->quizzes->quiz($slug),
            $attempt,
            $request->user(),
            $request->validated('answers')
        ));
    }

    public function progress(Request $request, string $slug): JsonResponse
    {
        return $this->respond(fn () => $this->quizzes->progress($this->quizzes->quiz($slug), $request->user()));
    }

    private function respond(callable $operation): JsonResponse
    {
        try {
            return response()->json($operation())->header('Cache-Control', 'no-store, private');
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['message' => 'Penyimpanan kuis sedang tidak tersedia. Jawaban belum dikonfirmasi tersimpan; silakan coba lagi.'], 503);
        }
    }
}

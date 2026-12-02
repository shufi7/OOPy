<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Question extends LearningModel
{
    public const TYPES = ['multiple_choice', 'code_fill', 'essay'];

    protected $fillable = [
        'quiz_id',
        'question_type',
        'question_text',
        'code_snippet',
        'options',
        'correct_answer',
        'explanation',
        'question_order',
        'publication_status',
        'display_order',
        'revision_of_id',
        'essay_rubric'
    ];

    protected $attributes = ['publication_status' => 'published'];

    protected function casts(): array
    {
        return [
            'quiz_id' => 'integer',
            'options' => 'array',
            'correct_answer' => 'string',
            'question_order' => 'integer',
            'display_order' => 'integer',
            'revision_of_id' => 'integer'
        ];
    }

    protected function validationRules(): array
    {
        $multipleChoice = $this->question_type === 'multiple_choice';

        return [
            'quiz_id' => ['required', 'integer', $this->existsIn('quizzes')],
            'question_type' => ['required', Rule::in(self::TYPES)],
            'question_text' => ['required', 'string'],
            'code_snippet' => ['nullable', 'string', Rule::requiredIf($this->question_type === 'code_fill')],
            'options' => ['nullable', 'array', Rule::requiredIf($multipleChoice)],
            'options.*' => ['required', 'string'],
            'correct_answer' => ['nullable', 'string', Rule::requiredIf($this->question_type !== 'essay')],
            'explanation' => ['nullable', 'string'],
            'question_order' => ['required', 'integer', 'min:1'],
            'publication_status' => ['required', Rule::in(['draft', 'published', 'archived'])],
            'display_order' => ['nullable', 'integer', 'min:1'],
            'revision_of_id' => ['nullable', 'integer', $this->existsIn('questions')],
            'essay_rubric' => ['nullable', 'string'],
        ];
    }

    protected function validateRelationships(): void
    {
        if ($this->question_type === 'multiple_choice') {
            if (! array_is_list($this->options) || count($this->options) < 2
                || ! preg_match('/^(0|[1-9][0-9]*)$/D', $this->correct_answer)
                || ! array_key_exists($this->correct_answer, $this->options)) {
                throw ValidationException::withMessages(['options' => 'Use a list of at least two options and an existing zero-based answer index.']);
            }
        } elseif ($this->options !== null || ($this->question_type === 'essay' && $this->correct_answer !== null)) {
            throw ValidationException::withMessages(['correct_answer' => 'Essay answers/options and code-fill options must be NULL.']);
        }

        // Reseeding may refresh unused questions, but never silently rewrite graded history.
        $gradingFields = [
            'quiz_id',
            'question_type',
            'question_text',
            'code_snippet',
            'options',
            'correct_answer',
            'essay_rubric'
        ];
        if ($this->exists && $this->isDirty($gradingFields) && ($this->answers()->exists()
            || DB::table('quiz_attempt_questions')->where('question_id', $this->id)->exists())) {
            throw ValidationException::withMessages(['question_text' => 'Version answered questions before changing their content or grading contract.']);
        }
    }

    public function validateForPublication(): void
    {
        Validator::make($this->attributesToArray(), array_replace($this->validationRules(), [
            'options' => [
                'nullable',
                'array',
                'min:2',
                'max:8',
                Rule::requiredIf($this->question_type === 'multiple_choice')
            ],
            'correct_answer' => [
                'nullable',
                'string',
                'max:'.config('quiz.maximum_answer_length'),
                Rule::requiredIf($this->question_type !== 'essay')
            ],
        ]))->validate();
        $this->validateRelationships();
        if ($this->question_type === 'code_fill') {
            $normalized = preg_replace('/\A[\x09-\x0D\p{Zs}\x{2028}\x{2029}\x{FEFF}]+|[\x09-\x0D\p{Zs}\x{2028}\x{2029}\x{FEFF}]+\z/u', '', $this->correct_answer);
            if ($normalized !== $this->correct_answer) {
                throw ValidationException::withMessages(['correct_answer' => 'Kunci isian kode tidak boleh diawali atau diakhiri spasi/baris kosong.']);
            }
        }
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class);
    }
}

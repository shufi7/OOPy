<?php

namespace Tests\Feature;

use App\Models\ExerciseSubmission;
use App\Models\User;
use App\Services\Certification\CertificateEligibilityService;
use App\Services\Certification\CertificateTranscriptService;
use Database\Seeders\CodingExerciseSeeder;
use Database\Seeders\OopyContentSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StaticCodingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->seed([OopyContentSeeder::class, CodingExerciseSeeder::class]);
        config(['coding.grader_driver' => 'static', 'coding.grader_url' => null, 'coding.grader_token' => null]);
        Http::preventStrayRequests();
    }

    private function files(int $exercise = 1): array
    {
        return $exercise === 1 ? ['main.py' => file_get_contents(base_path('tests/Fixtures/coding-sensor.py'))]
            : json_decode(file_get_contents(base_path('tests/Fixtures/coding-multifile.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    private function submit(int $exercise = 1, ?array $files = null): TestResponse
    {
        return $this->postJson('/coding/latihan-'.$exercise.'/submit', ['files' => $files ?? $this->files($exercise)]);
    }

    public function test_static_submissions_feed_best_score_dashboard_admin_csv_and_certificate(): void
    {
        $student = User::factory()->create();
        $eligibility = app(CertificateEligibilityService::class);
        $this->assertSame(0, $eligibility->forUser($student)['passed_coding']);
        $this->actingAs($student)->get('/coding/latihan-2')->assertOk()
            ->assertSee('Submit mengirim semua file untuk diperiksa strukturnya di server.');

        $first = $this->submit()->assertOk()->assertJsonPath('status', 'passed')->assertJsonPath('score', 100)
            ->assertJsonPath('completed', true)->assertSee('Pemeriksaan struktur kode.')->json('submission_id');
        $second = $this->submit(2)->assertOk()->assertJsonPath('status', 'passed')->assertJsonPath('score', 100)
            ->assertJsonPath('completed', true)->json('submission_id');
        $attempt = $this->submit(2, ['rawa.py' => "pass\n"] + $this->files(2))
            ->assertOk()->assertJsonPath('status', 'failed')->assertJsonPath('completed', true)->json('submission_id');
        $this->assertNotSame($second, $attempt);
        $this->assertDatabaseCount('exercise_submissions', 3);
        foreach ([1 => $first, 2 => $second] as $number => $id) {
            $record = ExerciseSubmission::findOrFail($id);
            $this->assertSame($student->id, $record->user_id);
            $this->assertSame(['entry_file' => 'main.py', 'files' => $this->files($number)], json_decode($record->code, true));
            $this->assertStringStartsWith('Pemeriksaan statis Laravel', $record->output);
            $this->assertSame('100.00', $record->score);
            $this->assertNotNull($record->submitted_at);
        }

        $dashboard = $this->get('/dashboard')->assertOk()->viewData('dashboard')['coding'];
        $this->assertSame(100, $dashboard['progress_percent']);
        $this->assertSame([100.0, 100.0], array_column($dashboard['exercises'], 'best_score'));
        $this->assertSame([1, 2], array_column($dashboard['exercises'], 'attempts_count'));
        $this->assertSame('failed', $dashboard['recent_activity'][0]['status']);
        $certificate = $eligibility->forUser($student);
        $this->assertSame(2, $certificate['passed_coding']);
        $this->assertFalse($certificate['eligible']);
        $this->assertSame([], array_values(array_filter($certificate['missing'], fn ($item) => str_contains($item['url'], '/coding/'))));
        $transcript = app(CertificateTranscriptService::class)->fromEligibility($certificate);
        $this->assertSame([2, 2], $transcript['summary']['coding']);
        $this->assertSame([100.0, 100.0], array_column(array_slice($transcript['rows'], 6, 2), 'score'));

        $other = User::factory()->create();
        $this->actingAs($other)->get('/coding/latihan-2')->assertDontSee('✓ Selesai');
        $this->get('/coding/submissions/'.$second)->assertNotFound();
        $this->get('/admin/scores/export')->assertForbidden();
        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();
        $adminDashboard = $this->actingAs($admin)->get('/admin/users/'.$student->id)->assertOk()
            ->assertDontSee('Pemeriksaan statis Laravel')->viewData('dashboard')['coding'];
        $this->assertSame($dashboard['exercises'], $adminDashboard['exercises']);
        $csv = $this->get('/admin/scores/export?coding_status=completed')->assertOk()->streamedContent();
        $this->assertStringContainsString($student->email, $csv);
        $this->assertStringContainsString('100;Selesai;100;Selesai;2;100', $csv);
        Http::assertNothingSent();
    }

    public function test_payload_owner_csrf_file_limits_and_rate_limit_are_enforced(): void
    {
        $this->submit()->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->postJson('/coding/latihan-1/submit', [
            'files' => $this->files(),
            'score' => 100,
            'status' => 'passed',
            'user_id' => 1
        ])
            ->assertUnprocessable()->assertJsonValidationErrors(['score', 'status', 'user_id', 'payload']);
        $this->submit(1, ['main.py' => " \t\n"])->assertUnprocessable();
        $this->submit(1, ['main.py' => str_repeat('a', 30001)])->assertUnprocessable();
        $this->submit(2, ['main.py' => $this->files(2)['main.py']])->assertUnprocessable();
        $this->submit(2, ['../rawa.py' => 'pass'] + array_diff_key($this->files(2), ['rawa.py' => true]))->assertUnprocessable();
        $this->assertDatabaseCount('exercise_submissions', 0);

        $this->actingAs(User::factory()->create());
        for ($i = 0; $i < 6; $i++) {
            $this->submit(1, ['main.py' => 'pass'])->assertOk()->assertJsonPath('status', 'failed');
        }
        $this->submit()->assertTooManyRequests();
        $this->assertDatabaseCount('exercise_submissions', 6);
        Http::assertNothingSent();

        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->withSession(['_token' => 'test-token'])->post('/coding/latihan-2/submit', ['files' => $this->files(2)])->assertStatus(419);
    }

    public function test_driver_switch_preserves_results_and_never_falls_back(): void
    {
        $this->actingAs(User::factory()->create());
        $this->submit()->assertOk()->assertJsonPath('score', 100);
        Http::assertNothingSent();

        config([
            'coding.grader_driver' => 'docker',
            'coding.grader_url' => 'http://grader.test',
            'coding.grader_token' => 'fixture'
        ]);
        $ids = ['constructor', 'attributes', 'boundaries', 'normal', 'abnormal', 'updates', 'presentation'];
        $report = [
            'version' => 2,
            'exercise_key' => 'coding-latihan-1',
            'status' => 'graded',
            'output' => 'Output Docker fixture',
            'checks' => array_map(fn ($id) => [
                'id' => $id,
                'label' => $id,
                'passed' => $id !== 'presentation',
                'required' => $id !== 'presentation',
                'weight' => $id === 'presentation' ? 10 : 15,
                'feedback' => 'Fixture.'
            ], $ids),
        ];
        Http::fake(['grader.test/grade' => Http::sequence()->push($report)->push([], 503)]);
        config(['coding' => array_diff_key(config('coding'), ['grader_driver' => true])]);
        $this->submit()->assertOk()->assertJsonPath('score', 90);
        config(['coding.grader_driver' => 'docker']);
        $this->submit()->assertServiceUnavailable();
        Http::assertSentCount(2);
        config(['coding.grader_driver' => 'unknown']);
        $this->submit()->assertServiceUnavailable();
        config(['coding.grader_driver' => 'static']);
        $this->submit(1, ['main.py' => 'class SensorAir'])->assertOk()->assertJsonPath('status', 'error')
            ->assertJsonPath('checks.0.id', 'execution')->assertJsonPath('completed', true);
        Http::assertSentCount(2);
        $this->assertDatabaseCount('exercise_submissions', 3);
        $this->assertDatabaseHas('exercise_submissions', [
            'output' => 'Output Docker fixture',
            'score' => 90,
            'status' => 'passed'
        ]);
    }
}

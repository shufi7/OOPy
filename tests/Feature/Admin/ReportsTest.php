<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\EnsureChapterUnlocked;
use App\Models\FinalExamAttempt;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Admin\LearningReportService;
use Database\Seeders\OopyContentSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();

        return $admin;
    }

    private function attempt(User $user, Quiz $quiz, float $score, string $status = 'completed'): QuizAttempt
    {
        return $user->quizAttempts()->create([
            'quiz_id' => $quiz->id,
            'score' => $score,
            'status' => $status,
            'started_at' => now()->subMinutes(10),
            'completed_at' => $status === 'completed' ? now() : null,
        ]);
    }

    public function test_every_admin_endpoint_enforces_backend_authorization_including_writes(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with($route->getName() ?? '', 'admin.'));
        $this->assertGreaterThanOrEqual(20, $routes->count());
        $user = User::factory()->create();
        foreach ($routes as $route) {
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:admin', $route->gatherMiddleware());
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
            $method = $route->methods()[0];
            $this->app['auth']->forgetGuards();
            $this->call($method, $uri)->assertRedirect('/login');
            $this->actingAs($user)->call($method, $uri)->assertForbidden();
        }
    }

    public function test_admin_pages_render_real_empty_states_and_never_expose_credentials(): void
    {
        $admin = $this->admin();
        $student = User::factory()->create(['name' => '<script>alert(1)</script>']);
        foreach ([
            '/admin',
            '/admin/users',
            '/admin/scores',
            '/admin/questions',
            '/admin/materials',
            '/admin/users/'.$student->id
        ] as $uri) {
            $this->actingAs($admin)->get($uri)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertDontSee($student->password)->assertDontSee('<script>alert(1)</script>', false);
        }
        $stats = $this->get('/admin')->viewData('stats');
        $this->assertSame(1, $stats['users']);
        $this->assertSame(0, $stats['attempts']);
        $this->assertNull($stats['average']);
        $this->assertSame([
            'attempted_users' => 0,
            'exercise_1_completed' => 0,
            'exercise_2_completed' => 0,
            'both_completed' => 0,
            'none_passed' => 0
        ], $stats['coding']);
        $this->assertCount(0, $stats['recent_coding']);
        $this->get('/admin')->assertSee('Belum ada aktivitas Coding');
        $this->get('/admin')->assertSee('Belum ada riwayat kuis')->assertSee('Belum ada Evaluasi Akhir');
        $this->assertFalse($stats['has_activity_history']);
        $this->actingAs($admin)->get('/admin/users/'.$admin->id)->assertNotFound();
    }

    public function test_dashboard_charts_show_actual_chapter_counts_and_only_a_multi_day_activity_trend(): void
    {
        $this->seed(OopyContentSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-11-12 04:00:00', 'UTC'));
        try {
            $admin = $this->admin();
            $student = User::factory()->create();
            $chapters = app(LearningReportService::class)->chapters()->keyBy('chapter_order');
            $quizzes = Quiz::where('type', 'chapter_quiz')->get()->keyBy('chapter_id');
            $one = $quizzes[$chapters[1]->id];
            $two = $quizzes[$chapters[2]->id];
            $this->attempt($student, $one, 80)->update([
                'started_at' => Carbon::parse('2026-11-08 02:50:00', 'UTC'),
                'completed_at' => Carbon::parse('2026-11-08 03:00:00', 'UTC'),
            ]);
            $this->attempt($student, $one, 90)->update([
                'started_at' => Carbon::parse('2026-11-08 03:50:00', 'UTC'),
                'completed_at' => Carbon::parse('2026-11-08 04:00:00', 'UTC'),
            ]);
            $this->attempt($student, $two, 70)->update([
                'started_at' => Carbon::parse('2026-11-10 03:50:00', 'UTC'),
                'completed_at' => Carbon::parse('2026-11-10 04:00:00', 'UTC'),
            ]);

            $stats = $this->actingAs($admin)->get('/admin')->assertOk()->viewData('stats');
            $this->assertSame([1 => 2, 2 => 1, 3 => 0, 4 => 0, 5 => 0, 6 => 0], collect($stats['quiz_by_chapter'])
                ->mapWithKeys(fn ($chapter) => [$chapter['number'] => $chapter['attempts']])->all());
            $this->assertTrue($stats['has_activity_history']);
            $this->assertSame(3, collect($stats['activity_by_day'])->sum('count'));
            $this->assertSame(2, collect($stats['activity_by_day'])->where('count', '>', 0)->count());
            $this->get('/admin')->assertSee(route('admin.scores.index'))->assertSee(route('admin.users.show', $student))
                ->assertSee($one->title)->assertSee($two->title);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_best_completed_scores_filters_zero_and_absent_scores_are_distinct(): void
    {
        $this->seed(OopyContentSeeder::class);
        $admin = $this->admin();
        $student = User::factory()->create(['name' => 'Nilai Terbaik']);
        $zero = User::factory()->create(['name' => 'Nilai Nol']);
        $new = User::factory()->create(['name' => 'Belum Kuis']);
        $quiz = Quiz::where('type', 'chapter_quiz')->firstOrFail();
        $this->attempt($student, $quiz, 100);
        $this->attempt($student, $quiz, 40);
        $this->attempt($student, $quiz, 20, 'in_progress');
        $this->attempt($zero, $quiz, 0);
        $reports = app(LearningReportService::class);
        $users = $reports->users()->get()->keyBy('id');
        $row = $reports->row($users[$student->id]);
        $this->assertSame(100.0, $row['scores'][1]);
        $this->assertNull($row['scores'][2]);
        $this->assertSame(100.0, $row['average']);
        $this->assertSame(2, (int) $users[$student->id]->completed_attempts);
        $this->assertSame(0.0, $reports->row($users[$zero->id])['scores'][1]);
        $this->assertNull($reports->row($users[$new->id])['average']);
        $passed = $this->actingAs($admin)->get('/admin/scores?chapter=1&status=passed')->assertOk()->viewData('users');
        $this->assertSame([$student->id], $passed->pluck('id')->all());
        $failed = $this->get('/admin/scores?chapter=1&status=not_passed')->assertOk()->viewData('users');
        $this->assertSame([$zero->id], $failed->pluck('id')->all());
        $unstarted = $this->get('/admin/scores?chapter=1&status=not_started')->assertOk()->viewData('users');
        $this->assertSame([$new->id], $unstarted->pluck('id')->all());
        $stats = $this->get('/admin')->viewData('stats');
        $this->assertSame(3, $stats['attempts']);
        $this->assertEqualsWithDelta(140 / 3, $stats['average'], .001);
        $this->assertSame(50, $stats['questions']);
        $this->get('/admin/users/'.$student->id)->assertOk()->assertSee('100');
        $html = $this->get('/admin/scores')->assertOk()->getContent();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($dom);
        foreach ([$student->id => '100', $zero->id => '0', $new->id => '—'] as $id => $expected) {
            $cell = $xpath->query('//tr[@data-score-user="'.$id.'"]/td[contains(@headers, "scores-bab-1")]')->item(0);
            $this->assertNotNull($cell);
            $this->assertSame($expected, trim($cell->textContent));
        }
    }

    public function test_search_pagination_and_filtered_formula_safe_csv(): void
    {
        $this->seed(OopyContentSeeder::class);
        $admin = $this->admin();
        User::factory()->count(23)->create();
        $student = User::factory()->create(['name' => '=HYPERLINK("https://invalid.test")', 'email' => 'csv@example.test']);
        $this->attempt($student, Quiz::where('type', 'chapter_quiz')->firstOrFail(), 80);
        $this->actingAs($admin)->get('/admin/users?page=2')->assertOk()->assertViewHas('users', fn ($users) => $users->currentPage() === 2 && $users->count() === 4);
        $this->get('/admin/users?q=csv%40example.test')->assertOk()->assertViewHas('users', fn ($users) => $users->total() === 1);
        $response = $this->get('/admin/scores/export?q=csv%40example.test&chapter=1&status=passed')->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('csv@example.test', $csv);
        $this->assertStringNotContainsString($student->password, $csv);
        $this->assertCount(3, explode("\n", $csv));
        foreach (['=1+1', '+SUM(A1)', '-2+3', '@SUM(1)', "\t=CMD()", " \r+X"] as $cell) {
            $this->assertStringStartsWith("'", LearningReportService::csvCell($cell));
        }
        $this->assertSame('Pelajar', LearningReportService::csvCell('Pelajar'));
        $this->get('/admin/scores?sort=score%20desc')->assertSessionHasErrors('sort');
    }

    public function test_search_treats_zero_and_like_wildcards_as_literal_text(): void
    {
        $admin = $this->admin();
        $zero = User::factory()->create(['name' => 'Pelajar 0', 'email' => 'zero@example.test']);
        $percent = User::factory()->create(['name' => 'Progres 100%', 'email' => 'percent@example.test']);
        $underscore = User::factory()->create(['name' => 'Nama_Pelajar', 'email' => 'underscore@example.test']);
        $escape = User::factory()->create(['name' => 'Pelajar!', 'email' => 'escape@example.test']);
        User::factory()->create(['name' => 'Nama Pelajar', 'email' => 'other@example.test']);

        foreach ([
            '0' => [$zero->id, $percent->id],
            '%' => [$percent->id],
            '_' => [$underscore->id],
            '!' => [$escape->id]
        ] as $term => $ids) {
            $response = $this->actingAs($admin)->get('/admin/scores?'.http_build_query(['q' => $term]))->assertOk();
            $this->assertEqualsCanonicalizing($ids, $response->viewData('users')->pluck('id')->all());
            $csv = $this->get('/admin/scores/export?'.http_build_query(['q' => $term]))->assertOk()->streamedContent();
            $this->assertCount(count($ids) + 2, explode("\n", $csv));
        }
    }

    public function test_quiz_sorting_uses_the_selected_chapter_and_keeps_zero_before_missing_scores(): void
    {
        $this->seed(OopyContentSeeder::class);
        $admin = $this->admin();
        $first = User::factory()->create(['name' => 'First']);
        $second = User::factory()->create(['name' => 'Second']);
        $zero = User::factory()->create(['name' => 'Zero']);
        $empty = User::factory()->create(['name' => 'Empty']);
        $quizzes = Quiz::where('type', 'chapter_quiz')->get()->keyBy('chapter_id');
        $chapters = app(LearningReportService::class)->chapters()->keyBy('chapter_order');
        $one = $quizzes[$chapters[1]->id];
        $two = $quizzes[$chapters[2]->id];
        $this->attempt($first, $one, 100);
        $this->attempt($first, $two, 40)->update(['started_at' => now()->subHours(3), 'completed_at' => now()->subHours(2)]);
        $this->attempt($second, $one, 20);
        $this->attempt($second, $two, 80)->update(['started_at' => now()->subHours(2), 'completed_at' => now()->subHour()]);
        $this->attempt($zero, $two, 0)->update(['started_at' => now()->subHours(4), 'completed_at' => now()->subHours(3)]);

        foreach (['best', 'latest'] as $sort) {
            $filters = ['chapter' => 2, 'sort' => $sort];
            $response = $this->actingAs($admin)->get('/admin/scores?'.http_build_query($filters))->assertOk();
            $this->assertSame([$second->id, $first->id, $zero->id, $empty->id], $response->viewData('users')->pluck('id')->all());
            $csv = $this->get('/admin/scores/export?'.http_build_query($filters))->assertOk()->streamedContent();
            $this->assertStringContainsString($second->email, $csv);
            $this->assertLessThan(strpos($csv, $first->email), strpos($csv, $second->email));
        }
        $this->get('/admin/scores?sort=best')->assertOk()
            ->assertViewHas('users', fn ($users) => $users->first()->id === $first->id);
    }

    public function test_failed_quiz_filter_without_chapters_returns_no_students(): void
    {
        $admin = $this->admin();
        User::factory()->create();
        $this->actingAs($admin)->get('/admin/scores?status=not_passed')->assertOk()
            ->assertViewHas('users', fn ($users) => $users->total() === 0)
            ->assertSee('Tidak ada pengguna yang sesuai filter.');
    }

    public function test_pending_essays_are_reported_without_a_fabricated_final_total(): void
    {
        $this->withoutMiddleware(EnsureChapterUnlocked::class);
        $this->seed(OopyContentSeeder::class);
        $admin = $this->admin();
        $student = User::factory()->create();
        $id = $this->actingAs($student)->postJson('/evaluasi/attempts')->assertOk()->json('attempt.id');
        $snapshot = require base_path('tests/Fixtures/legacy-final-exam.php');
        FinalExamAttempt::findOrFail($id)->update([
            'snapshot' => $snapshot,
            'answers' => array_fill_keys(array_column($snapshot, 'id'), null),
        ]);
        $this->postJson('/evaluasi/attempts/'.$id.'/submit', ['answers' => [], 'score' => 100])->assertOk();
        $reports = app(LearningReportService::class);
        $record = $reports->users()->whereKey($student->id)->firstOrFail();
        $this->assertNull($record->final_score);
        $this->assertSame(1, (int) $record->final_pending);
        $response = $this->actingAs($admin)->get('/admin')->assertOk();
        $stats = $response->viewData('stats');
        $this->assertSame(1, $stats['finals']);
        $this->assertSame(1, $stats['pending']);
        $this->assertNull($stats['final_average']);
        $response->assertSee('Menunggu penilaian')->assertSee('Nilai uraian')
            ->assertSee('<td><span class="admin-score-value">—</span></td>', false);
        $this->get('/admin/users/'.$student->id)->assertOk()->assertSee('Menunggu penilaian uraian');
        $this->get('/admin/scores')->assertOk()->assertSee('Menunggu uraian: 1');
        $this->get('/admin/scores/export')->assertOk();
    }
}

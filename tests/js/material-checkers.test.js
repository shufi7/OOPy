import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { exercises } from '../browser/chapter-fixtures.mjs';

for (const exercise of exercises) {
    test(`${exercise.slug}: starter, incorrect behavior, real execution and alternative solutions`, () => {
        const php = spawnSync(process.env.OOPY_PHP || 'php', ['-d', 'display_errors=stderr', '-r',
            `$chapter = require 'resources/materi/${exercise.slug}.php'; foreach ($chapter['sections'] as $section) { foreach ($section['live_codes'] ?? [] as $config) { echo json_encode($config); } }`,
        ], { encoding: 'utf8' });
        assert.equal(php.status, 0, php.stderr);
        const config = JSON.parse(php.stdout);
        const sources = [
            config.files,
            ...exercise.incorrect.map((entry) => entry.source),
            exercise.solution,
            ...exercise.alternatives,
            ...(exercise.runtimeErrors || []).map(entry => entry.source)
        ];
        const python = spawnSync(process.env.OOPY_PYTHON || 'python', ['tests/js/checker-harness.py'], {
            input: JSON.stringify({ checker: config.checker, sources }),
            encoding: 'utf8',
        });
        assert.equal(python.status, 0, python.stderr);
        const reports = JSON.parse(python.stdout);
        const gradedCount = sources.length - (exercise.runtimeErrors || []).length;
        const results = reports.slice(0, gradedCount).map(report => {
            assert.equal(report.error, undefined, report.error);
            assert.equal(report.super_restored, true, 'Restore module globals after observing super()');
            return report.results;
        });
        for (const [index, expected] of (exercise.runtimeErrors || []).entries()) {
            assert.match(reports[gradedCount + index].error, expected.error);
        }
        if (exercise.slug === 'pewarisan') {
            assert.equal(reports[0].output, '', 'Starter imports must not instantiate unfinished subclasses');
            assert.match(reports[exercise.incorrect.length + 1].output, exercise.output);
        }
        for (const checks of results) {
            assert.equal(checks.length, exercise.checks);
            for (const check of checks) {
                assert.equal(typeof check.passed, 'boolean');
                if (!check.passed) assert.ok(check.feedback.trim(), check.label);
            }
        }
        assert.ok(results[0].some((check) => !check.passed), 'Starter must fail');
        for (const [index, incorrect] of exercise.incorrect.entries()) {
            assert.ok(results[index + 1].some((check) => !check.passed && incorrect.label.test(check.label)), String(incorrect.label));
        }
        for (const checks of results.slice(exercise.incorrect.length + 1)) {
            assert.ok(checks.every((check) => check.passed), JSON.stringify(checks.filter((check) => !check.passed)));
        }
    });
}

test('BAB 6: every teaching example executes with the documented output', () => {
    const php = spawnSync(process.env.OOPY_PHP || 'php', ['-d', 'display_errors=stderr', '-r',
        "$chapter = require 'resources/materi/kelas-abstrak.php'; $examples = []; foreach ($chapter['sections'] as $section) { if (isset($section['code'], $section['output'])) { $examples[] = $section; } foreach ($section['examples'] ?? [] as $example) { $examples[] = $example; } } echo json_encode($examples);",
    ], { encoding: 'utf8' });
    assert.equal(php.status, 0, php.stderr);
    const examples = JSON.parse(php.stdout);
    assert.equal(examples.length, 4);
    const python = spawnSync(process.env.OOPY_PYTHON || 'python', ['-c', `import contextlib, io, json, sys
results = []
for example in json.load(sys.stdin):
    output = io.StringIO()
    with contextlib.redirect_stdout(output):
        exec(compile(example["code"], "<contoh>", "exec"), {"__name__": "__main__"})
    results.append(output.getvalue().strip())
json.dump(results, sys.stdout)`], { input: JSON.stringify(examples), encoding: 'utf8' });
    assert.equal(python.status, 0, python.stderr);
    assert.deepEqual(JSON.parse(python.stdout), examples.map((example) => example.output));
});

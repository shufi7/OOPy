<?php

namespace Tests\Unit;

use App\Services\Coding\StaticCodingGraderService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StaticCodingProofTest extends TestCase
{
    public static function sensorCases(): array
    {
        $correct = file_get_contents(__DIR__.'/../Fixtures/coding-sensor.py');
        $noDemo = substr($correct, 0, strpos($correct, 'sensor ='));
        $variation = <<<'PYTHON'
            """Dokumentasi berisi kata class, bukan deklarasi."""
            class SensorAir ( ):
              def __init__(obj, tempat, nilai,):
                salinan = nilai
                obj.ph = salinan
                obj.lokasi = tempat

              def status_air(obj):
                ukuran = obj.ph
                if not (ukuran < 6.5 or
                        8.5 < ukuran):
                  hasil = "  nOrMal "
                else:
                  hasil = "Perlu\t pemeriksaan"
                return hasil

            def main():
              alat = SensorAir("Rawa Bangkau", 7,)
              print(alat.lokasi)
              print(f"STATUS AIR : {alat.status_air()}")

            if __name__ == "__main__":
              main()
            PYTHON;

        return [
            'reference answer' => [$correct, 'passed', 100],
            'presentation is optional' => [$noDemo, 'passed', 90],
            'aliases, indentation, boolean range and guarded entry' => [$variation, 'passed', 100],
            'wrong answers' => ['print("Salah")', 'failed', 0],
            'exclusive boundaries' => [
                str_replace('6.5 <= self.ph <= 8.5', '6.5 < self.ph < 8.5', $correct),
                'failed',
                70,
                ['boundaries', 'updates']
            ],
            'only works for example' => [
                str_replace('6.5 <= self.ph <= 8.5', 'self.ph == 7', $correct),
                'failed',
                55,
                ['boundaries', 'normal', 'updates']
            ],
            'hole between the original sample points' => [
                str_replace('6.5 <= self.ph <= 8.5', '6.5 <= self.ph <= 8.5 and not 7.123 < self.ph < 7.124', $correct),
                'failed',
                70,
                ['normal', 'updates']
            ],
            'discarded input pH' => [
                str_replace('self.ph = ph', 'self.ph = 7', $noDemo),
                'failed',
                15,
                ['attributes', 'updates']
            ],
            'hard-coded presentation' => [
                $noDemo."\nprint('Rawa Bangkau')\nprint('Status air: Normal')",
                'passed',
                90,
                ['presentation']
            ],
            'comment decoy' => [preg_replace('/^/m', '# ', $correct), 'failed', 0],
            'string decoy' => ["'''\n".$correct."\n'''", 'failed', 0],
            'unreachable class' => ["if False:\n".preg_replace('/^(?=.)/m', '    ', $correct), 'failed', 0],
            'invalid indentation' => [
                str_replace('        self.ph = ph', '  self.ph = ph', $correct),
                'error',
                0,
                ['execution']
            ],
            'invalid code in unreachable branch' => [
                $noDemo."\nif __name__ == '__main__':\n    return\n",
                'error',
                0,
                ['execution']
            ],
            'duplicate parameter' => [
                str_replace('self, lokasi, ph', 'self, ph, ph', $correct),
                'error',
                0,
                ['execution']
            ],
            'unknown call at startup' => [$correct."\ntidak_ada()\n", 'error', 0, ['execution']],
            'class replacement at startup' => [$correct."\nSensorAir = 0\n", 'error', 0, ['execution']],
            'too many tokens' => [$noDemo.str_repeat("pass\n", 1050), 'error', 0, ['execution']],
        ];
    }

    #[DataProvider('sensorCases')]
    public function test_sensor_proof(string $source, string $status, int $score, array $missing = []): void
    {
        $report = app(StaticCodingGraderService::class)->grade('coding-latihan-1', ['main.py' => $source]);
        $this->assertSame($status, $report['status'], $report['output']);
        $this->assertSame($score, $report['score'], $report['output']);
        foreach ($missing as $check) {
            $this->assertContains($check, $this->unverified($report));
        }
    }

    public function test_multifile_proof_resolves_aliases_and_requires_the_right_dependency(): void
    {
        $files = json_decode(file_get_contents(base_path('tests/Fixtures/coding-multifile.json')), true, flags: JSON_THROW_ON_ERROR);
        $grader = app(StaticCodingGraderService::class);
        $key = 'coding-latihan-2-multifile-v1';
        $reference = $grader->grade($key, $files);
        $this->assertSame('passed', $reference['status']);
        $this->assertSame(100, $reference['score'], $reference['output']);
        $this->assertSame([
            'modules',
            'constructor',
            'parent_status',
            'inheritance',
            'child_constructor',
            'overriding',
            'presentation'
        ], array_column($reference['checks'], 'id'));
        $this->assertSame([15, 15, 15, 15, 15, 15, 10], array_column($reference['checks'], 'weight'));
        $this->assertSame([true, true, true, true, true, true, false], array_column($reference['checks'], 'required'));

        $variation = $files;
        $variation['rawa.py'] = strtr($files['rawa.py'], [
            'from ekosistem import Ekosistem' => 'import ekosistem as induk',
            'class Rawa(Ekosistem):' => 'class Rawa(induk.Ekosistem):',
            'if self.tinggi_air_cm >= 80:' => 'if self.tinggi_air_cm < 80:',
            'return "Siaga"' => 'return "Normal"',
            'return "Normal"' => 'return "Siaga"',
        ]);
        $variation['main.py'] = str_replace(['from rawa import Rawa', '= Rawa('], ['import rawa as modul', '= modul.Rawa('], $files['main.py']);
        $this->assertSame(100, $grader->grade($key, $variation)['score']);
        $optional = $grader->grade($key, ['main.py' => 'from rawa import Rawa'] + $files);
        $this->assertSame('passed', $optional['status']);
        $this->assertSame(90, $optional['score']);

        foreach ([
            ['main.py', 'from ekosistem import Ekosistem', 'modules'],
            [
                'rawa.py',
                str_replace('from ekosistem import Ekosistem', 'from luar import Ekosistem', $files['rawa.py']),
                'inheritance'
            ],
            [
                'rawa.py',
                str_replace('super().__init__(nama, lokasi)', 'super().__init__(lokasi, nama)', $files['rawa.py']),
                'child_constructor'
            ],
            ['rawa.py', str_replace('>= 80', '> 80', $files['rawa.py']), 'overriding'],
            [
                'ekosistem.py',
                str_replace('self.nama = nama', 'self.nama = lokasi', $files['ekosistem.py']),
                'constructor'
            ],
            [
                'ekosistem.py',
                str_replace('return "Belum dipantau"', 'return "Normal"', $files['ekosistem.py']),
                'parent_status'
            ],
        ] as [$file, $source, $check]) {
            $report = $grader->grade($key, [$file => $source] + $files);
            $this->assertSame('failed', $report['status'], $report['output']);
            $this->assertContains($check, $this->unverified($report));
        }
    }

    private function unverified(array $report): array
    {
        return array_column(array_filter($report['checks'], fn ($check) => ! $check['passed']), 'id');
    }
}

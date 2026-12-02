<?php

namespace App\Services\Coding;

use DomainException;
use RuntimeException;

class StaticCodingGraderService
{
    private const RUBRIC = [
        'constructor' => ['Constructor', 'Definisikan __init__ dengan parameter latihan dan assignment sederhana.'],
        'attributes' => ['Atribut setiap object', 'Simpan lokasi dan pH yang diterima pada self.lokasi dan self.ph setiap objek.'],
        'boundaries' => ['Batas pH 6.5 dan 8.5', 'Buat percabangan yang mengembalikan Normal tepat pada kedua batas.'],
        'normal' => ['pH dalam rentang normal', 'Kembalikan Normal untuk seluruh rentang 6.5 sampai 8.5.'],
        'abnormal' => ['pH di luar rentang', 'Kembalikan Perlu pemeriksaan di bawah 6.5 dan di atas 8.5.'],
        'updates' => ['Perubahan atribut object', 'Baca self.ph terbaru saat method dipanggil dan simpan data tiap objek secara terpisah.'],
        'modules' => ['Struktur modul dan import', 'Definisikan Ekosistem di ekosistem.py, impor kelas itu di rawa.py, lalu impor Rawa di main.py.'],
        'parent_status' => ['Method status induk', 'Kembalikan string Belum dipantau dari method status() kelas Ekosistem.'],
        'inheritance' => ['Pewarisan Rawa dari Ekosistem', 'Gunakan Ekosistem yang diimpor sebagai kelas induk Rawa.'],
        'child_constructor' => ['Constructor Rawa dan super()', 'Teruskan nama dan lokasi ke super().__init__() dan simpan parameter tinggi pada self.tinggi_air_cm.'],
        'overriding' => ['Overriding dan perubahan tinggi air', 'Override status(). Baca self.tinggi_air_cm terbaru dan kembalikan Siaga mulai 80, atau Normal di bawahnya.'],
        'presentation' => ['Contoh objek dan penyajian output', 'Buat objek contoh, panggil method status pada objek tersebut, lalu tampilkan kedua baris dengan print().'],
    ];

    public function __construct(
        private CodingExerciseCatalog $catalog,
        private PythonSubset $parser,
        private StatusProof $status,
        private ExampleProof $example,
    ) {}

    public function grade(string $exerciseKey, array $files): array
    {
        $exercise = collect($this->catalog->all())->firstWhere('key', $exerciseKey);
        if ($exercise === null || ! in_array($exerciseKey, ['coding-latihan-1', 'coding-latihan-2-multifile-v1'], true)) {
            throw new RuntimeException('Latihan belum memiliki pemeriksa statis.');
        }
        $modules = [];
        foreach ($exercise['files'] as $name => $_) {
            try {
                $modules[$name] = $this->parser->parse($files[$name]);
            } catch (DomainException $error) {
                return $this->error($name.' - '.$error->getMessage());
            }
        }
        try {
            $results = $exercise['number'] === 1 ? $this->sensor($modules['main.py']) : $this->ecosystem($modules);
        } catch (DomainException $error) {
            return $this->error($error->getMessage());
        }

        $checks = [];
        $score = 0;
        $passed = true;
        foreach ([...$exercise['core_checks'], 'presentation'] as $id) {
            [$label, $hint] = self::RUBRIC[$id];
            if ($id === 'constructor') {
                $label = $exercise['number'] === 1 ? 'Constructor SensorAir' : 'Constructor dan atribut Ekosistem';
                if ($exercise['number'] === 2) {
                    $hint = 'Simpan parameter nama dan lokasi pada tiap objek di constructor Ekosistem.';
                }
            }
            $required = $id !== 'presentation';
            $weight = $required ? 15 : 10;
            $ok = $results[$id] ?? false;
            $checks[] = [
                'id' => $id,
                'label' => $label,
                'required' => $required,
                'weight' => $weight,
                'passed' => $ok,
                'feedback' => $ok ? 'Terverifikasi dari struktur kode.' : 'Belum terverifikasi secara statis. '.$hint
            ];
            $score += $ok ? $weight : 0;
            $passed = $passed && (! $required || $ok);
        }

        return [
            'status' => $passed ? 'passed' : 'failed',
            'score' => $score,
            'checks' => $checks,
            'output' => "Pemeriksaan statis Laravel\n".implode("\n", array_map(
                fn ($check) => $check['label'].' - '.$check['feedback'],
                $checks
            )),
        ];
    }

    private function error(string $feedback): array
    {
        return [
            'status' => 'error',
            'score' => 0,
            'checks' => [[
                'id' => 'execution',
                'label' => 'Struktur program',
                'required' => true,
                'weight' => 0,
                'passed' => false,
                'feedback' => $feedback
            ]],
            'output' => 'Pemeriksaan statis Laravel: '.$feedback,
        ];
    }

    private function sensor(array $tree): array
    {
        [$imports, $class, $script] = $this->layout($tree, 'SensorAir');
        if ($imports !== [] || ($class !== null && ! $this->rootClass($class))) {
            throw new DomainException('main.py - Gunakan SensorAir tanpa import atau kelas induk.');
        }
        $methods = $this->methods($class, 'status_air');
        $attributes = $this->constructor($methods['__init__'] ?? null, ['lokasi', 'ph']);
        $storesPh = ($attributes['ph'] ?? null) === ['parameter', 2];
        $storesBoth = $storesPh && ($attributes['lokasi'] ?? null) === ['parameter', 1];
        $method = $methods['status_air'] ?? null;
        $regions = $storesPh ? $this->status->regions($method, 'ph', [6.5, 8.5]) : [];
        $matches = ['boundaries' => $regions !== [], 'normal' => $regions !== [], 'abnormal' => $regions !== []];
        foreach ($regions as [$range, $returned]) {
            $low = StatusProof::compareRegion($range, 6.5);
            $high = StatusProof::compareRegion($range, 8.5);
            $expected = match (true) {
                $low === 0 || $high === 0 => 'boundaries',
                $low > 0 && $high < 0 => 'normal',
                default => 'abnormal',
            };
            $matches[$expected] = $matches[$expected]
                && $this->matches($returned, $expected === 'abnormal' ? 'perlu pemeriksaan' : 'normal');
        }
        $checks = [
            'constructor' => $attributes !== null,
            'attributes' => $storesBoth,
            ...$matches,
            'updates' => $storesBoth && ! in_array(false, $matches, true)
        ];
        $checks['presentation'] = $this->presentation(
            $checks,
            $script,
            ['SensorAir' => ['class', 'SensorAir']],
            $attributes,
            'SensorAir',
            'ph',
            'status_air',
            $method,
            ['Rawa Bangkau', 7.0],
            ['rawa bangkau', 'status air:normal'],
        );

        return $checks;
    }

    private function ecosystem(array $modules): array
    {
        [$parentImports, $parent, $parentScript] = $this->layout($modules['ekosistem.py'], 'Ekosistem');
        [$childImports, $child, $childScript] = $this->layout($modules['rawa.py'], 'Rawa');
        [$mainImports, , $script] = $this->layout($modules['main.py']);
        $inChild = $this->imports($childImports, ['ekosistem' => 'Ekosistem'], 'ekosistem', 'Rawa');
        $inMain = $this->imports($mainImports, ['rawa' => 'Rawa', 'ekosistem' => 'Ekosistem'], 'rawa', 'main');
        $parentMethods = $this->methods($parent, 'status');
        $childMethods = $this->methods($child, 'status');
        $inheritance = $inChild !== null && $parent !== null && $this->rootClass($parent) && $child !== null
            && $this->resolve($child[2], $inChild) === ['class', 'Ekosistem'];
        $attributes = $this->constructor($parentMethods['__init__'] ?? null, ['nama', 'lokasi']);
        $parentAttributes = $attributes !== null && ($attributes['nama'] ?? null) === ['parameter', 1]
            && ($attributes['lokasi'] ?? null) === ['parameter', 2];
        $childAttributes = $inheritance && $parentAttributes
            ? $this->constructor($childMethods['__init__'] ?? null, ['tinggi_air_cm'], $attributes) : null;
        $childConstructor = ($childAttributes['tinggi_air_cm'] ?? null) === ['parameter', 3];
        $method = $childMethods['status'] ?? null;
        $regions = $childConstructor ? $this->status->regions($method, 'tinggi_air_cm', [80.0]) : [];
        $overrides = $regions !== [];
        foreach ($regions as [$range, $returned]) {
            $overrides = $overrides && $this->matches($returned, StatusProof::compareRegion($range, 80.0) >= 0 ? 'siaga' : 'normal');
        }
        $checks = [
            'modules' => $parent !== null && $child !== null && $inChild !== null && $inMain !== null
                && $parentImports === [] && $parentScript === [] && $childScript === [],
            'constructor' => $parentAttributes,
            'parent_status' => $attributes !== null && $this->matches(
                $this->status->returnFor($parentMethods['status'] ?? null, null, [null, null]),
                'belum dipantau'
            ),
            'inheritance' => $inheritance,
            'child_constructor' => $childConstructor,
            'overriding' => $overrides,
        ];
        $checks['presentation'] = $this->presentation(
            $checks,
            $script,
            $checks['modules'] ? $inMain : null,
            $childAttributes,
            'Rawa',
            'tinggi_air_cm',
            'status',
            $method,
            ['Rawa Bangkau', 'Hulu Sungai Selatan', 85.0],
            ['rawa bangkau - hulu sungai selatan', 'status air:siaga'],
        );

        return $checks;
    }

    private function matches(?string $result, string $expected): bool
    {
        return $result !== null && StatusProof::normalize($result) === $expected;
    }

    private function layout(array $tree, ?string $className = null): array
    {
        $tree = array_values(array_filter($tree, fn ($node) => ! $this->noop($node)));
        $imports = [];
        while (($tree[count($imports)][0] ?? null) === 'import') {
            $imports[] = $tree[count($imports)];
        }
        $declaration = $tree[count($imports)] ?? null;
        $class = $className !== null && ($declaration[0] ?? null) === 'class' && $declaration[1] === $className
            ? $declaration : null;

        return [$imports, $class, array_slice($tree, count($imports) + (int) ($class !== null))];
    }

    private function methods(?array $class, string $status): array
    {
        $methods = [];
        foreach ($class[3] ?? [] as $method) {
            if ($this->noop($method)) {
                continue;
            }
            if ($method[0] !== 'def' || ! in_array($method[1], ['__init__', $status], true) || isset($methods[$method[1]])) {
                return [];
            }
            $methods[$method[1]] = $method;
        }

        return $methods;
    }

    private function noop(array $node): bool
    {
        return $node[0] === 'pass' || ($node[0] === 'expression' && $node[1][0] === 'text');
    }

    private function rootClass(array $class): bool
    {
        return $class[2] === null || $class[2] === ['name', 'object'];
    }

    private function imports(array $imports, array $exports, string $required, string $reserved): ?array
    {
        $bindings = [];
        $found = false;
        foreach ($imports as [, $module, $export, $alias]) {
            $class = $exports[$module] ?? null;
            if ($class === null || ($export !== null && $export !== $class) || isset($bindings[$alias])
                || str_starts_with($alias, '_') || in_array($alias, ['print', 'super', $reserved], true)) {
                return null;
            }
            $bindings[$alias] = $export === null ? ['module', $module, $class] : ['class', $class];
            $found = $found || $module === $required;
        }

        return $found ? $bindings : null;
    }

    private function resolve(?array $node, array $bindings): ?array
    {
        if (($node[0] ?? null) === 'name') {
            return $bindings[$node[1]] ?? null;
        }
        if (($node[0] ?? null) === 'attr') {
            $base = $this->resolve($node[1], $bindings);
            if (($base[0] ?? null) === 'module' && $base[2] === $node[2]) {
                return ['class', $base[2]];
            }
        }

        return null;
    }

    private function constructor(?array $method, array $allowed, ?array $parent = null): ?array
    {
        if ($method === null || count($method[2]) !== count($allowed) + ($parent === null ? 1 : 3)) {
            return null;
        }
        $locals = [];
        foreach ($method[2] as $index => $parameter) {
            $locals[$parameter] = ['parameter', $index];
        }
        $self = ['name', $method[2][0]];
        $attributes = [];
        $calledSuper = false;
        foreach ($method[3] as $node) {
            if ($this->noop($node)) {
                continue;
            }
            if ($node === ['return', null]) {
                break;
            }
            if ($parent !== null && $node[0] === 'expression' && ($node[1][0] ?? null) === 'call'
                && $node[1][1] === ['attr', ['call', ['name', 'super'], []], '__init__'] && ! $calledSuper
                && ! isset($locals['super'])) {
                $arguments = array_map(fn ($value) => $this->constructorValue($value, $self, $locals, $attributes), $node[1][2]);
                if ($arguments !== [['parameter', 1], ['parameter', 2]]) {
                    return null;
                }
                $attributes += $parent;
                $calledSuper = true;

                continue;
            }
            if ($node[0] !== 'assign') {
                return null;
            }
            [, $target, $source] = $node;
            $value = $this->constructorValue($source, $self, $locals, $attributes);
            if ($value === null || $value === ['parameter', 0]) {
                return null;
            }
            if ($target[0] === 'name' && $target !== $self) {
                $locals[$target[1]] = $value;
            } elseif ($target[0] === 'attr' && $target[1] === $self && in_array($target[2], $allowed, true)) {
                $attributes[$target[2]] = $value;
            } else {
                return null;
            }
        }

        return $parent === null || $calledSuper ? $attributes : null;
    }

    private function constructorValue(array $value, array $self, array $locals, array $attributes): ?array
    {
        return match ($value[0]) {
            'name' => $locals[$value[1]] ?? null,
            'attr' => $value[1] === $self ? ($attributes[$value[2]] ?? null) : null,
            'text', 'number', 'bool' => $value,
            default => null,
        };
    }

    private function presentation(
        array $checks,
        array $script,
        ?array $bindings,
        ?array $attributes,
        string $class,
        string $attribute,
        string $method,
        ?array $definition,
        array $example,
        array $expectedOutput,
    ): bool {
        if ($bindings === null || $attributes === null) {
            return false;
        }
        try {
            return $this->example->verify($script, $bindings, $attributes, $class, $attribute, $method, $definition, $example, $expectedOutput);
        } catch (DomainException $error) {
            if (! in_array(false, $checks, true)) {
                throw $error;
            }

            return false;
        }
    }
}

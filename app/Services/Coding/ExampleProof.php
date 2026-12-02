<?php

namespace App\Services\Coding;

use DomainException;

final class ExampleProof
{
    public function __construct(private StatusProof $status) {}

    public function verify(
        array $script,
        array $bindings,
        array $attributes,
        string $class,
        string $attribute,
        string $method,
        ?array $definition,
        array $example,
        array $expectedOutput,
    ): bool {
        $context = compact('attributes', 'class', 'attribute', 'method', 'definition', 'example');
        $printed = '';
        $calledOnExample = false;
        foreach ($this->entryStatements($script) as $statement) {
            if ($statement[0] === 'pass' || ($statement[0] === 'expression' && $statement[1][0] === 'text')) {
                continue;
            }
            if ($statement[0] === 'assign' && $statement[1][0] === 'name') {
                $name = $statement[1][1];
                if (! isset($bindings[$name]) && ! in_array($name, ['print', 'super', 'main'], true) && ! str_starts_with($name, '_')) {
                    $bindings[$name] = $this->infer($statement[2], $bindings, $context, $calledOnExample);

                    continue;
                }
            }
            if ($statement[0] === 'expression' && $statement[1][0] === 'call' && $statement[1][1] === ['name', 'print']) {
                $parts = [];
                foreach ($statement[1][2] as $argument) {
                    $part = $this->infer($argument, $bindings, $context, $calledOnExample);
                    $parts[] = $this->scalarText($part);
                }
                $printed .= implode(' ', $parts)."\n";
                if (strlen($printed) > 4096) {
                    $this->unsupported();
                }

                continue;
            }
            $this->unsupported();
        }
        $printed = str_replace([' :', ': '], ':', StatusProof::normalize($printed));

        return $calledOnExample && str_contains($printed, $expectedOutput[0]) && str_contains($printed, $expectedOutput[1]);
    }

    private function entryStatements(array $script): array
    {
        $entry = $script[0] ?? null;
        $main = ($entry[0] ?? null) === 'def' && $entry[1] === 'main' && $entry[2] === [] ? array_shift($script) : null;
        if (count($script) === 1 && $script[0][0] === 'if') {
            [, $condition, $body, $otherwise] = $script[0];
            if ($otherwise === [] && $condition === ['compare', ['name', '__name__'], [['==', ['text', '__main__']]]]) {
                $script = $body;
            }
        }
        if ($main === null) {
            return $script;
        }
        if ($script === []) {
            return [];
        }
        if ($script === [['expression', ['call', ['name', 'main'], []]]]) {
            return $main[3];
        }
        $this->unsupported();
    }

    private function infer(array $node, array $bindings, array $context, bool &$calledOnExample): array
    {
        switch ($node[0]) {
            case 'text':
            case 'number':
            case 'bool':
                return $node;
            case 'name':
                return $bindings[$node[1]] ?? $this->unsupported();
            case 'format':
                $formatted = '';
                foreach ($node[1] as $part) {
                    $formatted .= $this->scalarText($this->infer($part, $bindings, $context, $calledOnExample));
                    if (strlen($formatted) > 4096) {
                        $this->unsupported();
                    }
                }

                return ['text', $formatted];
            case 'attr':
                $base = $this->infer($node[1], $bindings, $context, $calledOnExample);
                if ($base[0] === 'module' && $base[2] === $node[2]) {
                    return ['class', $base[2]];
                }

                return $base[0] === 'instance' ? ($base[1][$node[2]] ?? $this->unsupported()) : $this->unsupported();
            case '+':
                $left = $this->infer($node[1], $bindings, $context, $calledOnExample);
                $right = $this->infer($node[2], $bindings, $context, $calledOnExample);
                if ($left[0] !== 'text' || $right[0] !== 'text' || strlen($left[1]) + strlen($right[1]) > 4096) {
                    $this->unsupported();
                }

                return ['text', $left[1].$right[1]];
            case 'call':
                return $this->inferCall($node, $bindings, $context, $calledOnExample);
            default:
                $this->unsupported();
        }
    }

    private function inferCall(array $node, array $bindings, array $context, bool &$calledOnExample): array
    {
        [, $target, $arguments] = $node;
        if ($target[0] === 'attr' && $target[2] === $context['method'] && $arguments === []) {
            $object = $this->infer($target[1], $bindings, $context, $calledOnExample);
            $measurement = $object[0] === 'instance' ? ($object[1][$context['attribute']] ?? null) : null;
            if (($measurement[0] ?? null) !== 'number') {
                $this->unsupported();
            }
            $returned = $this->status->returnFor($context['definition'], $context['attribute'], [$measurement[1], $measurement[1]]);
            if ($returned === null) {
                $this->unsupported();
            }
            $calledOnExample = $calledOnExample || $object[2];

            return ['text', $returned];
        }
        $class = $this->infer($target, $bindings, $context, $calledOnExample);
        if ($class !== ['class', $context['class']] || count($arguments) !== count($context['example'])) {
            $this->unsupported();
        }
        $values = [];
        foreach ($arguments as $argument) {
            $values[] = $this->infer($argument, $bindings, $context, $calledOnExample);
        }
        $fields = array_map(fn ($value) => $value[0] === 'parameter' ? $values[$value[1] - 1] : $value, $context['attributes']);
        $expected = array_map(fn ($value) => [is_string($value) ? 'text' : 'number', $value], $context['example']);

        return ['instance', $fields, $values === $expected];
    }

    private function scalarText(array $value): string
    {
        return match ($value[0]) {
            'text', 'number' => (string) $value[1],
            'bool' => $value[1] ? 'True' : 'False',
            default => $this->unsupported(),
        };
    }

    private function unsupported(): never
    {
        throw new DomainException('main.py - Program utama belum dapat diverifikasi. Gunakan pembuatan objek, pemanggilan method, dan print() sederhana.');
    }
}

<?php

namespace App\Services\Coding;

use DomainException;

final class StatusProof
{
    public function regions(?array $method, ?string $attribute, array $thresholds): array
    {
        $limits = $this->numericLiterals($method ?? []);
        $limits = array_values(array_unique([...$limits, ...$thresholds], SORT_REGULAR));
        if (count($limits) > 24) {
            return [];
        }
        sort($limits, SORT_NUMERIC);
        $regions = [];
        $lower = null;
        foreach ($limits as $limit) {
            $regions[] = [$lower, $limit];
            $regions[] = [$limit, $limit];
            $lower = $limit;
        }
        $regions[] = [$lower, null];

        return array_map(fn ($region) => [$region, $this->returnFor($method, $attribute, $region)], $regions);
    }

    public function returnFor(?array $method, ?string $attribute, array $region): ?string
    {
        if ($method === null || count($method[2]) !== 1) {
            return null;
        }
        try {
            $locals = [];
            $result = $this->returned($method[3], $method[2][0], $attribute, $region, $locals);

            return is_string($result) ? $result : null;
        } catch (DomainException) {
            return null;
        }
    }

    public static function compareRegion(array $region, float $limit): int
    {
        [$lower, $upper] = $region;
        if ($lower !== null && $lower === $upper) {
            return $lower <=> $limit;
        }
        if ($lower !== null && $lower >= $limit) {
            return 1;
        }
        if ($upper !== null && $upper <= $limit) {
            return -1;
        }

        throw new DomainException('Batas perbandingan tidak dapat dibuktikan.');
    }

    public static function normalize(string $value): string
    {
        return trim(preg_replace('/[\s\p{Z}\x{85}\x1c-\x1f]+/u', ' ', mb_convert_case($value, MB_CASE_FOLD, 'UTF-8')));
    }

    private function numericLiterals(array $node): array
    {
        if (($node[0] ?? null) === 'number') {
            return [$node[1]];
        }
        $literals = [];
        foreach ($node as $value) {
            if (is_array($value)) {
                array_push($literals, ...$this->numericLiterals($value));
            }
        }

        return $literals;
    }

    private function returned(array $body, string $self, ?string $attribute, array $region, array &$locals): mixed
    {
        foreach ($body as $statement) {
            [$type] = $statement;
            if ($type === 'pass' || ($type === 'expression' && $statement[1][0] === 'text')) {
                continue;
            }
            if ($type === 'return') {
                return $statement[1] === null ? false : $this->value($statement[1], $self, $attribute, $region, $locals);
            }
            if ($type === 'assign' && $statement[1][0] === 'name' && $statement[1][1] !== $self) {
                $locals[$statement[1][1]] = $this->value($statement[2], $self, $attribute, $region, $locals);

                continue;
            }
            if ($type === 'if') {
                $branch = $this->condition($this->value($statement[1], $self, $attribute, $region, $locals))
                    ? $statement[2] : $statement[3];
                $returned = $this->returned($branch, $self, $attribute, $region, $locals);
                if ($returned !== null) {
                    return $returned;
                }

                continue;
            }
            throw new DomainException('Bentuk method status tidak dapat dibuktikan.');
        }

        return null;
    }

    private function value(array $node, string $self, ?string $attribute, array $region, array $locals): mixed
    {
        $read = fn (array $part) => $this->value($part, $self, $attribute, $region, $locals);

        return match ($node[0]) {
            'number', 'text', 'bool' => $node[1],
            'attr' => $node === ['attr', ['name', $self], $attribute]
                ? $region : throw new DomainException('Atribut status berada di luar cakupan.'),
            'name' => $locals[$node[1]] ?? throw new DomainException('Nilai lokal belum diketahui.'),
            'either' => $read($this->condition($read($node[1])) ? $node[2] : $node[3]),
            'not' => ! $this->condition($read($node[1])),
            'and' => $this->condition($read($node[1])) ? $read($node[2]) : false,
            'or' => $this->condition($read($node[1])) ? true : $read($node[2]),
            'compare' => $this->compare($read($node[1]), $node[2], $read),
            default => throw new DomainException('Ekspresi status belum didukung.'),
        };
    }

    private function condition(mixed $value): bool
    {
        return is_bool($value) ? $value : throw new DomainException('Kondisi harus berupa perbandingan atau boolean.');
    }

    private function compare(mixed $left, array $parts, callable $read): bool
    {
        foreach ($parts as [$operator, $node]) {
            $right = $read($node);
            $order = match (true) {
                is_float($left) && is_float($right) => $left <=> $right,
                is_array($left) && is_float($right) => self::compareRegion($left, $right),
                is_float($left) && is_array($right) => -self::compareRegion($right, $left),
                default => throw new DomainException('Gunakan perbandingan numerik terhadap nilai yang diketahui.'),
            };
            $matches = match ($operator) {
                '<' => $order < 0,
                '<=' => $order <= 0,
                '>' => $order > 0,
                '>=' => $order >= 0,
                '==' => $order === 0,
                '!=' => $order !== 0,
            };
            if (! $matches) {
                return false;
            }
            $left = $right;
        }

        return true;
    }
}

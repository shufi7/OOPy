<?php

namespace App\Services\Coding;

use DomainException;

final class PythonSubset
{
    private const KEYWORDS = [
        'False',
        'None',
        'True',
        'and',
        'as',
        'assert',
        'async',
        'await',
        'break',
        'class',
        'continue',
        'def',
        'del',
        'elif',
        'else',
        'except',
        'finally',
        'for',
        'from',
        'global',
        'if',
        'import',
        'in',
        'is',
        'lambda',
        'nonlocal',
        'not',
        'or',
        'pass',
        'raise',
        'return',
        'try',
        'while',
        'with',
        'yield',
    ];

    private const TOKEN = <<<'REGEX'
        ~\G(?:([a-zA-Z_][a-zA-Z_0-9]*)|((?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?)|(<=|>=|==|!=|[(),.:=<>+\-]))~
        REGEX;

    private array $tokens;

    private int $cursor = 0;

    public function parse(string $source): array
    {
        $this->tokens = $this->tokenize($source);
        $this->cursor = 0;

        return $this->block('end', 'module');
    }

    private function tokenize(string $source): array
    {
        $source = str_replace(["\r\n", "\r"], "\n", $source);
        if (str_starts_with($source, "\xEF\xBB\xBF")) {
            $source = substr($source, 3);
        }
        if (strlen($source) > 60000 || str_contains($source, "\0") || ! mb_check_encoding($source, 'UTF-8')) {
            throw new DomainException('Sumber harus berupa UTF-8 yang valid.');
        }
        foreach (array_slice(explode("\n", $source, 3), 0, 2) as $line) {
            if (! preg_match('/^[ \t]*(?:#|$)/', $line)) {
                break;
            }
            if (preg_match('/^[ \t]*#.*?coding[:=][ \t]*([-\w.]+)/', $line, $encoding)
                && strtolower($encoding[1]) !== 'utf-8') {
                throw new DomainException('Gunakan deklarasi encoding UTF-8 atau hapus deklarasi encoding.');
            }
        }

        $tokens = [];
        $levels = [0];
        $indentStyle = null;
        $line = 1;
        $logicalTokens = 0;
        $parentheses = 0;
        $startsLine = true;
        for ($offset = 0, $length = strlen($source); $offset < $length;) {
            if ($startsLine && $parentheses === 0) {
                $indent = strspn($source, " \t", $offset);
                $leading = substr($source, $offset, $indent);
                $offset += $indent;
                if ($offset === $length) {
                    break;
                }
                if (! in_array($source[$offset], ["\n", '#'], true)) {
                    if ($indent > 0) {
                        $indentStyle ??= $leading[0];
                        if (strspn($leading, $indentStyle) !== $indent) {
                            $this->invalid($line, 'Gunakan satu jenis indentasi dalam satu file.');
                        }
                    }
                    if ($indent > end($levels)) {
                        $levels[] = $indent;
                        $tokens[] = ['indent', null, $line];
                    }
                    while ($indent < end($levels)) {
                        array_pop($levels);
                        $tokens[] = ['dedent', null, $line];
                    }
                    if ($indent !== end($levels)) {
                        $this->invalid($line, 'Indentasi tidak sejajar dengan blok sebelumnya.');
                    }
                }
            }
            $startsLine = false;
            $char = $source[$offset];
            if ($char === "\n") {
                if ($parentheses === 0 && $logicalTokens > 0) {
                    $tokens[] = ['newline', null, $line];
                    $logicalTokens = 0;
                }
                $line++;
                $offset++;
                $startsLine = true;

                continue;
            }
            if ($char === ' ' || $char === "\t") {
                $offset += strspn($source, " \t", $offset);

                continue;
            }
            if ($char === '#') {
                $offset = strpos($source, "\n", $offset) ?: $length;

                continue;
            }
            if (count($tokens) >= 2048 || ++$logicalTokens > 96 || count($levels) > 13) {
                $this->invalid($line, 'Kode melebihi batas kompleksitas pemeriksaan statis.');
            }
            $formatted = ($char === 'f' || $char === 'F') && in_array($source[$offset + 1] ?? null, ["'", '"'], true);
            if ($formatted || $char === "'" || $char === '"') {
                $start = $line;
                $offset += (int) $formatted;
                $value = $this->string($source, $offset, $line, $formatted);
                $tokens[] = $formatted ? ['format', $this->formatParts($value, $start), $start] : ['text', $value, $start];

                continue;
            }
            if (! preg_match(self::TOKEN, $source, $match, PREG_UNMATCHED_AS_NULL, $offset)) {
                $this->invalid($line);
            }
            [, $name, $number, $symbol] = $match;
            $offset += strlen($match[0]);
            if ($name !== null) {
                $tokens[] = [in_array($name, self::KEYWORDS, true) ? $name : 'name', $name, $line];
            } elseif ($number !== null) {
                $value = (float) $number;
                $next = $source[$offset] ?? '';
                if ((ctype_digit($number) && $number[0] === '0' && trim($number, '0') !== '')
                    || strlen($number) > 32 || abs($value) > 1e12
                    || ctype_alpha($next) || $next === '_') {
                    $this->invalid($line, 'Literal angka berada di luar cakupan pemeriksaan statis.');
                }
                $tokens[] = ['number', $value, $line];
            } else {
                $parentheses += (int) ($symbol === '(') - (int) ($symbol === ')');
                if ($parentheses < 0 || $parentheses > 12) {
                    $this->invalid($line, 'Periksa pasangan kurung atau sederhanakan ekspresi.');
                }
                $tokens[] = [$symbol, null, $line];
            }
        }

        if ($parentheses !== 0) {
            $this->invalid($line, 'Tutup pasangan kurung.');
        }
        if ($logicalTokens > 0) {
            $tokens[] = ['newline', null, $line];
        }
        foreach (array_slice($levels, 1) as $level) {
            $tokens[] = ['dedent', null, $line];
        }
        $tokens[] = ['end', null, $line];

        return $tokens;
    }

    private function string(string $source, int &$offset, int &$line, bool $formatted): string
    {
        $quote = $source[$offset];
        $delimiter = substr($source, $offset, 3) === str_repeat($quote, 3) ? str_repeat($quote, 3) : $quote;
        if ($formatted && $delimiter !== $quote) {
            $this->invalid($line, 'Gunakan f-string satu baris untuk penyajian output.');
        }
        $offset += strlen($delimiter);
        $value = '';
        while (isset($source[$offset])) {
            if (substr_compare($source, $delimiter, $offset, strlen($delimiter)) === 0) {
                $offset += strlen($delimiter);

                return $value;
            }
            $char = $source[$offset++];
            if ($char === "\n") {
                if ($delimiter === $quote) {
                    break;
                }
                $line++;
            }
            if ($char === '\\') {
                if ($formatted) {
                    $this->invalid($line, 'Escape pada f-string belum didukung.');
                }
                $char = match ($source[$offset++] ?? null) {
                    '\\' => '\\', "'" => "'", '"' => '"', 'n' => "\n", 'r' => "\r", 't' => "\t",
                    'v' => "\v", 'f' => "\f", 'b' => "\x08", 'a' => "\x07",
                    default => $this->invalid($line, 'Escape string ini berada di luar cakupan pemeriksaan.'),
                };
            }
            $value .= $char;
        }
        $this->invalid($line, 'Tutup string dengan tanda kutip yang sesuai.');
    }

    private function formatParts(string $value, int $line): array
    {
        $parts = [];
        for ($offset = 0, $length = strlen($value); $offset < $length;) {
            if (count($parts) >= 96) {
                $this->invalid($line, 'F-string melebihi batas kompleksitas pemeriksaan statis.');
            }
            $plain = strcspn($value, '{}', $offset);
            if ($plain > 0) {
                $parts[] = ['text', substr($value, $offset, $plain)];
                $offset += $plain;

                continue;
            }
            $brace = $value[$offset++];
            if (($value[$offset] ?? null) === $brace) {
                $parts[] = ['text', $brace];
                $offset++;

                continue;
            }
            $end = strpos($value, '}', $offset);
            if ($brace !== '{' || $end === false || $end - $offset > 192
                || ! preg_match('/\A[ \t]*([a-zA-Z_]\w*(?:[ \t]*\.[ \t]*[a-zA-Z_]\w*)*)([ \t]*\([ \t]*\))?[ \t]*\z/', substr($value, $offset, $end - $offset), $field)) {
                $this->invalid($line, 'Isi f-string dengan variabel, atribut, atau pemanggilan method tanpa argumen.');
            }
            $names = preg_split('/[ \t]*\.[ \t]*/', $field[1]);
            $part = ['name', array_shift($names)];
            foreach ($names as $name) {
                $part = ['attr', $part, $name];
            }
            $parts[] = isset($field[2]) ? ['call', $part, []] : $part;
            $offset = $end + 1;
        }

        return $parts;
    }

    private function block(string $end, string $scope): array
    {
        $statements = [];
        while ($this->peek() !== $end) {
            $statements[] = $this->statement($scope);
        }
        $this->take($end);

        return $statements;
    }

    private function statement(string $scope): array
    {
        if ($scope === 'module' && $this->accept('class')) {
            $name = $this->name();
            $base = null;
            if ($this->accept('(')) {
                if ($this->peek() !== ')') {
                    $base = $this->expression();
                    $this->accept(',');
                }
                $this->take(')');
            }

            return ['class', $name, $base, $this->suite('class')];
        }
        if ($scope !== 'function' && $this->accept('def')) {
            $name = $this->name();
            $this->take('(');
            $parameters = $this->arguments(fn () => $this->binding());
            if (count(array_unique($parameters)) !== count($parameters)) {
                $this->invalid($this->tokens[$this->cursor][2], 'Parameter harus memiliki nama yang berbeda.');
            }

            return ['def', $name, $parameters, $this->suite('function')];
        }
        if ($this->accept('if')) {
            return $this->branch($scope, 0);
        }

        return $this->simple($scope);
    }

    private function branch(string $scope, int $depth): array
    {
        if ($depth > 12) {
            $this->invalid($this->tokens[$this->cursor][2], 'Terlalu banyak cabang elif.');
        }
        $condition = $this->expression();
        $yes = $this->suite($scope);
        $no = $this->accept('elif') ? [$this->branch($scope, $depth + 1)] : ($this->accept('else') ? $this->suite($scope) : []);

        return ['if', $condition, $yes, $no];
    }

    private function suite(string $scope): array
    {
        $this->take(':');
        if (! $this->accept('newline')) {
            return [$this->simple($scope)];
        }
        $this->take('indent');

        return $this->block('dedent', $scope);
    }

    private function simple(string $scope): array
    {
        if ($this->accept('pass')) {
            $statement = ['pass'];
        } elseif ($scope === 'function' && $this->accept('return')) {
            $statement = ['return', $this->peek() === 'newline' ? null : $this->expression()];
        } elseif (in_array($this->peek(), ['import', 'from'], true)) {
            $from = $this->accept('from');
            if (! $from) {
                $this->take('import');
            }
            $module = $this->name();
            $export = null;
            if ($from) {
                $this->take('import');
                $export = $this->name();
            }
            $statement = ['import', $module, $export, $this->accept('as') ? $this->binding() : ($export ?? $module)];
        } else {
            $left = $this->expression();
            if ($this->accept('=')) {
                if (! in_array($left[0], ['name', 'attr'], true) || ($left[0] === 'name' && str_starts_with($left[1], '_'))) {
                    $this->invalid($this->tokens[$this->cursor][2], 'Target assignment tidak valid.');
                }
                $statement = ['assign', $left, $this->expression()];
            } else {
                $statement = ['expression', $left];
            }
        }
        $this->take('newline');

        return $statement;
    }

    private function expression(int $precedence = 0): array
    {
        $left = $this->peek() === 'not' && $precedence <= 3 && $this->accept('not')
            ? ['not', $this->expression(3)]
            : $this->primary();
        $operators = [
            'if' => 0,
            'or' => 1,
            'and' => 2,
            '<' => 4,
            '<=' => 4,
            '>' => 4,
            '>=' => 4,
            '==' => 4,
            '!=' => 4,
            '+' => 5
        ];
        while (($operators[$operator = $this->peek()] ?? -1) >= $precedence) {
            $this->take($operator);
            $level = $operators[$operator];
            $right = $this->expression($operator === 'if' ? 1 : $level + 1);
            if ($operator === 'if') {
                $this->take('else');

                return ['either', $right, $left, $this->expression()];
            }
            if ($level === 4) {
                $parts = [[$operator, $right]];
                while (($operators[$operator = $this->peek()] ?? -1) === 4) {
                    $this->take($operator);
                    $parts[] = [$operator, $this->expression(5)];
                }
                $left = ['compare', $left, $parts];

                continue;
            }
            $left = [$operator, $left, $right];
        }

        return $left;
    }

    private function primary(): array
    {
        $type = $this->peek();
        $value = match ($type) {
            'name' => ['name', $this->name()],
            'text', 'number', 'format' => [$type, $this->take($type)],
            'True', 'False' => ['bool', $this->take($type) === 'True'],
            '-', '+' => $this->signedNumber($type),
            '(' => $this->group(),
            default => $this->invalid($this->tokens[$this->cursor][2]),
        };
        while (true) {
            if ($this->accept('.')) {
                $value = ['attr', $value, $this->name()];
            } elseif ($this->accept('(')) {
                $value = ['call', $value, $this->arguments(fn () => $this->expression())];
            } else {
                return $value;
            }
        }
    }

    private function signedNumber(string $sign): array
    {
        $this->take($sign);

        return ['number', ($sign === '-' ? -1 : 1) * $this->take('number')];
    }

    private function group(): array
    {
        $this->take('(');
        $value = $this->expression();
        $this->take(')');

        return $value;
    }

    private function arguments(callable $next): array
    {
        $arguments = [];
        while ($this->peek() !== ')') {
            $arguments[] = $next();
            if (! $this->accept(',')) {
                break;
            }
        }
        $this->take(')');

        return $arguments;
    }

    private function binding(): string
    {
        $name = $this->name();
        if (str_starts_with($name, '_')) {
            $this->invalid($this->tokens[$this->cursor - 1][2], 'Gunakan nama parameter atau alias tanpa awalan garis bawah.');
        }

        return $name;
    }

    private function name(): string
    {
        if ($this->peek() === 'name' && $this->tokens[$this->cursor][1] === '__debug__') {
            $this->invalid($this->tokens[$this->cursor][2], 'Nama __debug__ berada di luar cakupan pemeriksaan.');
        }

        return $this->take('name');
    }

    private function peek(): string
    {
        return $this->tokens[$this->cursor][0];
    }

    private function accept(string $type): bool
    {
        if ($this->peek() !== $type) {
            return false;
        }
        $this->cursor++;

        return true;
    }

    private function take(string $type): mixed
    {
        if ($this->peek() !== $type) {
            $this->invalid($this->tokens[$this->cursor][2]);
        }

        return $this->tokens[$this->cursor++][1];
    }

    private function invalid(int $line, string $detail = 'Sintaks atau bentuk kode belum didukung pemeriksaan statis.'): never
    {
        throw new DomainException("Baris {$line}. {$detail}");
    }
}

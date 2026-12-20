<?php
declare(strict_types=1);

final class Expression
{
    private array $tokens = [];
    private int $p = 0;
    private int $depth = 0;
    public function __construct(string $source)
    {
        if (strlen($source) > 720)
            throw new InvalidArgumentException('Expression is too long.');
        $s = strtolower(preg_replace('/\s+/u', '', $source) ?? '');
        $s = str_replace(['−', '×', '÷', '²', '³', '**'], ['-', '*', '/', '^2', '^3', '^'], $s);
        if (str_contains($s, '=')) {
            $a = explode('=', $s);
            if (count($a) !== 2 || $a[0] === '' || $a[1] === '')
                throw new InvalidArgumentException('Use one equation.');
            $s = '(' . $a[0] . ')-(' . $a[1] . ')';
        }
        for ($i = 0; $i < strlen($s); ) {
            $rest = substr($s, $i);
            if (preg_match('/^(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?/', $rest, $m)) {
                $this->tokens[] = ['n', (float) $m[0]];
                $i += strlen($m[0]);
            } elseif (preg_match('/^[a-z_]+/', $rest, $m)) {
                $this->tokens[] = ['id', $m[0]];
                $i += strlen($m[0]);
            } elseif (str_contains('+-*/^()', $s[$i])) {
                $this->tokens[] = [$s[$i++]];
            } else
                throw new InvalidArgumentException('Unsupported symbol in equation.');
        }
    }
    private function is(string $t): bool
    {
        return ($this->tokens[$this->p][0] ?? null) === $t;
    }
    private function take(string $t): array
    {
        if (!$this->is($t))
            throw new InvalidArgumentException('Expected ' . $t . '. Use * for multiplication.');
        return $this->tokens[$this->p++];
    }
    public function ast(): array
    {
        if (!$this->tokens)
            throw new InvalidArgumentException('Enter an equation.');
        $a = $this->add();
        if ($this->p !== count($this->tokens))
            throw new InvalidArgumentException('Unexpected input. Use * for multiplication.');
        return $a;
    }
    private function primary(): array
    {
        if (++$this->depth > 48)
            throw new InvalidArgumentException('Expression nesting is too deep.');
        if ($this->is('n'))
            $a = ['n', $this->take('n')[1]];
        elseif ($this->is('id')) {
            $n = $this->take('id')[1];
            if ($n === 'x')
                $a = ['x'];
            elseif (in_array($n, ['pi', 'e'], true))
                $a = ['n', $n === 'pi' ? M_PI : M_E];
            else {
                if (!in_array($n, ['sin', 'cos', 'tan', 'asin', 'acos', 'atan', 'sqrt', 'log', 'ln', 'exp', 'abs'], true))
                    throw new InvalidArgumentException('Unknown function: ' . $n);
                $this->take('(');
                $a = ['fn', $n, $this->add()];
                $this->take(')');
            }
        } else {
            $this->take('(');
            $a = $this->add();
            $this->take(')');
        }
        $this->depth--;
        return $a;
    }
    private function power(): array
    {
        $a = $this->primary();
        if ($this->is('^')) {
            $this->p++;
            $a = ['^', $a, $this->unary()];
        }
        return $a;
    }
    private function unary(): array
    {
        if ($this->is('+')) {
            $this->p++;
            return $this->unary();
        }
        if ($this->is('-')) {
            $this->p++;
            return ['neg', $this->unary()];
        }
        return $this->power();
    }
    private function mul(): array
    {
        $a = $this->unary();
        while ($this->is('*') || $this->is('/')) {
            $op = $this->tokens[$this->p++][0];
            $a = [$op, $a, $this->unary()];
        }
        return $a;
    }
    private function add(): array
    {
        $a = $this->mul();
        while ($this->is('+') || $this->is('-')) {
            $op = $this->tokens[$this->p++][0];
            $a = [$op, $a, $this->mul()];
        }
        return $a;
    }
    private static function div(float $a, float $b): float
    {
        return $b == 0.0 ? NAN : $a / $b;
    }
    public static function dual(array $a, float $x): array
    {
        $op = $a[0];
        if ($op === 'n')
            return [$a[1], 0.0];
        if ($op === 'x')
            return [$x, 1.0];
        if ($op === 'neg') {
            [$v, $d] = self::dual($a[1], $x);
            return [-$v, -$d];
        }
        if ($op === 'fn') {
            [$v, $d] = self::dual($a[2], $x);
            return match ($a[1]) {
                'sin' => [sin($v), cos($v) * $d], 'cos' => [cos($v), -sin($v) * $d], 'tan' => [tan($v), self::div($d, cos($v) ** 2)],
                'asin' => [asin($v), self::div($d, sqrt(1 - $v * $v))], 'acos' => [acos($v), self::div(-$d, sqrt(1 - $v * $v))], 'atan' => [atan($v), self::div($d, 1 + $v * $v)],
                'sqrt' => [sqrt($v), self::div($d, 2 * sqrt($v))], 'log', 'ln' => [$v > 0 ? log($v) : NAN, self::div($d, $v)], 'exp' => [exp($v), exp($v) * $d], 'abs' => [abs($v), $v == 0 ? NAN : ($v > 0 ? 1 : -1) * $d]
            };
        }
        [$u, $du] = self::dual($a[1], $x);
        [$v, $dv] = self::dual($a[2], $x);
        return match ($op) { '+' => [$u + $v, $du + $dv], '-' => [$u - $v, $du - $dv], '*' => [$u * $v, $du * $v + $u * $dv], '/' => [self::div($u, $v), self::div($du * $v - $u * $dv, $v * $v)], '^' => [pow($u, $v), $dv == 0 ? ($v == 0 ? 0 : $v * pow($u, $v - 1) * $du) : pow($u, $v) * ($dv * ($u > 0 ? log($u) : NAN) + self::div($v * $du, $u))]};
    }
    public static function value(array $a, float $x): float
    {
        $v = self::dual($a, $x)[0];
        if (!is_finite($v))
            throw new DomainException('Function is undefined or overflows at x = ' . $x);
        return $v;
    }
}

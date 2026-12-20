<?php
declare(strict_types=1);

/**
 * Taylor coding step: trusted expression handling for y' = f(x, y).
 * PHP 8.1+. No Composer, browser libraries, Docker, eval or database required.
 *
 * $f = OdeExpression::parse('x+y');
 * $derivatives = $f->taylorDerivatives(4); // Keys 1..4 mean y' through y''''.
 * $value = $derivatives[2]->evaluate(0.0, 1.0); // y'' = 2 at this point.
 *
 * Supported: x, y, pi, e, + - * /, integer powers -12..12,
 * sin, cos, exp, log/ln (natural logarithm), sqrt. Angles are radians.
 * Multiplication must be explicit: 2*x, not 2x.
 */
final class OdeExpression
{
    private const MAX_ORDER = 4;
    private const MAX_NODES = 12000;
    private const MAX_DEPTH = 100;

    /** The expression tree is data: it is never executed as PHP source. */
    private array $tree;

    /** Preserve original domains even when differentiation simplifies terms. */
    private array $domainChecks;

    private function __construct(array $tree, array $domainChecks = [])
    {
        $count = 0;
        self::checkSize($tree, $count);
        $this->tree = $tree;
        $this->domainChecks = $domainChecks;
    }

    /** Pass $withSlope = true to allow z for the first derivative y' (used by boundary-value problems). */
    public static function parse(string $source, bool $withSlope = false): self
    {
        return new self((new OdeExpressionParser($source, $withSlope))->parse());
    }

    public function evaluate(float $x, float $y, float $z = 0.0): float
    {
        if (!is_finite($x) || !is_finite($y) || !is_finite($z)) {
            throw new InvalidArgumentException('x, y and y\' must be finite numbers.');
        }
        foreach ($this->domainChecks as $tree) {
            self::value($tree, $x, $y, $z);
        }
        return self::value($this->tree, $x, $y, $z);
    }

    /** The expression as Python or C source, fully parenthesised. */
    public function toCode(string $language): string
    {
        return self::code($this->tree, $language === 'C');
    }

    private static function code(array $node, bool $c): string
    {
        $op = $node[0];
        if ($op === 'number') {
            // A decimal point keeps C from doing integer division on constants such as 1/2.
            $text = sprintf('%.17g', $node[1]);
            return preg_match('/[.eEn]/', $text) ? $text : $text . '.0';
        }
        if ($op === 'variable')
            return $node[1];
        $u = self::code($node[1], $c);
        if ($op === 'negate')
            return '(-' . $u . ')';
        if ($op === 'power')
            return $c ? 'pow(' . $u . ', ' . $node[2] . ')' : '(' . $u . ' ** ' . $node[2] . ')';
        if ($op === 'function')
            return ($c ? '' : 'math.') . $node[2] . '(' . $u . ')';
        return '(' . $u . ' ' . $op . ' ' . self::code($node[2], $c) . ')';
    }

    /** Partial derivative: hold the OTHER variable constant. */
    public function partial(string $variable): self
    {
        if (!in_array($variable, ['x', 'y', 'z'], true)) {
            throw new InvalidArgumentException('Differentiate with respect to x, y or z.');
        }
        return new self(
            self::differentiate($this->tree, $variable),
            [...$this->domainChecks, $this->tree]
        );
    }

    /**
     * Total derivatives ALONG THE SOLUTION of y' = f(x,y).
     * G1 = f. G(k+1) = partial_x(Gk) + f * partial_y(Gk).
     * Note the multiplier is always the original f, not the current Gk.
     * Build these expressions once; evaluate them at each numerical step.
     *
     * @return array<int, self> Keys 1..order, not 0..order-1.
     */
    public function taylorDerivatives(int $order = 4): array
    {
        if ($order < 1 || $order > self::MAX_ORDER) {
            throw new InvalidArgumentException('Taylor order must be between 1 and 4.');
        }
        $results = [1 => $this];
        $current = $this->tree;
        $checks = $this->domainChecks;
        for ($k = 1; $k < $order; $k++) {
            $next = self::operation('+',
                self::differentiate($current, 'x'),
                self::operation('*', $this->tree, self::differentiate($current, 'y'))
            );
            $checks[] = $current;
            $results[$k + 1] = new self($next, $checks);
            $current = $next;
        }
        return $results;
    }

    /** Human-readable expression, using explicit parentheses. */
    public function toText(): string
    {
        return self::render($this->tree, false);
    }

    /** Formula content for KaTeX; no surrounding \( or \[ delimiters. */
    public function toLatex(): string
    {
        return self::render($this->tree, true);
    }

    private static function number(float $value): array
    {
        return ['number', $value];
    }

    private static function isNumber(array $node, float $value): bool
    {
        return $node[0] === 'number' && $node[1] === $value;
    }

    private static function negate(array $node): array
    {
        if ($node[0] === 'number') return self::number(-$node[1]);
        if ($node[0] === 'negate') return $node[1];
        return ['negate', $node];
    }

    /** Small, conservative simplifications keep derivative trees manageable. */
    private static function operation(string $op, array $a, array $b): array
    {
        if ($a[0] === 'number' && $b[0] === 'number') {
            $value = match ($op) {
                '+' => $a[1] + $b[1], '-' => $a[1] - $b[1],
                '*' => $a[1] * $b[1],
                '/' => $b[1] == 0.0 ? NAN : $a[1] / $b[1],
            };
            if (is_finite($value)) return self::number($value);
        }
        if ($op === '+') {
            if (self::isNumber($a, 0.0)) return $b;
            if (self::isNumber($b, 0.0)) return $a;
        }
        if ($op === '-') {
            if (self::isNumber($b, 0.0)) return $a;
            if (self::isNumber($a, 0.0)) return self::negate($b);
        }
        if ($op === '*') {
            if (self::isNumber($a, 0.0) || self::isNumber($b, 0.0)) return self::number(0.0);
            if (self::isNumber($a, 1.0)) return $b;
            if (self::isNumber($b, 1.0)) return $a;
            if (self::isNumber($a, -1.0)) return self::negate($b);
            if (self::isNumber($b, -1.0)) return self::negate($a);
        }
        if ($op === '/' && self::isNumber($b, 1.0)) return $a;
        return [$op, $a, $b];
    }

    private static function power(array $base, int $exponent): array
    {
        if ($exponent === 0) return self::number(1.0);
        if ($exponent === 1) return $base;
        return ['power', $base, $exponent];
    }

    private static function differentiate(array $node, string $variable): array
    {
        $op = $node[0];
        if ($op === 'number') return self::number(0.0);
        if ($op === 'variable') return self::number($node[1] === $variable ? 1.0 : 0.0);
        if ($op === 'negate') return self::negate(self::differentiate($node[1], $variable));

        $u = $node[1];
        $du = self::differentiate($u, $variable);
        if ($op === 'power') {
            $k = $node[2];
            if ($k === 0 || self::isNumber($du, 0.0)) return self::number(0.0);
            return self::operation('*',
                self::operation('*', self::number((float)$k), self::power($u, $k - 1)), $du
            );
        }
        if ($op === 'function') {
            if (self::isNumber($du, 0.0)) return self::number(0.0);
            $outer = match ($node[2]) {
                'sin' => ['function', $u, 'cos'],
                'cos' => self::negate(['function', $u, 'sin']),
                'exp' => ['function', $u, 'exp'],
                'log' => self::operation('/', self::number(1.0), $u),
                'sqrt' => self::operation('/', self::number(1.0),
                    self::operation('*', self::number(2.0), ['function', $u, 'sqrt'])),
            };
            return self::operation('*', $outer, $du);
        }

        $v = $node[2];
        $dv = self::differentiate($v, $variable);
        return match ($op) {
            '+', '-' => self::operation($op, $du, $dv),
            '*' => self::operation('+', self::operation('*', $du, $v), self::operation('*', $u, $dv)),
            '/' => self::operation('/',
                self::operation('-', self::operation('*', $du, $v), self::operation('*', $u, $dv)),
                self::power($v, 2)),
        };
    }

    private static function value(array $node, float $x, float $y, float $z = 0.0): float
    {
        $op = $node[0];
        if ($op === 'number') return $node[1];
        if ($op === 'variable') return match ($node[1]) { 'x' => $x, 'y' => $y, default => $z };
        $u = self::value($node[1], $x, $y, $z);
        if ($op === 'negate') return -$u;
        if ($op === 'power') {
            if ($u == 0.0 && $node[2] < 0) throw new DomainException('A negative power of zero is undefined.');
            $answer = pow($u, $node[2]);
        } elseif ($op === 'function') {
            if ($node[2] === 'log' && $u <= 0.0) throw new DomainException('log/ln needs a positive argument.');
            if ($node[2] === 'sqrt' && $u < 0.0) throw new DomainException('sqrt needs a nonnegative argument.');
            $answer = match ($node[2]) {
                'sin' => sin($u), 'cos' => cos($u), 'exp' => exp($u),
                'log' => log($u), 'sqrt' => sqrt($u),
            };
        } else {
            $v = self::value($node[2], $x, $y, $z);
            if ($op === '/' && $v == 0.0) throw new DomainException('Division by zero in the expression or derivative.');
            $answer = match ($op) {
                '+' => $u + $v, '-' => $u - $v, '*' => $u * $v, '/' => $u / $v,
            };
        }
        if (!is_finite($answer)) throw new DomainException('The expression or derivative exceeds the finite numerical range.');
        return (float)$answer;
    }

    private static function checkSize(array $node, int &$count, int $depth = 0): void
    {
        if (++$count > self::MAX_NODES || $depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('Expression derivatives are too complex. Simplify the equation or lower the order.');
        }
        foreach (array_slice($node, 1) as $child) {
            if (is_array($child)) self::checkSize($child, $count, $depth + 1);
        }
    }

    private static function render(array $node, bool $latex): string
    {
        $op = $node[0];
        if ($op === 'number') {
            $text = $node[1] == 0.0 ? '0' : json_encode($node[1], JSON_THROW_ON_ERROR);
            if ($latex && preg_match('/^(.+)[eE]([+-]?\d+)$/', $text, $parts)) {
                return $parts[1].'\\times 10^{'.(int)$parts[2].'}';
            }
            return $text;
        }
        if ($op === 'variable') return $node[1];
        $u = self::render($node[1], $latex);
        $wrap = static fn(string $s): string => $latex ? '\\left('.$s.'\\right)' : '('.$s.')';
        if ($op === 'negate') return '-'.$wrap($u);
        if ($op === 'power') return $latex ? $wrap($u).'^{'.$node[2].'}' : $wrap($u).'^('.$node[2].')';
        if ($op === 'function') {
            if (!$latex) return $node[2].'('.$u.')';
            return match ($node[2]) {
                'sqrt' => '\\sqrt{'.$u.'}', 'exp' => 'e^{'.$u.'}',
                'log' => '\\ln'.$wrap($u),
                default => '\\'.$node[2].$wrap($u),
            };
        }
        $v = self::render($node[2], $latex);
        if ($latex && $op === '/') return '\\frac{'.$u.'}{'.$v.'}';
        $symbol = $latex && $op === '*' ? '\\cdot' : $op;
        return $wrap($u.' '.$symbol.' '.$v);
    }
}

/** Internal parser. Application code should use OdeExpression::parse(). */
final class OdeExpressionParser
{
    private array $tokens = [];
    private int $position = 0;
    private int $depth = 0;

    public function __construct(string $source, private bool $withSlope = false)
    {
        if (strlen($source) > 240) throw new InvalidArgumentException('Use an expression of at most 240 bytes.');
        $source = strtolower(str_replace(['−', '×', '÷', '²', '³'], ['-', '*', '/', '^2', '^3'], $source));
        if (str_contains($source, '=')) throw new InvalidArgumentException('Enter only f(x,y), such as x+y; leave out dy/dx=.');
        for ($i = 0, $length = strlen($source); $i < $length;) {
            $rest = substr($source, $i);
            if (preg_match('/^\s+/', $rest, $match)) { $i += strlen($match[0]); continue; }
            if (preg_match('/^(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?/', $rest, $match)) {
                $value = (float)$match[0];
                if (!is_finite($value)) throw new InvalidArgumentException('Numeric constants must be finite.');
                $this->tokens[] = ['number', $value];
                $i += strlen($match[0]);
            } elseif (preg_match('/^[a-z_]+/', $rest, $match)) {
                $this->tokens[] = ['identifier', $match[0]];
                $i += strlen($match[0]);
            } elseif (str_contains('+-*/^()', $source[$i])) {
                $this->tokens[] = [$source[$i++]];
            } else {
                throw new InvalidArgumentException('Unsupported symbol. Use numbers, x, y and the documented operators/functions.');
            }
            if (count($this->tokens) > 200) throw new InvalidArgumentException('Expression contains too many tokens.');
        }
    }

    public function parse(): array
    {
        if (!$this->tokens) throw new InvalidArgumentException('Enter f(x,y).');
        $tree = $this->sum();
        if ($this->position !== count($this->tokens)) throw new InvalidArgumentException('Unexpected input. Use * for multiplication.');
        return $tree;
    }

    private function is(string $type): bool
    {
        return ($this->tokens[$this->position][0] ?? null) === $type;
    }

    private function take(string $type): array
    {
        if (!$this->is($type)) throw new InvalidArgumentException('Expected '.$type.'. Check parentheses and multiplication signs.');
        return $this->tokens[$this->position++];
    }

    private function sum(): array
    {
        $tree = $this->product();
        while ($this->is('+') || $this->is('-')) {
            $op = $this->tokens[$this->position++][0];
            $tree = [$op, $tree, $this->product()];
        }
        return $tree;
    }

    private function product(): array
    {
        $tree = $this->unary();
        while ($this->is('*') || $this->is('/')) {
            $op = $this->tokens[$this->position++][0];
            $tree = [$op, $tree, $this->unary()];
        }
        return $tree;
    }

    private function unary(): array
    {
        if (++$this->depth > 32) throw new InvalidArgumentException('Expression nesting is too deep.');
        try {
            if ($this->is('+')) { $this->position++; return $this->unary(); }
            if ($this->is('-')) { $this->position++; return ['negate', $this->unary()]; }
            return $this->power();
        } finally {
            $this->depth--;
        }
    }

    private function power(): array
    {
        $base = $this->primary();
        if (!$this->is('^')) return $base;
        $this->position++;
        $exponent = $this->unary();
        $sign = 1;
        while ($exponent[0] === 'negate') { $sign *= -1; $exponent = $exponent[1]; }
        if ($exponent[0] !== 'number') throw new InvalidArgumentException('Use a literal integer power, such as x^2 or y^(-1). Use sqrt() for square roots.');
        $n = $sign * $exponent[1];
        if (floor($n) !== $n || abs($n) > 12) throw new InvalidArgumentException('Input powers must be integers from -12 to 12.');
        return ['power', $base, (int)$n];
    }

    private function primary(): array
    {
        if ($this->is('number')) return $this->take('number');
        if ($this->is('identifier')) {
            $name = $this->take('identifier')[1];
            if ($name === 'x' || $name === 'y' || ($this->withSlope && $name === 'z')) return ['variable', $name];
            if ($name === 'pi' || $name === 'e') return ['number', $name === 'pi' ? M_PI : M_E];
            if (!in_array($name, ['sin', 'cos', 'exp', 'log', 'ln', 'sqrt'], true)) {
                throw new InvalidArgumentException('Unsupported name: '.$name.'. Allowed functions: sin, cos, exp, log, ln, sqrt.');
            }
            $this->take('(');
            $argument = $this->sum();
            $this->take(')');
            return ['function', $argument, $name === 'ln' ? 'log' : $name];
        }
        $this->take('(');
        $tree = $this->sum();
        $this->take(')');
        return $tree;
    }
}

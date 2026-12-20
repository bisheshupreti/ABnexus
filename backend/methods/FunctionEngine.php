<?php
declare(strict_types=1);

/** Base for engines that take a function f(x) typed by the student. */
abstract class FunctionEngine extends Engine
{
    protected static function functionField(string $key = 'f', string $label = 'Function f(x)'): array
    {
        return self::textField($key, $label, 'Write 2*x, x^3, sin(x), exp(-x^2). Functions: sin, cos, tan, asin, acos, atan, sqrt, log/ln, exp, abs.') + ['data_type' => 'FUNCTION'];
    }

    protected static function ast(string $source): array
    {
        return (new Expression($source))->ast();
    }

    /** f(x) as a finite number, or a DomainException that names the failing point. */
    protected static function at(array $ast, float $x): float
    {
        $v = Expression::value($ast, $x);
        if (!is_finite($v))
            throw new DomainException('f(x) is not defined at x = ' . self::fmt($x) . '. Choose an interval or point where the function is defined.');
        return $v;
    }

    /** Runs the calculation, turning an undefined function value into an ordinary failed result. */
    public function solve(array $q): array
    {
        try {
            return $this->compute($q);
        } catch (DomainException $e) {
            return $this->failure($e->getMessage());
        }
    }

    abstract protected function compute(array $q): array;

    protected function check(array $q): array
    {
        self::ast($q['f']);
        return $q;
    }

    /** Python/C preamble that defines f. */
    protected static function pyFunction(array $q): string
    {
        return "import math\nimport sys\n\n\ndef f(x):\n    return " . CodeSamples::expression(self::ast($q['f']), 'Python') . "\n\n\n";
    }

    protected static function cFunction(array $q): string
    {
        return "#include <stdio.h>\n#include <math.h>\n\ndouble f(double x) { return " . CodeSamples::expression(self::ast($q['f']), 'C') . "; }\n\n";
    }
}

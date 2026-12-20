<?php
declare(strict_types=1);

/** Polynomial helpers. Coefficients run from the constant term upwards: [c0, c1, c2, ...]. */
final class Polynomial
{
    /** Value by Horner's rule. */
    public static function value(array $c, float $x): float
    {
        $v = 0.0;
        for ($i = count($c) - 1; $i >= 0; $i--)
            $v = $v * $x + $c[$i];
        return $v;
    }

    /** Value of a Newton-form polynomial c0 + c1(x−n0) + c2(x−n0)(x−n1) + … */
    public static function newtonValue(array $c, array $nodes, float $x): float
    {
        $v = $c[count($c) - 1];
        for ($i = count($c) - 2; $i >= 0; $i--)
            $v = $v * ($x - $nodes[$i]) + $c[$i];
        return $v;
    }

    /** Monomial coefficients of a Newton-form polynomial. */
    public static function fromNewton(array $c, array $nodes): array
    {
        $p = [$c[count($c) - 1]];
        for ($k = count($c) - 2; $k >= 0; $k--) {
            $next = array_fill(0, count($p) + 1, 0.0);
            foreach ($p as $i => $v) {
                $next[$i + 1] += $v;
                $next[$i] -= $v * $nodes[$k];
            }
            $next[0] += $c[$k];
            $p = $next;
        }
        return $p;
    }

    /** Product of (x − r) over the given roots. */
    public static function fromRoots(array $roots): array
    {
        $p = [1.0];
        foreach ($roots as $r) {
            $next = array_fill(0, count($p) + 1, 0.0);
            foreach ($p as $i => $v) {
                $next[$i + 1] += $v;
                $next[$i] -= $v * $r;
            }
            $p = $next;
        }
        return $p;
    }

    public static function scale(array $c, float $k): array
    {
        return array_map(static fn($v) => $v * $k, $c);
    }

    public static function add(array $a, array $b): array
    {
        $out = [];
        for ($i = 0, $n = max(count($a), count($b)); $i < $n; $i++)
            $out[$i] = ($a[$i] ?? 0.0) + ($b[$i] ?? 0.0);
        return $out;
    }

    /** TeX for display, such as 1+x^{3}; tiny coefficients left by rounding are dropped. */
    public static function tex(array $c, string $name = 'P'): string
    {
        $scale = max(1.0, max(array_map('abs', $c)));
        $out = '';
        foreach ($c as $i => $v) {
            if (abs($v) <= 1e-9 * $scale)
                continue;
            $mag = rtrim(rtrim(number_format(abs($v), 6, '.', ''), '0'), '.');
            $power = $i === 0 ? '' : ($i === 1 ? 'x' : 'x^{' . $i . '}');
            $term = ($mag === '1' && $i > 0) ? $power : $mag . $power;
            $out .= ($out === '' ? ($v < 0 ? '-' : '') : ($v < 0 ? '-' : '+')) . $term;
        }
        return $name . '(x)=' . ($out === '' ? '0' : $out);
    }
}

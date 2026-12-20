<?php
declare(strict_types=1);

/** Shared behaviour for interpolation engines: a table of (x, y) points and one value to estimate. */
abstract class InterpolationEngine extends Engine
{
    public const MAX_POINTS = 10;

    public function family(): string
    {
        return 'Interpolation';
    }

    /** Extra rules on the x values, such as equal spacing. Throw InvalidArgumentException to reject. */
    protected function nodeRules(array $x): void
    {
    }

    public function fields(): array
    {
        return [
            self::textField('xs', 'x values', 'Separate the numbers with spaces. Use 2 to ' . self::MAX_POINTS . ' points.') + ['data_type' => 'VECTOR'],
            self::textField('ys', 'y values', 'One y value for each x value.') + ['data_type' => 'VECTOR'],
            self::numberField('x', 'Estimate f at x'),
        ];
    }

    protected function check(array $q): array
    {
        $this->points($q);
        return $q;
    }

    protected function points(array $q): array
    {
        $x = Matrix::parseList($q['xs'], 'x values', 2, self::MAX_POINTS);
        $y = Matrix::parseList($q['ys'], 'y values', 2, self::MAX_POINTS);
        if (count($x) !== count($y))
            throw new InvalidArgumentException('Give the same number of x and y values.');
        foreach ($x as $i => $v)
            for ($j = $i + 1; $j < count($x); $j++)
                if (abs($v - $x[$j]) < 1e-12)
                    throw new InvalidArgumentException('The x values must all be different.');
        $this->nodeRules($x);
        return [$x, $y];
    }

    public function describe(array $q): string
    {
        return count(Matrix::parseList($q['xs'], 'x values', 2, self::MAX_POINTS)) . ' points, estimate at x = ' . $q['x'];
    }

    public function stdinHelp(): string
    {
        return 'n, then the n x values, then the n y values, then the x to estimate';
    }

    public function stdin(array $q): string
    {
        [$x, $y] = $this->points($q);
        return count($x) . "\n" . self::line($x) . self::line($y) . self::line([(float) $q['x']]);
    }

    protected function report(float $value, array $x, array $blocks, array $rows, array $columns, array $labels, array $data = []): array
    {
        if (!is_finite($value))
            return $this->failure('The result left the finite numerical range.');
        return [
            'status' => 'converged',
            'message' => 'Estimated f(' . self::fmt((float) $this->at) . ') ≈ ' . self::fmt($value) . '.',
            'iterations' => 0,
            'rows' => $rows,
            'columns' => $columns,
            'column_labels' => $labels,
            'answer' => [$value],
            'data' => ['value' => $value] + $data,
            'blocks' => $blocks,
        ];
    }

    protected float $at = 0.0;

    protected function outsideNote(array $x, float $at): array
    {
        $inside = $at >= min($x) && $at <= max($x);
        return Blocks::text('Is this an interpolation?', $inside
            ? 'The point lies inside the table, from ' . self::fmt(min($x)) . ' to ' . self::fmt(max($x)) . ', so this is true interpolation and the estimate is as reliable as the polynomial fits the underlying function.'
            : 'The point lies outside the table, from ' . self::fmt(min($x)) . ' to ' . self::fmt(max($x)) . ', so this is extrapolation. Polynomials can drift quickly beyond the data; treat the estimate with caution.');
    }

    /** The data points, the interpolating curve and the estimated point on one chart. */
    protected function curve(array $x, array $y, callable $f, float $at, float $value, array $extraTraces = []): array
    {
        $lo = min($x);
        $hi = max($x);
        $pad = max(($hi - $lo) * 0.15, 1e-9);
        $a = min($lo - $pad, $at);
        $b = max($hi + $pad, $at);
        [$cx, $cy] = Blocks::sample($f, $a, $b, 200);
        return Blocks::plot('Interpolating polynomial', array_merge($extraTraces, [
            Blocks::line('P(x)', $cx, $cy, '#087e76'),
            Blocks::points('Data', $x, $y, '#172f50'),
            Blocks::points('Estimate', [$at], [$value], '#d87a39', 12),
        ]), ['xaxis' => ['title' => 'x'], 'yaxis' => ['title' => 'y']]);
    }

    protected static function pyRead(): string
    {
        return "import sys\n\ndata = sys.stdin.read().split()\nn = int(data[0])\nx = list(map(float, data[1:1 + n]))\ny = list(map(float, data[1 + n:1 + 2 * n]))\nt = float(data[1 + 2 * n])\n";
    }

    protected static function cRead(): string
    {
        return <<<'C'
#include <stdio.h>

#define MAXN 10

int main(void) {
    int n;
    double x[MAXN], y[MAXN], t;
    if (scanf("%d", &n) != 1 || n < 2 || n > MAXN) return 1;
    for (int i = 0; i < n; i++) if (scanf("%lf", &x[i]) != 1) return 1;
    for (int i = 0; i < n; i++) if (scanf("%lf", &y[i]) != 1) return 1;
    if (scanf("%lf", &t) != 1) return 1;

C;
    }
}

<?php
declare(strict_types=1);

/** Lagrange interpolation: a weighted sum of basis polynomials that are 1 at one node and 0 at the others. */
final class Lagrange extends InterpolationEngine
{
    private const COLORS = ['#087e76', '#172f50', '#d87a39', '#7a5aa6', '#b5384d', '#4f8a2b', '#c49a1a', '#5d6b7a', '#2a7fb8', '#8a5a2b'];

    public function key(): string
    {
        return 'lagrange';
    }

    public function name(): string
    {
        return 'Lagrange Interpolation';
    }

    public function defaults(): array
    {
        return ['xs' => '1 2 4', 'ys' => '1 4 16', 'x' => 3];
    }

    public function solve(array $q): array
    {
        [$x, $y] = $this->points($q);
        $at = $this->at = (float) $q['x'];
        $n = count($x);
        $basis = [];
        $rows = $table = [];
        $sum = 0.0;
        $poly = [];
        foreach ($x as $i => $xi) {
            $others = array_values(array_diff_key($x, [$i => 1]));
            $denominator = 1.0;
            $numerator = 1.0;
            foreach ($others as $xj) {
                $denominator *= $xi - $xj;
                $numerator *= $at - $xj;
            }
            $value = $numerator / $denominator;
            $sum += $y[$i] * $value;
            $coefficients = Polynomial::scale(Polynomial::fromRoots($others), 1 / $denominator);
            $basis[$i] = $coefficients;
            $poly = Polynomial::add($poly, Polynomial::scale($coefficients, $y[$i]));
            $table[] = [$i + 1, $xi, $y[$i], $value, $y[$i] * $value];
            $rows[] = ['n' => $i + 1, 'L' => $value, 'term' => $y[$i] * $value];
        }
        $lo = min($x);
        $hi = max($x);
        $pad = max(($hi - $lo) * 0.15, 1e-9);
        $traces = [];
        foreach ($basis as $i => $c) {
            [$bx, $by] = Blocks::sample(static fn($t) => Polynomial::value($c, $t), $lo - $pad, $hi + $pad, 120);
            $traces[] = Blocks::line('L' . self::sub($i + 1) . '(x)', $bx, $by, self::COLORS[$i % 10], ['line' => ['color' => self::COLORS[$i % 10], 'width' => 1.4, 'dash' => 'dot']]);
        }
        $blocks = [
            Blocks::metrics('Result', ['Estimate f(' . self::fmt($at) . ')' => $sum, 'Degree of the polynomial' => $n - 1, 'Sum of the basis values (should be 1)' => array_sum(array_column($rows, 'L'))]),
            $this->outsideNote($x, $at),
            Blocks::table('Basis polynomials at x = ' . self::fmt($at), ['i', 'xᵢ', 'yᵢ', 'Lᵢ(x)', 'yᵢ·Lᵢ(x)'], $table),
            Blocks::math('The same polynomial in x', Polynomial::tex($poly)),
            Blocks::steps('How the method works', [
                ['title' => 'Build one basis polynomial per point', 'text' => 'Each Lᵢ equals 1 at its own node xᵢ and 0 at every other node.', 'math' => 'L_i(x)=\\prod_{j\\ne i}\\frac{x-x_j}{x_i-x_j}'],
                ['title' => 'Weight by the data', 'text' => 'Multiply each basis polynomial by the y value at its node.', 'math' => 'y_iL_i(x)'],
                ['title' => 'Add them up', 'text' => 'The sum passes through every data point, and the basis values always add up to 1.', 'math' => 'P(x)=\\sum_{i=0}^{n}y_iL_i(x)'],
            ]),
            $this->curve($x, $y, static fn($t) => Polynomial::value($poly, $t), $at, $sum, $traces),
        ];
        return $this->report($sum, $x, $blocks, $rows, ['L', 'term'], ['L' => 'L_i(x)', 'term' => 'y_iL_i(x)'], ['polynomial' => $poly]);
    }

    protected function python(array $q): string
    {
        return self::pyRead() . <<<'PY'
result = 0.0
for i in range(n):
    term = y[i]
    for j in range(n):
        if j != i:
            term *= (t - x[j]) / (x[i] - x[j])
    result += term
print(f"{result:.12g}")

PY;
    }

    protected function c(array $q): string
    {
        return self::cRead() . <<<'C'
    double result = 0;
    for (int i = 0; i < n; i++) {
        double term = y[i];
        for (int j = 0; j < n; j++)
            if (j != i) term *= (t - x[j]) / (x[i] - x[j]);
        result += term;
    }
    printf("%.12g\n", result);
    return 0;
}

C;
    }
}

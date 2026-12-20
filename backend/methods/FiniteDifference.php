<?php
declare(strict_types=1);

/** Newton's forward and backward difference formulas for equally spaced x values. */
abstract class FiniteDifference extends InterpolationEngine
{
    abstract protected function forward(): bool;

    protected function nodeRules(array $x): void
    {
        $h = $x[1] - $x[0];
        if ($h <= 0)
            throw new InvalidArgumentException('List the x values in increasing order.');
        for ($i = 1; $i < count($x); $i++)
            if (abs(($x[$i] - $x[$i - 1]) - $h) > 1e-9 * max(1.0, abs($h)))
                throw new InvalidArgumentException('These formulas need equally spaced x values. Use Newton’s divided differences or Lagrange for uneven spacing.');
    }

    public function defaults(): array
    {
        return ['xs' => '0 1 2 3 4', 'ys' => '1 2 9 28 65', 'x' => $this->forward() ? 0.5 : 3.5];
    }

    /** levels[k][i] = k-th difference starting at (forward) or ending at (backward) index i. */
    private static function levels(array $y): array
    {
        $levels = [$y];
        for ($k = 1; $k < count($y); $k++)
            $levels[$k] = array_map(static fn($i) => $levels[$k - 1][$i + 1] - $levels[$k - 1][$i], range(0, count($y) - $k - 1));
        return $levels;
    }

    public function solve(array $q): array
    {
        [$x, $y] = $this->points($q);
        $at = $this->at = (float) $q['x'];
        $n = count($x);
        $h = $x[1] - $x[0];
        $fwd = $this->forward();
        $levels = self::levels($y);
        $anchor = $fwd ? $x[0] : $x[$n - 1];
        $p = ($at - $anchor) / $h;
        $symbol = $fwd ? 'Δ' : '∇';

        $factor = 1.0;
        $sum = 0.0;
        $terms = [];
        $diffs = [];
        $nodes = [];
        $coefficients = [];
        for ($k = 0; $k < $n; $k++) {
            if ($k > 0)
                $factor *= ($fwd ? $p - ($k - 1) : $p + ($k - 1)) / $k;
            $d = $fwd ? $levels[$k][0] : $levels[$k][$n - 1 - $k];
            $term = $d * $factor;
            $sum += $term;
            $terms[] = [$k, $d, $factor, $term, $sum];
            $diffs[] = $d;
            $nodes[] = $fwd ? $x[0] + $k * $h : $x[$n - 1] - $k * $h;
        }
        $scale = 1.0;
        foreach ($diffs as $k => $d) {
            $scale = $k === 0 ? 1.0 : $scale * $k * $h;
            $coefficients[] = $d / $scale;
        }

        $table = $rows = [];
        $columns = $labels = [];
        for ($k = 1; $k < $n; $k++) {
            $columns[] = 'd' . $k;
            $labels['d' . $k] = ($fwd ? '\\Delta^{' : '\\nabla^{') . $k . '}y';
        }
        foreach ($x as $i => $xi) {
            $line = [$xi, $y[$i]];
            $row = ['n' => $i + 1];
            for ($k = 1; $k < $n; $k++) {
                $index = $fwd ? $i : $i - $k;
                $has = $index >= 0 && $index < count($levels[$k]) && ($fwd ? $i <= $n - 1 - $k : $i >= $k);
                $line[] = $has ? $levels[$k][$index] : '';
                $row['d' . $k] = $has ? $levels[$k][$index] : null;
            }
            $table[] = $line;
            $rows[] = $row;
        }

        $head = ['x', 'y'];
        for ($k = 1; $k < $n; $k++)
            $head[] = $symbol . ($k > 1 ? self::sub($k) : '') . 'y';
        $poly = Polynomial::fromNewton($coefficients, $nodes);
        $blocks = [
            Blocks::metrics('Result', ['Step size h' => $h, ($fwd ? 'u = (x − x₀) / h' : 'v = (x − xₙ) / h') => $p, 'Estimate f(' . self::fmt($at) . ')' => $sum]),
            $this->outsideNote($x, $at),
            Blocks::table($fwd ? 'Forward difference table' : 'Backward difference table', $head, $table),
            Blocks::table('Terms of the formula', ['k', $symbol . 'ᵏy used', 'Coefficient ' . ($fwd ? 'u(u−1)…/k!' : 'v(v+1)…/k!'), 'Term', 'Running total'], $terms),
            Blocks::math('The same polynomial in x', Polynomial::tex($poly)),
            Blocks::steps('How the method works', $this->steps()),
            $this->curve($x, $y, static fn($t) => Polynomial::newtonValue($coefficients, $nodes, $t), $at, $sum),
        ];
        return $this->report($sum, $x, $blocks, $rows, $columns, $labels, ['polynomial' => $poly]);
    }

    private function steps(): array
    {
        $fwd = $this->forward();
        return [
            ['title' => 'Build the difference table', 'text' => $fwd ? 'Subtract each y from the one below it, then repeat on the new column until a single entry is left.' : 'Subtract each y from the one below it, then repeat on the new column. The backward formula reads the entries along the last row.', 'math' => $fwd ? '\\Delta y_i=y_{i+1}-y_i' : '\\nabla y_i=y_i-y_{i-1}'],
            ['title' => 'Measure the position', 'text' => $fwd ? 'Express the target as a number of steps u beyond the first point.' : 'Express the target as a number of steps v from the last point (negative when the target is inside the table).', 'math' => $fwd ? 'u=\\frac{x-x_0}{h}' : 'v=\\frac{x-x_n}{h}'],
            ['title' => 'Add the terms', 'text' => $fwd ? 'Each term multiplies a forward difference from the top row by a growing product of u.' : 'Each term multiplies a backward difference from the bottom row by a growing product of v.', 'math' => $fwd ? 'P(x)=y_0+u\\Delta y_0+\\frac{u(u-1)}{2!}\\Delta^2y_0+\\cdots' : 'P(x)=y_n+v\\nabla y_n+\\frac{v(v+1)}{2!}\\nabla^2y_n+\\cdots'],
        ];
    }

    protected function python(array $q): string
    {
        $fwd = $this->forward();
        $setup = $fwd ? "u = (t - x[0]) / h\nresult, term = y[0], 1.0\n" : "u = (t - x[-1]) / h\nresult, term = y[-1], 1.0\n";
        $update = $fwd ? "    term *= (u - (k - 1)) / k\n    result += term * diff[0]\n" : "    term *= (u + (k - 1)) / k\n    result += term * diff[-1]\n";
        return self::pyRead() . "h = x[1] - x[0]\n" . $setup . <<<PY
diff = y[:]
for k in range(1, n):
    diff = [diff[i + 1] - diff[i] for i in range(len(diff) - 1)]
$update
print(f"{result:.12g}")

PY;
    }

    protected function c(array $q): string
    {
        $fwd = $this->forward();
        $setup = $fwd ? "    double h = x[1] - x[0], u = (t - x[0]) / h, result = y[0], term = 1;\n" : "    double h = x[1] - x[0], u = (t - x[n - 1]) / h, result = y[n - 1], term = 1;\n";
        $update = $fwd ? "        term *= (u - (k - 1)) / k;\n        result += term * y[0];\n" : "        term *= (u + (k - 1)) / k;\n        result += term * y[n - k - 1];\n";
        return self::cRead() . $setup . <<<C
    for (int k = 1; k < n; k++) {
        for (int i = 0; i < n - k; i++) y[i] = y[i + 1] - y[i];
$update    }
    printf("%.12g\\n", result);
    return 0;
}

C;
    }
}

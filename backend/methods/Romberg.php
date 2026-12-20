<?php
declare(strict_types=1);

/** Romberg integration: trapezoidal estimates with halving steps, sharpened by Richardson extrapolation. */
final class Romberg extends FunctionEngine
{
    public function key(): string
    {
        return 'romberg';
    }

    public function name(): string
    {
        return 'Romberg Integration';
    }

    public function family(): string
    {
        return 'Numerical Integration';
    }

    public function defaults(): array
    {
        return ['f' => '4/(1+x^2)', 'a' => 0, 'b' => 1, 'levels' => 4];
    }

    public function fields(): array
    {
        return [
            self::functionField(),
            self::numberField('a', 'Lower limit a'),
            self::numberField('b', 'Upper limit b'),
            self::numberField('levels', 'Rows in the table', ['min' => 1, 'max' => 8, 'step' => 1, 'integer' => true, 'help' => 'Row k uses 2^(k−1) subintervals, so 8 rows means up to 128.']),
        ];
    }

    protected function check(array $q): array
    {
        parent::check($q);
        if ($q['b'] <= $q['a'])
            throw new InvalidArgumentException('The upper limit b must be larger than the lower limit a.');
        return $q;
    }

    public function describe(array $q): string
    {
        return '∫ ' . $q['f'] . ' dx from ' . $q['a'] . ' to ' . $q['b'] . ', ' . $q['levels'] . ' rows';
    }

    public function stdinHelp(): string
    {
        return 'a b rows';
    }

    public function stdin(array $q): string
    {
        return self::line([(float) $q['a'], (float) $q['b'], $q['levels']]);
    }

    protected function compute(array $q): array
    {
        $ast = self::ast($q['f']);
        [$a, $b, $m] = [(float) $q['a'], (float) $q['b'], $q['levels']];
        $R = [];
        $h = $b - $a;
        $R[0][0] = $h * (self::at($ast, $a) + self::at($ast, $b)) / 2;
        for ($k = 1; $k < $m; $k++) {
            $h /= 2;
            $s = 0.0;
            for ($i = 1; $i <= 2 ** ($k - 1); $i++)
                $s += self::at($ast, $a + (2 * $i - 1) * $h);
            $R[$k][0] = $R[$k - 1][0] / 2 + $h * $s;
            for ($j = 1; $j <= $k; $j++)
                $R[$k][$j] = (4 ** $j * $R[$k][$j - 1] - $R[$k - 1][$j - 1]) / (4 ** $j - 1);
        }
        $best = $R[$m - 1][$m - 1];
        if (!is_finite($best))
            return $this->failure('The result left the finite numerical range.');

        $columns = $labels = $head = [];
        $table = $rows = [];
        for ($j = 0; $j < $m; $j++) {
            $columns[] = 'r' . ($j + 1);
            $labels['r' . ($j + 1)] = 'R_{n,' . ($j + 1) . '}';
            $head[] = $j === 0 ? 'Trapezoid' : 'Order ' . (2 * $j + 2);
        }
        foreach ($R as $k => $line) {
            $row = ['n' => $k + 1];
            $cells = [2 ** $k];
            for ($j = 0; $j < $m; $j++) {
                $row['r' . ($j + 1)] = $line[$j] ?? null;
                $cells[] = $line[$j] ?? '';
            }
            $rows[] = $row;
            $table[] = $cells;
        }
        $diagonal = [];
        for ($k = 0; $k < $m; $k++)
            $diagonal[] = $R[$k][$k];
        $change = $m > 1 ? abs($R[$m - 1][$m - 1] - $R[$m - 2][$m - 2]) : null;
        $blocks = [
            Blocks::metrics('Result', ['Integral estimate' => $best, 'Subintervals in the last row' => 2 ** ($m - 1)] + ($change === null ? [] : ['Change from the previous diagonal entry' => $change])),
            Blocks::text('How accurate is it?', $change === null ? 'One row is just the trapezoidal rule. Add rows to see the extrapolation improve the estimate.' : 'The last two diagonal entries differ by ' . sprintf('%.3g', $change) . ', which is a practical measure of the remaining error. Each extra row roughly squares the accuracy for smooth functions.'),
            Blocks::table('Romberg table', array_merge(['Subintervals'], $head), $table),
            Blocks::math('Extrapolation formula', 'R_{k,j}=\\frac{4^{j}R_{k,j-1}-R_{k-1,j-1}}{4^{j}-1}'),
            Blocks::steps('How the method works', [
                ['title' => 'Start with trapezoids', 'text' => 'The first column holds trapezoidal estimates with 1, 2, 4, 8, … subintervals. Each one reuses all the earlier function values and only adds the new midpoints.', 'math' => 'R_{k,0}=\\tfrac12R_{k-1,0}+h_k\\sum f(\\text{new midpoints})'],
                ['title' => 'Cancel the leading error', 'text' => 'The trapezoidal error is a series in powers of h². Combining two neighbouring estimates in the right proportion removes the h² term and leaves a rule that is accurate to order h⁴.', 'math' => 'R_{k,1}=\\frac{4R_{k,0}-R_{k-1,0}}{3}'],
                ['title' => 'Repeat on each column', 'text' => 'Every new column removes the next power of h², so accuracy climbs by two orders per column. The bottom-right entry is the best estimate.', 'math' => 'R_{k,j}=\\frac{4^{j}R_{k,j-1}-R_{k-1,j-1}}{4^{j}-1}'],
            ]),
            Blocks::plot('Diagonal estimates', [Blocks::line('R(k,k)', range(1, $m), $diagonal, '#087e76', ['mode' => 'lines+markers'])], ['xaxis' => ['title' => 'Row k'], 'yaxis' => ['title' => 'Estimate']]),
        ];
        return [
            'status' => 'converged',
            'message' => 'Integral estimate ' . self::fmt($best) . ' from a ' . $m . '-row Romberg table.',
            'iterations' => 0,
            'rows' => $rows,
            'columns' => $columns,
            'column_labels' => $labels,
            'answer' => [$best],
            'data' => ['table' => $R, 'integral' => $best],
            'blocks' => $blocks,
        ];
    }

    protected function python(array $q): string
    {
        return self::pyFunction($q) . <<<'PY'
a, b, m = sys.stdin.read().split()
a, b, m = float(a), float(b), int(m)
R = [[0.0] * m for _ in range(m)]
h = b - a
R[0][0] = h * (f(a) + f(b)) / 2
for k in range(1, m):
    h /= 2
    s = sum(f(a + (2 * i - 1) * h) for i in range(1, 2 ** (k - 1) + 1))
    R[k][0] = R[k - 1][0] / 2 + h * s
    for j in range(1, k + 1):
        R[k][j] = (4 ** j * R[k][j - 1] - R[k - 1][j - 1]) / (4 ** j - 1)
print(f"{R[m - 1][m - 1]:.12g}")

PY;
    }

    protected function c(array $q): string
    {
        return self::cFunction($q) . <<<'C'
#define MAXM 8

int main(void) {
    double a, b, R[MAXM][MAXM];
    int m;
    if (scanf("%lf %lf %d", &a, &b, &m) != 3 || m < 1 || m > MAXM) return 1;
    double h = b - a;
    R[0][0] = h * (f(a) + f(b)) / 2;
    for (int k = 1; k < m; k++) {
        h /= 2;
        double s = 0;
        for (int i = 1; i <= (1 << (k - 1)); i++) s += f(a + (2 * i - 1) * h);
        R[k][0] = R[k - 1][0] / 2 + h * s;
        double power = 1;
        for (int j = 1; j <= k; j++) {
            power *= 4;
            R[k][j] = (power * R[k][j - 1] - R[k - 1][j - 1]) / (power - 1);
        }
    }
    printf("%.12g\n", R[m - 1][m - 1]);
    return 0;
}

C;
    }
}

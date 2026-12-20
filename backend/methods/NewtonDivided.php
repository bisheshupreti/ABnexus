<?php
declare(strict_types=1);

/** Newton's divided-difference interpolation; the x values may be unevenly spaced and in any order. */
final class NewtonDivided extends InterpolationEngine
{
    public function key(): string
    {
        return 'newton_divided';
    }

    public function name(): string
    {
        return 'Newton’s Divided Difference Interpolation';
    }

    public function defaults(): array
    {
        return ['xs' => '1 2 4 5', 'ys' => '2 9 65 126', 'x' => 3];
    }

    public function solve(array $q): array
    {
        [$x, $y] = $this->points($q);
        $at = $this->at = (float) $q['x'];
        $n = count($x);
        $levels = [$y];
        for ($k = 1; $k < $n; $k++)
            for ($i = 0; $i < $n - $k; $i++)
                $levels[$k][$i] = ($levels[$k - 1][$i + 1] - $levels[$k - 1][$i]) / ($x[$i + $k] - $x[$i]);
        $coefficients = array_map(static fn($level) => $level[0], $levels);

        $sum = 0.0;
        $product = 1.0;
        $terms = [];
        foreach ($coefficients as $k => $c) {
            if ($k > 0)
                $product *= $at - $x[$k - 1];
            $sum += $c * $product;
            $terms[] = [$k, $c, $product, $c * $product, $sum];
        }

        $columns = $labels = $head = [];
        $head = ['x', 'f[xᵢ]'];
        for ($k = 1; $k < $n; $k++) {
            $columns[] = 'd' . $k;
            $labels['d' . $k] = 'f[' . implode(',', array_fill(0, $k + 1, '\\cdot')) . ']';
            $head[] = 'Order ' . $k;
        }
        $table = $rows = [];
        foreach ($x as $i => $xi) {
            $line = [$xi, $y[$i]];
            $row = ['n' => $i + 1];
            for ($k = 1; $k < $n; $k++) {
                $has = $i < $n - $k;
                $line[] = $has ? $levels[$k][$i] : '';
                $row['d' . $k] = $has ? $levels[$k][$i] : null;
            }
            $table[] = $line;
            $rows[] = $row;
        }
        $nodes = array_slice($x, 0, $n - 1);
        $poly = Polynomial::fromNewton($coefficients, $nodes);
        $blocks = [
            Blocks::metrics('Result', ['Estimate f(' . self::fmt($at) . ')' => $sum, 'Degree of the polynomial' => $n - 1]),
            $this->outsideNote($x, $at),
            Blocks::table('Divided difference table', $head, $table),
            Blocks::table('Terms of the formula', ['k', 'f[x₀,…,xₖ]', '∏(x − xⱼ)', 'Term', 'Running total'], $terms),
            Blocks::math('The same polynomial in x', Polynomial::tex($poly)),
            Blocks::steps('How the method works', [
                ['title' => 'Start from the y values', 'text' => 'The zeroth divided differences are the data themselves.', 'math' => 'f[x_i]=y_i'],
                ['title' => 'Divide the differences', 'text' => 'Each new column subtracts neighbours and divides by the span of x values they cover, so uneven spacing is handled automatically.', 'math' => 'f[x_i,\\dots,x_{i+k}]=\\frac{f[x_{i+1},\\dots,x_{i+k}]-f[x_i,\\dots,x_{i+k-1}]}{x_{i+k}-x_i}'],
                ['title' => 'Use the top row as coefficients', 'text' => 'The first entry of each column is a coefficient. Adding a data point only adds one more term; nothing already computed changes.', 'math' => 'P(x)=f[x_0]+f[x_0,x_1](x-x_0)+f[x_0,x_1,x_2](x-x_0)(x-x_1)+\\cdots'],
            ]),
            $this->curve($x, $y, static fn($t) => Polynomial::newtonValue($coefficients, $nodes, $t), $at, $sum),
        ];
        return $this->report($sum, $x, $blocks, $rows, $columns, $labels, ['polynomial' => $poly]);
    }

    protected function python(array $q): string
    {
        return self::pyRead() . <<<'PY'
coef = y[:]
for k in range(1, n):
    for i in range(n - 1, k - 1, -1):
        coef[i] = (coef[i] - coef[i - 1]) / (x[i] - x[i - k])
result = coef[-1]
for i in range(n - 2, -1, -1):
    result = result * (t - x[i]) + coef[i]
print(f"{result:.12g}")

PY;
    }

    protected function c(array $q): string
    {
        return self::cRead() . <<<'C'
    double coef[MAXN];
    for (int i = 0; i < n; i++) coef[i] = y[i];
    for (int k = 1; k < n; k++)
        for (int i = n - 1; i >= k; i--)
            coef[i] = (coef[i] - coef[i - 1]) / (x[i] - x[i - k]);
    double result = coef[n - 1];
    for (int i = n - 2; i >= 0; i--) result = result * (t - x[i]) + coef[i];
    printf("%.12g\n", result);
    return 0;
}

C;
    }
}

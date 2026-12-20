<?php
declare(strict_types=1);

/** Least-squares curve fitting: linear, quadratic, exponential, power and logarithmic models. */
final class LeastSquares extends Engine
{
    private const MODELS = [
        'linear' => ['name' => 'Linear', 'form' => 'y = a + bx', 'tex' => 'y=a+bx', 'degree' => 1],
        'quadratic' => ['name' => 'Quadratic', 'form' => 'y = a + bx + cx²', 'tex' => 'y=a+bx+cx^2', 'degree' => 2],
        'exponential' => ['name' => 'Exponential', 'form' => 'y = a·e^(bx)', 'tex' => 'y=ae^{bx}', 'degree' => 1],
        'power' => ['name' => 'Power', 'form' => 'y = a·x^b', 'tex' => 'y=ax^{b}', 'degree' => 1],
        'logarithmic' => ['name' => 'Logarithmic', 'form' => 'y = a + b·ln x', 'tex' => 'y=a+b\\ln x', 'degree' => 1],
    ];
    public const MAX_POINTS = 12;

    public function key(): string
    {
        return 'least_squares';
    }

    public function name(): string
    {
        return 'Least Squares Method';
    }

    public function family(): string
    {
        return 'Regression';
    }

    public function defaults(): array
    {
        return ['model' => 'linear', 'xs' => '1 2 3 4 5', 'ys' => '2.2 2.8 3.6 4.5 5.1', 'x' => 6];
    }

    public function fields(): array
    {
        $options = [];
        foreach (self::MODELS as $key => $m)
            $options[] = ['value' => $key, 'label' => $m['name'] . ': ' . $m['form']];
        return [
            ['key' => 'model', 'label' => 'Model', 'type' => 'select', 'options' => $options, 'help' => 'Exponential and power fits need y > 0; power and logarithmic fits also need x > 0.'],
            self::textField('xs', 'x values', 'Separate the numbers with spaces. Use up to ' . self::MAX_POINTS . ' points.') + ['data_type' => 'VECTOR'],
            self::textField('ys', 'y values', 'One y value for each x value.') + ['data_type' => 'VECTOR'],
            self::numberField('x', 'Predict y at x'),
        ];
    }

    public function stdinHelp(): string
    {
        return 'n, then the n x values, then the n y values';
    }

    protected function check(array $q): array
    {
        $this->data($q);
        return $q;
    }

    private function data(array $q): array
    {
        $x = Matrix::parseList($q['xs'], 'x values', 2, self::MAX_POINTS);
        $y = Matrix::parseList($q['ys'], 'y values', 2, self::MAX_POINTS);
        if (count($x) !== count($y))
            throw new InvalidArgumentException('Give the same number of x and y values.');
        $m = $q['model'];
        if (count($x) < self::MODELS[$m]['degree'] + 1)
            throw new InvalidArgumentException('This model needs at least ' . (self::MODELS[$m]['degree'] + 1) . ' points.');
        if (in_array($m, ['exponential', 'power'], true) && min($y) <= 0)
            throw new InvalidArgumentException('The ' . $m . ' model needs every y value to be positive.');
        if (in_array($m, ['power', 'logarithmic'], true) && min($x) <= 0)
            throw new InvalidArgumentException('The ' . $m . ' model needs every x value to be positive.');
        if (count(array_unique(array_map(static fn($v) => (string) round($v, 12), $x))) < self::MODELS[$m]['degree'] + 1)
            throw new InvalidArgumentException('Use more distinct x values for this model.');
        return [$x, $y];
    }

    public function describe(array $q): string
    {
        return self::MODELS[$q['model']]['name'] . ' fit of ' . count(Matrix::parseList($q['xs'], 'x values', 2, self::MAX_POINTS)) . ' points';
    }

    public function stdin(array $q): string
    {
        [$x, $y] = $this->data($q);
        return count($x) . "\n" . self::line($x) . self::line($y);
    }

    /** The straight-line (or polynomial) problem actually solved: the data after any logarithm. */
    private static function transform(string $model, array $x, array $y): array
    {
        return [
            in_array($model, ['power', 'logarithmic'], true) ? array_map('log', $x) : $x,
            in_array($model, ['exponential', 'power'], true) ? array_map('log', $y) : $y,
        ];
    }

    private static function predict(string $model, array $p, float $x): float
    {
        return match ($model) {
            'linear' => $p[0] + $p[1] * $x,
            'quadratic' => $p[0] + $p[1] * $x + $p[2] * $x * $x,
            'exponential' => $p[0] * exp($p[1] * $x),
            'power' => $x > 0 ? $p[0] * $x ** $p[1] : NAN,
            'logarithmic' => $x > 0 ? $p[0] + $p[1] * log($x) : NAN,
        };
    }

    public function solve(array $q): array
    {
        [$x, $y] = $this->data($q);
        $model = $q['model'];
        $meta = self::MODELS[$model];
        $n = count($x);
        $m = $meta['degree'] + 1;
        [$X, $Y] = self::transform($model, $x, $y);

        $sums = array_fill(0, 2 * $m - 1, 0.0);
        $rhs = array_fill(0, $m, 0.0);
        foreach ($X as $k => $xk)
            for ($i = 0; $i < 2 * $m - 1; $i++) {
                $sums[$i] += $xk ** $i;
                if ($i < $m)
                    $rhs[$i] += $Y[$k] * $xk ** $i;
            }
        $normal = [];
        for ($i = 0; $i < $m; $i++)
            for ($j = 0; $j < $m; $j++)
                $normal[$i][$j] = $sums[$i + $j];
        $c = Matrix::solve($normal, $rhs);
        if ($c === null || !Matrix::allFinite($c))
            return $this->failure('The normal equations are singular, so the data do not determine this model. Add more distinct x values.');
        $params = in_array($model, ['exponential'], true) || $model === 'power' ? [exp($c[0]), $c[1]] : $c;

        $fitted = array_map(fn($v) => self::predict($model, $params, $v), $x);
        $mean = array_sum($y) / $n;
        $sse = array_sum(array_map(static fn($a, $b) => ($a - $b) ** 2, $y, $fitted));
        $sst = array_sum(array_map(static fn($a) => ($a - $mean) ** 2, $y));
        $r2 = $sst > 0 ? 1 - $sse / $sst : null;
        $at = (float) $q['x'];
        $prediction = self::predict($model, $params, $at);

        $letters = ['a', 'b', 'c'];
        $coefficients = [];
        foreach ($params as $i => $v)
            $coefficients[$letters[$i]] = $v;

        $columns = ['X', 'Y', 'XY', 'X2'];
        if ($model === 'quadratic')
            $columns = ['X', 'Y', 'X2', 'X3', 'X4', 'XY', 'X2Y'];
        $rows = $table = [];
        $totals = array_fill_keys($columns, 0.0);
        foreach ($X as $i => $xi) {
            $row = ['n' => $i + 1];
            foreach ($columns as $col)
                $row[$col] = match ($col) {
                    'X' => $xi, 'Y' => $Y[$i], 'XY' => $xi * $Y[$i], 'X2' => $xi ** 2,
                    'X3' => $xi ** 3, 'X4' => $xi ** 4, 'X2Y' => $xi ** 2 * $Y[$i],
                };
            foreach ($columns as $col)
                $totals[$col] += $row[$col];
            $rows[] = $row;
            $table[] = array_values($row);
        }
        $table[] = array_merge(['Σ'], array_values($totals));
        $labels = ['X' => $this->axisTex($model, 'x'), 'Y' => $this->axisTex($model, 'y'), 'XY' => 'XY', 'X2' => 'X^2', 'X3' => 'X^3', 'X4' => 'X^4', 'X2Y' => 'X^2Y'];

        $fit = [];
        foreach ($x as $i => $xi)
            $fit[] = [$i + 1, $xi, $y[$i], $fitted[$i], $y[$i] - $fitted[$i]];
        $lo = min($x);
        $hi = max($x);
        $pad = max(($hi - $lo) * 0.1, 1e-9);
        $from = in_array($model, ['power', 'logarithmic'], true) ? max($lo - $pad, $lo * 0.5, 1e-9) : $lo - $pad;
        [$cx, $cy] = Blocks::sample(fn($t) => self::predict($model, $params, $t), min($from, $at > 0 || !in_array($model, ['power', 'logarithmic'], true) ? $at : $from), max($hi + $pad, $at));
        $blocks = [
            Blocks::metrics('Fitted model', $coefficients + ['R² (goodness of fit)' => $r2 ?? 'undefined (all y equal)', 'Root-mean-square error' => sqrt($sse / $n), 'Prediction at x = ' . $this->num($at) => is_finite($prediction) ? $prediction : 'undefined']),
            Blocks::math('Equation', $this->equationTex($model, $params)),
            Blocks::text('How to read the fit', 'R² close to 1 means the curve explains almost all the variation in y. ' . ($model === 'exponential' || $model === 'power' ? 'The parameters come from a straight-line fit to the logarithms, which is the standard textbook method; R² and the errors below are measured on the original y values.' : 'Residuals are the data minus the fitted values; a good model leaves them small and without a pattern.')),
            Blocks::table('Sums table (' . ($model === 'quadratic' ? 'for the quadratic normal equations' : 'for the straight-line normal equations') . ')', array_merge(['n'], $columns), $table),
            Blocks::matrices('Normal equations', [
                ['title' => 'Coefficient matrix', 'note' => 'Built from the sums of powers of X.', 'values' => $normal],
                ['title' => 'Right-hand side', 'note' => 'Built from the sums of X^k·Y.', 'values' => array_map(static fn($v) => [$v], $rhs)],
            ]),
            Blocks::table('Fit quality', ['n', 'x', 'y', 'Fitted', 'Residual'], $fit),
            Blocks::steps('How the method works', $this->steps($model)),
            Blocks::plot('Data and fitted curve', [
                Blocks::line($meta['form'], $cx, $cy, '#087e76'),
                Blocks::points('Data', $x, $y, '#172f50'),
                Blocks::points('Prediction', [$at], [is_finite($prediction) ? $prediction : null], '#d87a39', 12),
            ], ['xaxis' => ['title' => 'x'], 'yaxis' => ['title' => 'y']]),
        ];
        return [
            'status' => 'converged',
            'message' => $meta['name'] . ' fit: ' . $meta['form'] . ($r2 === null ? '.' : ' with R² = ' . sprintf('%.4f', $r2) . '.'),
            'residual' => sqrt($sse / $n),
            'iterations' => 0,
            'rows' => $rows,
            'columns' => $columns,
            'column_labels' => $labels,
            'answer' => $params,
            'data' => ['parameters' => $params, 'r2' => $r2, 'sse' => $sse],
            'blocks' => $blocks,
        ];
    }

    private function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.') ?: '0';
    }

    private function axisTex(string $model, string $axis): string
    {
        $log = ($axis === 'x' && in_array($model, ['power', 'logarithmic'], true)) || ($axis === 'y' && in_array($model, ['exponential', 'power'], true));
        return $log ? '\\ln ' . $axis : $axis;
    }

    private function equationTex(string $model, array $p): string
    {
        $f = fn($v) => $this->num($v);
        $sign = fn($v) => ($v < 0 ? '-' : '+') . $this->num(abs($v));
        return match ($model) {
            'linear' => 'y=' . $f($p[0]) . $sign($p[1]) . 'x',
            'quadratic' => 'y=' . $f($p[0]) . $sign($p[1]) . 'x' . $sign($p[2]) . 'x^2',
            'exponential' => 'y=' . $f($p[0]) . 'e^{' . $f($p[1]) . 'x}',
            'power' => 'y=' . $f($p[0]) . 'x^{' . $f($p[1]) . '}',
            'logarithmic' => 'y=' . $f($p[0]) . $sign($p[1]) . '\\ln x',
        };
    }

    private function steps(string $model): array
    {
        $linearized = [
            'exponential' => ['Take logarithms', 'Taking ln of both sides turns the curve into a straight line in x.', '\\ln y=\\ln a+bx'],
            'power' => ['Take logarithms', 'Taking ln of both sides turns the curve into a straight line in ln x.', '\\ln y=\\ln a+b\\ln x'],
            'logarithmic' => ['Substitute X = ln x', 'Replacing x with its logarithm makes the model a straight line in X.', 'y=a+bX'],
        ];
        $steps = [];
        if (isset($linearized[$model]))
            $steps[] = ['title' => $linearized[$model][0], 'text' => $linearized[$model][1], 'math' => $linearized[$model][2]];
        $steps[] = ['title' => 'Minimise the squared error', 'text' => 'Choose the parameters that make the total of the squared vertical gaps as small as possible.', 'math' => 'S=\\sum_{i=1}^{n}\\left(Y_i-\\hat Y_i\\right)^2'];
        $steps[] = ['title' => 'Write the normal equations', 'text' => 'Setting each partial derivative of S to zero gives a small linear system built from the sums in the table.', 'math' => $model === 'quadratic' ? '\\begin{aligned}na+b\\sum X+c\\sum X^2&=\\sum Y\\\\a\\sum X+b\\sum X^2+c\\sum X^3&=\\sum XY\\\\a\\sum X^2+b\\sum X^3+c\\sum X^4&=\\sum X^2Y\\end{aligned}' : '\\begin{aligned}na+b\\sum X&=\\sum Y\\\\a\\sum X+b\\sum X^2&=\\sum XY\\end{aligned}'];
        $steps[] = ['title' => 'Solve and report', 'text' => (in_array($model, ['exponential', 'power'], true) ? 'Solve for the line, then undo the logarithm with a = e^(intercept). ' : 'Solve the system for the coefficients. ') . 'R² compares the leftover error with the spread of the data.', 'math' => 'R^2=1-\\frac{\\sum(y_i-\\hat y_i)^2}{\\sum(y_i-\\bar y)^2}'];
        return $steps;
    }

    protected function python(array $q): string
    {
        $model = $q['model'];
        $tx = in_array($model, ['power', 'logarithmic'], true) ? 'math.log(v)' : 'v';
        $ty = in_array($model, ['exponential', 'power'], true) ? 'math.log(v)' : 'v';
        $m = self::MODELS[$model]['degree'] + 1;
        $out = in_array($model, ['exponential', 'power'], true) ? "c[0] = math.exp(c[0])\n" : '';
        return <<<PY
import math
import sys

data = sys.stdin.read().split()
n = int(data[0])
x = list(map(float, data[1:1 + n]))
y = list(map(float, data[1 + n:1 + 2 * n]))
X = [$tx for v in x]
Y = [$ty for v in y]

# Normal equations for a polynomial of degree m - 1
m = $m
a = [[sum(v ** (i + j) for v in X) for j in range(m)] + [sum(Y[k] * X[k] ** i for k in range(n))] for i in range(m)]
for k in range(m):
    p = max(range(k, m), key=lambda r: abs(a[r][k]))
    a[k], a[p] = a[p], a[k]
    for r in range(k + 1, m):
        f = a[r][k] / a[k][k]
        a[r] = [u - f * w for u, w in zip(a[r], a[k])]
c = [0.0] * m
for i in range(m - 1, -1, -1):
    c[i] = (a[i][m] - sum(a[i][j] * c[j] for j in range(i + 1, m))) / a[i][i]
{$out}print(" ".join(f"{v:.12g}" for v in c))

PY;
    }

    protected function c(array $q): string
    {
        $model = $q['model'];
        $tx = in_array($model, ['power', 'logarithmic'], true) ? 'log(x[i])' : 'x[i]';
        $ty = in_array($model, ['exponential', 'power'], true) ? 'log(y[i])' : 'y[i]';
        $m = self::MODELS[$model]['degree'] + 1;
        $out = in_array($model, ['exponential', 'power'], true) ? "    c[0] = exp(c[0]);\n" : '';
        return <<<C
#include <stdio.h>
#include <math.h>

#define MAXN 12

int main(void) {
    int n, m = $m;
    double x[MAXN], y[MAXN], X[MAXN], Y[MAXN], a[3][4], c[3];
    if (scanf("%d", &n) != 1 || n < 2 || n > MAXN) return 1;
    for (int i = 0; i < n; i++) if (scanf("%lf", &x[i]) != 1) return 1;
    for (int i = 0; i < n; i++) if (scanf("%lf", &y[i]) != 1) return 1;
    for (int i = 0; i < n; i++) { X[i] = $tx; Y[i] = $ty; }

    for (int i = 0; i < m; i++) {
        for (int j = 0; j <= m; j++) a[i][j] = 0;
        for (int k = 0; k < n; k++) {
            for (int j = 0; j < m; j++) a[i][j] += pow(X[k], i + j);
            a[i][m] += Y[k] * pow(X[k], i);
        }
    }
    for (int k = 0; k < m; k++) {
        int p = k;
        for (int r = k + 1; r < m; r++) if (fabs(a[r][k]) > fabs(a[p][k])) p = r;
        for (int j = 0; j <= m; j++) { double t = a[k][j]; a[k][j] = a[p][j]; a[p][j] = t; }
        for (int r = k + 1; r < m; r++) {
            double f = a[r][k] / a[k][k];
            for (int j = k; j <= m; j++) a[r][j] -= f * a[k][j];
        }
    }
    for (int i = m - 1; i >= 0; i--) {
        double s = a[i][m];
        for (int j = i + 1; j < m; j++) s -= a[i][j] * c[j];
        c[i] = s / a[i][i];
    }
$out    for (int i = 0; i < m; i++) printf(i ? " %.12g" : "%.12g", c[i]);
    printf("\\n");
    return 0;
}

C;
    }
}

<?php
declare(strict_types=1);

/** Forward elimination to an upper-triangular system, then back substitution. */
final class GaussElimination extends LinearSystem
{
    public function key(): string
    {
        return 'gauss';
    }

    public function name(): string
    {
        return 'Gauss Elimination';
    }

    protected function extraFields(): array
    {
        return [self::pivotingField()];
    }

    protected function extraDefaults(): array
    {
        return ['pivoting' => 'partial'];
    }

    protected function run(array $A, array $b, array $q): array
    {
        $n = count($A);
        $m = Matrix::augment($A, $b);
        $limit = Matrix::pivotLimit($A);
        $partial = $q['pivoting'] === 'partial';
        $stages = [['title' => 'Augmented matrix [A | b]', 'note' => '', 'values' => $m]];
        $firstMultiplier = [];
        $sign = 1;
        for ($k = 0; $k < $n - 1; $k++) {
            $ops = [];
            $p = $partial ? self::pivotRow($m, $k, $k) : $k;
            if ($p !== $k) {
                [$m[$k], $m[$p]] = [$m[$p], $m[$k]];
                $sign = -$sign;
                $ops[] = 'R' . ($k + 1) . ' ↔ R' . ($p + 1);
            }
            if (abs($m[$k][$k]) <= $limit)
                return $this->singular($q['pivoting']);
            for ($i = $k + 1; $i < $n; $i++) {
                $f = $m[$i][$k] / $m[$k][$k];
                if ($i === $k + 1)
                    $firstMultiplier[$k] = $f;
                if ($f == 0.0)
                    continue;
                for ($j = $k; $j <= $n; $j++)
                    $m[$i][$j] -= $f * $m[$k][$j];
                $m[$i][$k] = 0.0;
                $ops[] = 'R' . ($i + 1) . ' ← R' . ($i + 1) . ' − (' . self::fmt($f) . ')·R' . ($k + 1);
            }
            $stages[] = ['title' => 'Step ' . ($k + 1) . ': clear column ' . ($k + 1), 'note' => $ops ? implode(';  ', $ops) : 'Nothing to eliminate in this column.', 'values' => $m];
        }
        if (abs($m[$n - 1][$n - 1]) <= $limit)
            return $this->singular($q['pivoting']);

        $x = array_fill(0, $n, 0.0);
        $back = [];
        for ($i = $n - 1; $i >= 0; $i--) {
            $s = 0.0;
            for ($j = $i + 1; $j < $n; $j++)
                $s += $m[$i][$j] * $x[$j];
            $x[$i] = ($m[$i][$n] - $s) / $m[$i][$i];
            $back[] = [$i + 1, $m[$i][$i], $x[$i]];
        }
        $det = $sign;
        $rows = [];
        for ($i = 0; $i < $n; $i++) {
            $det *= $m[$i][$i];
            $rows[] = ['n' => $i + 1, 'pivot' => $m[$i][$i], 'm' => $firstMultiplier[$i] ?? null, 'x' => $x[$i]];
        }
        $blocks = [
            Blocks::matrices('Forward elimination', $stages),
            Blocks::table('Back substitution', ['Unknown', 'Pivot uᵢᵢ', 'Value'], array_map(static fn($r) => ['x' . self::sub($r[0]), $r[1], $r[2]], $back)),
            Blocks::steps('How the method works', [
                ['title' => 'Eliminate below each pivot', 'text' => 'Use the pivot row to clear every entry beneath it. Each row operation keeps the solution unchanged.', 'math' => 'R_i \\leftarrow R_i-m_{ik}R_k,\\qquad m_{ik}=\\frac{a_{ik}}{a_{kk}}'],
                ['title' => 'Read the triangular system', 'text' => 'After the last step every entry below the diagonal is zero, so the last equation has one unknown.'],
                ['title' => 'Substitute backwards', 'text' => 'Solve the last equation first, then move up one row at a time.', 'math' => 'x_i=\\frac{1}{u_{ii}}\\left(c_i-\\sum_{j=i+1}^{n}u_{ij}x_j\\right)'],
            ]),
        ];
        return $this->report($A, $b, $x, $blocks, $rows, ['pivot', 'm', 'x'], ['pivot' => 'u_{nn}', 'm' => 'm_{n+1,n}', 'x' => 'x_n'], $det);
    }

    protected function python(array $q): string
    {
        $pivot = $q['pivoting'] === 'partial'
            ? "    p = max(range(k, n), key=lambda i: abs(a[i][k]))\n    a[k], a[p] = a[p], a[k]\n"
            : '';
        return self::pyHeader() . self::pyReadSystem() . <<<PY

# Forward elimination
for k in range(n - 1):
$pivot    for i in range(k + 1, n):
        m = a[i][k] / a[k][k]
        for j in range(k, n + 1):
            a[i][j] -= m * a[k][j]

# Back substitution
x = [0.0] * n
for i in range(n - 1, -1, -1):
    s = sum(a[i][j] * x[j] for j in range(i + 1, n))
    x[i] = (a[i][n] - s) / a[i][i]
print(" ".join(f"{v:.12g}" for v in x))

PY;
    }

    protected function c(array $q): string
    {
        $pivot = $q['pivoting'] === 'partial'
            ? "        int p = k;\n        for (int i = k + 1; i < n; i++) if (fabs(a[i][k]) > fabs(a[p][k])) p = i;\n        for (int j = 0; j <= n; j++) { double t = a[k][j]; a[k][j] = a[p][j]; a[p][j] = t; }\n"
            : '';
        return self::cReadSystem() . <<<C
    for (int k = 0; k < n - 1; k++) {
$pivot        for (int i = k + 1; i < n; i++) {
            double m = a[i][k] / a[k][k];
            for (int j = k; j <= n; j++) a[i][j] -= m * a[k][j];
        }
    }
    for (int i = n - 1; i >= 0; i--) {
        double s = 0;
        for (int j = i + 1; j < n; j++) s += a[i][j] * x[j];
        x[i] = (a[i][n] - s) / a[i][i];
    }

C . self::cPrintSolution();
    }
}

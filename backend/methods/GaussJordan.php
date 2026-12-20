<?php
declare(strict_types=1);

/** Reduces [A | b] all the way to [I | x] so that the solution can be read off directly. */
final class GaussJordan extends LinearSystem
{
    public function key(): string
    {
        return 'gauss_jordan';
    }

    public function name(): string
    {
        return 'Gauss-Jordan Elimination';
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
        $pivots = [];
        $sign = 1;
        for ($k = 0; $k < $n; $k++) {
            $ops = [];
            $p = $partial ? self::pivotRow($m, $k, $k) : $k;
            if ($p !== $k) {
                [$m[$k], $m[$p]] = [$m[$p], $m[$k]];
                $sign = -$sign;
                $ops[] = 'R' . ($k + 1) . ' ↔ R' . ($p + 1);
            }
            $pivot = $m[$k][$k];
            if (abs($pivot) <= $limit)
                return $this->singular($q['pivoting']);
            $pivots[$k] = $pivot;
            for ($j = $k; $j <= $n; $j++)
                $m[$k][$j] /= $pivot;
            $m[$k][$k] = 1.0;
            $ops[] = 'R' . ($k + 1) . ' ← R' . ($k + 1) . ' ÷ ' . self::fmt($pivot);
            for ($i = 0; $i < $n; $i++) {
                if ($i === $k || $m[$i][$k] == 0.0)
                    continue;
                $f = $m[$i][$k];
                for ($j = $k; $j <= $n; $j++)
                    $m[$i][$j] -= $f * $m[$k][$j];
                $m[$i][$k] = 0.0;
                $ops[] = 'R' . ($i + 1) . ' ← R' . ($i + 1) . ' − (' . self::fmt($f) . ')·R' . ($k + 1);
            }
            $stages[] = ['title' => 'Step ' . ($k + 1) . ': make column ' . ($k + 1) . ' a unit column', 'note' => implode(';  ', $ops), 'values' => $m];
        }
        $x = array_column($m, $n);
        $det = $sign;
        $rows = [];
        foreach ($pivots as $k => $pv) {
            $det *= $pv;
            $rows[] = ['n' => $k + 1, 'pivot' => $pv, 'x' => $x[$k]];
        }
        $blocks = [
            Blocks::matrices('Reduction to [I | x]', $stages),
            Blocks::steps('How the method works', [
                ['title' => 'Normalise the pivot row', 'text' => 'Divide the pivot row by the pivot so the pivot becomes 1.', 'math' => 'R_k\\leftarrow \\frac{R_k}{a_{kk}}'],
                ['title' => 'Clear the whole column', 'text' => 'Subtract multiples of the pivot row from every other row, above and below, so the column becomes a unit column.', 'math' => 'R_i\\leftarrow R_i-a_{ik}R_k\\quad(i\\ne k)'],
                ['title' => 'Read the answer', 'text' => 'When the left block is the identity matrix, the right-hand column is the solution. No back substitution is needed.', 'math' => '[A\\mid b]\\;\\longrightarrow\\;[I\\mid x]'],
            ]),
        ];
        return $this->report($A, $b, $x, $blocks, $rows, ['pivot', 'x'], ['pivot' => 'a_{nn}', 'x' => 'x_n'], $det);
    }

    protected function python(array $q): string
    {
        $pivot = $q['pivoting'] === 'partial'
            ? "    p = max(range(k, n), key=lambda i: abs(a[i][k]))\n    a[k], a[p] = a[p], a[k]\n"
            : '';
        return self::pyHeader() . self::pyReadSystem() . <<<PY

for k in range(n):
$pivot    pivot = a[k][k]
    a[k] = [v / pivot for v in a[k]]
    for i in range(n):
        if i != k:
            f = a[i][k]
            a[i] = [vi - f * vk for vi, vk in zip(a[i], a[k])]
print(" ".join(f"{a[i][n]:.12g}" for i in range(n)))

PY;
    }

    protected function c(array $q): string
    {
        $pivot = $q['pivoting'] === 'partial'
            ? "        int p = k;\n        for (int i = k + 1; i < n; i++) if (fabs(a[i][k]) > fabs(a[p][k])) p = i;\n        for (int j = 0; j <= n; j++) { double t = a[k][j]; a[k][j] = a[p][j]; a[p][j] = t; }\n"
            : '';
        return self::cReadSystem() . <<<C
    for (int k = 0; k < n; k++) {
$pivot        double pivot = a[k][k];
        for (int j = 0; j <= n; j++) a[k][j] /= pivot;
        for (int i = 0; i < n; i++) {
            if (i == k) continue;
            double f = a[i][k];
            for (int j = 0; j <= n; j++) a[i][j] -= f * a[k][j];
        }
    }
    for (int i = 0; i < n; i++) x[i] = a[i][n];

C . self::cPrintSolution();
    }
}

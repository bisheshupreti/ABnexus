<?php
declare(strict_types=1);

/** Doolittle factorisation PA = LU (L has a unit diagonal), then two triangular solves. */
final class LuDecomposition extends LinearSystem
{
    public function key(): string
    {
        return 'lu';
    }

    public function name(): string
    {
        return 'LU Decomposition';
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
        $limit = Matrix::pivotLimit($A);
        $partial = $q['pivoting'] === 'partial';
        $U = $A;
        $L = array_fill(0, $n, array_fill(0, $n, 0.0));
        $perm = range(0, $n - 1);
        $sign = 1;
        for ($k = 0; $k < $n; $k++) {
            $p = $partial ? self::pivotRow($U, $k, $k) : $k;
            if ($p !== $k) {
                [$U[$k], $U[$p]] = [$U[$p], $U[$k]];
                [$perm[$k], $perm[$p]] = [$perm[$p], $perm[$k]];
                for ($j = 0; $j < $k; $j++)
                    [$L[$k][$j], $L[$p][$j]] = [$L[$p][$j], $L[$k][$j]];
                $sign = -$sign;
            }
            if (abs($U[$k][$k]) <= $limit)
                return $this->singular($q['pivoting']);
            for ($i = $k + 1; $i < $n; $i++) {
                $f = $U[$i][$k] / $U[$k][$k];
                $L[$i][$k] = $f;
                for ($j = $k; $j < $n; $j++)
                    $U[$i][$j] -= $f * $U[$k][$j];
                $U[$i][$k] = 0.0;
            }
        }
        for ($i = 0; $i < $n; $i++)
            $L[$i][$i] = 1.0;
        $pb = array_map(static fn($i) => $b[$i], $perm);
        $y = array_fill(0, $n, 0.0);
        for ($i = 0; $i < $n; $i++) {
            $s = 0.0;
            for ($j = 0; $j < $i; $j++)
                $s += $L[$i][$j] * $y[$j];
            $y[$i] = $pb[$i] - $s;
        }
        $x = array_fill(0, $n, 0.0);
        for ($i = $n - 1; $i >= 0; $i--) {
            $s = 0.0;
            for ($j = $i + 1; $j < $n; $j++)
                $s += $U[$i][$j] * $x[$j];
            $x[$i] = ($y[$i] - $s) / $U[$i][$i];
        }
        $P = [];
        $PA = [];
        foreach ($perm as $i => $source) {
            $P[$i] = array_fill(0, $n, 0.0);
            $P[$i][$source] = 1.0;
            $PA[$i] = $A[$source];
        }
        $det = $sign;
        $rows = [];
        for ($i = 0; $i < $n; $i++) {
            $det *= $U[$i][$i];
            $rows[] = ['n' => $i + 1, 'l' => $i > 0 ? $L[$i][$i - 1] : null, 'u' => $U[$i][$i], 'y' => $y[$i], 'x' => $x[$i]];
        }
        $blocks = [
            Blocks::matrices('The factorisation PA = LU', [
                ['title' => 'Permutation matrix P', 'note' => $partial ? 'Records the row swaps made by partial pivoting.' : 'No pivoting was used, so P is the identity matrix.', 'values' => $P],
                ['title' => 'Lower triangular L', 'note' => 'The multipliers sit below a unit diagonal.', 'values' => $L],
                ['title' => 'Upper triangular U', 'note' => 'The result of forward elimination.', 'values' => $U],
                ['title' => 'Check: L·U', 'note' => 'Agrees with PA to ' . sprintf('%.2g', Matrix::distance(Matrix::product($L, $U), $PA)) . '.', 'values' => Matrix::product($L, $U)],
            ]),
            Blocks::table('The two triangular solves', ['Unknown', 'Forward: y from Ly = Pb', 'Backward: x from Ux = y'], array_map(static fn($i) => ['x' . self::sub($i + 1), $y[$i], $x[$i]], range(0, $n - 1))),
            Blocks::steps('How the method works', [
                ['title' => 'Factorise once', 'text' => 'Elimination produces U. The multipliers used along the way are stored as the entries of L.', 'math' => 'PA=LU'],
                ['title' => 'Solve Ly = Pb forwards', 'text' => 'L is lower triangular with ones on the diagonal, so each y needs only the values already found.', 'math' => 'y_i=(Pb)_i-\\sum_{j<i}l_{ij}y_j'],
                ['title' => 'Solve Ux = y backwards', 'text' => 'U is upper triangular, so start at the last row and work upwards.', 'math' => 'x_i=\\frac{1}{u_{ii}}\\left(y_i-\\sum_{j>i}u_{ij}x_j\\right)'],
            ]),
        ];
        return $this->report($A, $b, $x, $blocks, $rows, ['l', 'u', 'y', 'x'], ['l' => 'l_{n,n-1}', 'u' => 'u_{nn}', 'y' => 'y_n', 'x' => 'x_n'], $det);
    }

    protected function python(array $q): string
    {
        $pivot = $q['pivoting'] === 'partial'
            ? "    p = max(range(k, n), key=lambda i: abs(u[i][k]))\n    u[k], u[p] = u[p], u[k]\n    perm[k], perm[p] = perm[p], perm[k]\n    l[k][:k], l[p][:k] = l[p][:k], l[k][:k]\n"
            : '';
        return self::pyHeader() . self::pyReadSystem() . <<<PY
b = [row[n] for row in a]
u = [row[:n] for row in a]
l = [[0.0] * n for _ in range(n)]
perm = list(range(n))

# Factorise PA = LU
for k in range(n):
$pivot    for i in range(k + 1, n):
        l[i][k] = u[i][k] / u[k][k]
        for j in range(k, n):
            u[i][j] -= l[i][k] * u[k][j]
for i in range(n):
    l[i][i] = 1.0

# Forward substitution: L y = P b
y = [0.0] * n
for i in range(n):
    y[i] = b[perm[i]] - sum(l[i][j] * y[j] for j in range(i))

# Back substitution: U x = y
x = [0.0] * n
for i in range(n - 1, -1, -1):
    x[i] = (y[i] - sum(u[i][j] * x[j] for j in range(i + 1, n))) / u[i][i]
print(" ".join(f"{v:.12g}" for v in x))

PY;
    }

    protected function c(array $q): string
    {
        $pivot = $q['pivoting'] === 'partial'
            ? "        int p = k;\n        for (int i = k + 1; i < n; i++) if (fabs(u[i][k]) > fabs(u[p][k])) p = i;\n        for (int j = 0; j < n; j++) { double t = u[k][j]; u[k][j] = u[p][j]; u[p][j] = t; }\n        for (int j = 0; j < k; j++) { double t = l[k][j]; l[k][j] = l[p][j]; l[p][j] = t; }\n        int ti = perm[k]; perm[k] = perm[p]; perm[p] = ti;\n"
            : '';
        return self::cReadSystem() . <<<C
    double u[MAXN][MAXN], l[MAXN][MAXN] = {{0}}, y[MAXN];
    int perm[MAXN];
    for (int i = 0; i < n; i++) {
        perm[i] = i;
        for (int j = 0; j < n; j++) u[i][j] = a[i][j];
    }
    for (int k = 0; k < n; k++) {
$pivot        for (int i = k + 1; i < n; i++) {
            l[i][k] = u[i][k] / u[k][k];
            for (int j = k; j < n; j++) u[i][j] -= l[i][k] * u[k][j];
        }
    }
    for (int i = 0; i < n; i++) l[i][i] = 1.0;
    for (int i = 0; i < n; i++) {
        double s = 0;
        for (int j = 0; j < i; j++) s += l[i][j] * y[j];
        y[i] = a[perm[i]][n] - s;
    }
    for (int i = n - 1; i >= 0; i--) {
        double s = 0;
        for (int j = i + 1; j < n; j++) s += u[i][j] * x[j];
        x[i] = (y[i] - s) / u[i][i];
    }

C . self::cPrintSolution();
    }
}

<?php
declare(strict_types=1);

/** Shared driver for Jacobi and Gauss-Seidel: only the sweep (how one pass updates x) differs. */
abstract class IterativeLinear extends LinearSystem
{
    /** One full pass over the unknowns, returning the next estimate. */
    abstract protected function sweep(array $A, array $b, array $x): array;
    /** TeX of the update formula for the lesson card. */
    abstract protected function updateTex(): string;
    abstract protected function updateText(): string;
    abstract protected function pyLoop(): string;
    abstract protected function cLoop(): string;

    protected function extraFields(): array
    {
        return [
            self::vectorField('x0', 'Starting guess x⁽⁰⁾'),
            self::toleranceField(),
            self::limitField(),
        ];
    }

    protected function extraDefaults(): array
    {
        return ['x0' => '0 0 0 0', 'tolerance' => 1e-6, 'max_iterations' => 100];
    }

    public function defaults(): array
    {
        return ['A' => "10 -1 2 0\n-1 11 -1 3\n2 -1 10 -1\n0 3 -1 8", 'b' => '6 25 -11 15'] + $this->extraDefaults();
    }

    protected function check(array $q): array
    {
        $n = $this->size($q);
        $this->vector($q, 'b', 'right-hand side b', $n);
        $this->vector($q, 'x0', 'starting guess', $n);
        return $q;
    }

    public function stdinHelp(): string
    {
        return 'n tolerance max_iterations, then n rows of A, then b, then the starting guess';
    }

    public function stdin(array $q): string
    {
        $n = $this->size($q);
        return self::line([$n, (float) $q['tolerance'], $q['max_iterations']])
            . self::matrixLines($this->matrix($q))
            . self::line($this->vector($q, 'b', 'right-hand side b', $n))
            . self::line($this->vector($q, 'x0', 'starting guess', $n));
    }

    protected function run(array $A, array $b, array $q): array
    {
        $n = count($A);
        foreach ($A as $i => $row)
            if (abs($row[$i]) <= Matrix::pivotLimit($A))
                return $this->failure('Every diagonal entry must be nonzero. Reorder the equations so that no zero sits on the diagonal.');
        $x = $this->vector($q, 'x0', 'starting guess', $n);
        $rows = [];
        $status = 'max_iterations';
        $message = 'Iteration limit reached; convergence was not established.';
        for ($k = 1; $k <= $q['max_iterations']; $k++) {
            $next = $this->sweep($A, $b, $x);
            if (!Matrix::allFinite($next) || Matrix::normInf($next) > 1e12) {
                $status = 'failed';
                $message = 'The iteration diverged. This usually means the matrix is not diagonally dominant; reorder the equations or use a direct method.';
                break;
            }
            $error = Matrix::normInf(array_map(static fn($a, $c) => $a - $c, $next, $x));
            $row = ['n' => $k];
            foreach ($next as $i => $v)
                $row['x' . ($i + 1)] = $v;
            $rows[] = $row + ['error' => $error];
            $x = $next;
            if ($error <= $q['tolerance'] * max(1.0, Matrix::normInf($x))) {
                $status = 'converged';
                $message = 'Converged within the selected tolerance.';
                break;
            }
        }
        if (!$rows)
            return $this->failure($message);
        $residual = Matrix::residual($A, $x, $b);
        $names = self::unknowns($n);
        $solution = [];
        foreach ($x as $i => $v)
            $solution['x' . self::sub($i + 1)] = $v;
        $dominant = Matrix::diagonallyDominant($A);
        $columns = array_merge(array_keys($names), ['error']);
        $labels = ['error' => '\\varepsilon'];
        foreach (array_keys($names) as $i => $key)
            $labels[$key] = 'x_' . ($i + 1) . '^{(n)}';
        $blocks = [
            Blocks::metrics('Result', $solution + ['Residual ‖Ax − b‖∞' => $residual, 'Iterations' => count($rows), 'Last change' => $rows[array_key_last($rows)]['error']]),
            Blocks::text('Will this converge?', $dominant
                ? 'Every row is strictly diagonally dominant, so ' . $this->name() . ' is guaranteed to converge from any starting guess.'
                : 'The matrix is not strictly diagonally dominant. That is a sufficient condition, not a necessary one, so the iteration may still converge, but there is no guarantee. Reordering the equations can help.'),
            Blocks::steps('How one pass works', [
                ['title' => 'Solve each equation for its own unknown', 'text' => $this->updateText(), 'math' => $this->updateTex()],
                ['title' => 'Measure the change', 'text' => 'Compare the new estimate with the previous one using the largest absolute difference.', 'math' => '\\varepsilon_n=\\max_i\\left|x_i^{(n)}-x_i^{(n-1)}\\right|'],
                ['title' => 'Stop when the change is small', 'text' => 'The loop ends when the change falls below the tolerance (scaled by the size of the estimate) or the iteration limit is reached.'],
            ]),
            Blocks::table('Iteration table', array_merge(['n'], array_values($names), ['Error']), array_map(static fn($r) => array_values($r), $rows)),
            $this->componentPlot($rows, $n),
            Blocks::errorPlot($rows),
        ];
        return [
            'status' => $status,
            'message' => $message,
            'residual' => $residual,
            'iterations' => count($rows),
            'rows' => $rows,
            'columns' => $columns,
            'column_labels' => $labels,
            'answer' => $x,
            'data' => ['x' => $x, 'diagonally_dominant' => $dominant],
            'blocks' => $blocks,
        ];
    }

    private function componentPlot(array $rows, int $n): array
    {
        $palette = ['#087e76', '#172f50', '#d87a39', '#7a5aa6', '#b5384d', '#4f8a2b', '#c49a1a', '#5d6b7a'];
        $traces = [];
        for ($i = 1; $i <= $n; $i++)
            $traces[] = Blocks::line('x' . self::sub($i), array_column($rows, 'n'), array_column($rows, 'x' . $i), $palette[($i - 1) % 8], ['mode' => 'lines+markers']);
        return Blocks::plot('How each unknown settles', $traces, ['xaxis' => ['title' => 'Iteration'], 'yaxis' => ['title' => 'Estimate']]);
    }

    protected function python(array $q): string
    {
        $loop = $this->pyLoop();
        return <<<PY
import sys

data = sys.stdin.read().split()
n, tol, limit = int(data[0]), float(data[1]), int(data[2])
values = list(map(float, data[3:]))
a = [values[i * n:(i + 1) * n] for i in range(n)]
b = values[n * n:n * n + n]
x = values[n * n + n:n * n + 2 * n]

for _ in range(limit):
$loop    if error <= tol * max(1.0, max(abs(v) for v in x)):
        break
print(" ".join(f"{v:.12g}" for v in x))

PY;
    }

    protected function c(array $q): string
    {
        $loop = $this->cLoop();
        return <<<C
#include <stdio.h>
#include <math.h>

#define MAXN 8

int main(void) {
    int n, limit;
    double tol, a[MAXN][MAXN], b[MAXN], x[MAXN], next[MAXN];
    if (scanf("%d %lf %d", &n, &tol, &limit) != 3 || n < 1 || n > MAXN) return 1;
    for (int i = 0; i < n; i++)
        for (int j = 0; j < n; j++)
            if (scanf("%lf", &a[i][j]) != 1) return 1;
    for (int i = 0; i < n; i++) if (scanf("%lf", &b[i]) != 1) return 1;
    for (int i = 0; i < n; i++) if (scanf("%lf", &x[i]) != 1) return 1;

    for (int it = 0; it < limit; it++) {
$loop        double big = 0;
        for (int i = 0; i < n; i++) big = fmax(big, fabs(x[i]));
        if (error <= tol * fmax(1.0, big)) break;
    }
    for (int i = 0; i < n; i++) printf(i ? " %.12g" : "%.12g", x[i]);
    printf("\\n");
    return 0;
}

C;
    }
}

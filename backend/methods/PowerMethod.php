<?php
declare(strict_types=1);

/** Power method for the dominant eigenvalue and eigenvector, scaling by the largest component. */
final class PowerMethod extends MatrixEngine
{
    public function key(): string
    {
        return 'power';
    }

    public function name(): string
    {
        return 'Power Method';
    }

    public function family(): string
    {
        return 'Linear Equations';
    }

    public function defaults(): array
    {
        return ['A' => "2 -1 0\n-1 2 -1\n0 -1 2", 'x0' => '1 1 1', 'tolerance' => 1e-6, 'max_iterations' => 100];
    }

    public function fields(): array
    {
        return [
            self::matrixField('A', 'Square matrix A'),
            self::vectorField('x0', 'Starting vector x⁽⁰⁾', 'It must not be orthogonal to the dominant eigenvector; all ones usually works.'),
            self::toleranceField(),
            self::limitField(),
        ];
    }

    protected function check(array $q): array
    {
        $x = $this->vector($q, 'x0', 'starting vector', $this->size($q));
        if (Matrix::normInf($x) == 0.0)
            throw new InvalidArgumentException('The starting vector must not be zero.');
        return $q;
    }

    public function describe(array $q): string
    {
        $n = $this->size($q);
        return 'Dominant eigenvalue of a ' . $n . '×' . $n . ' matrix';
    }

    public function stdinHelp(): string
    {
        return 'n tolerance max_iterations, then n rows of A, then the starting vector';
    }

    public function stdin(array $q): string
    {
        $n = $this->size($q);
        return self::line([$n, (float) $q['tolerance'], $q['max_iterations']])
            . self::matrixLines($this->matrix($q))
            . self::line($this->vector($q, 'x0', 'starting vector', $n));
    }

    public function solve(array $q): array
    {
        $A = $this->matrix($q);
        $n = count($A);
        $x = $this->vector($q, 'x0', 'starting vector', $n);
        $rows = [];
        $previous = null;
        $status = 'max_iterations';
        $message = 'Iteration limit reached. The dominant eigenvalue may not be unique in size (for example λ and −λ), or the start may have no component along its eigenvector.';
        for ($k = 1; $k <= $q['max_iterations']; $k++) {
            $y = Matrix::times($A, $x);
            $big = 0;
            foreach ($y as $i => $v)
                if (abs($v) > abs($y[$big]))
                    $big = $i;
            $lambda = $y[$big];
            if (abs($lambda) <= 1e-300 || !Matrix::allFinite($y))
                return $this->failure('A·x became zero or left the finite range, so the iteration cannot continue. Try a different starting vector.');
            $old = $x;
            $x = array_map(static fn($v) => $v / $lambda, $y);
            $error = $previous === null ? null : abs($lambda - $previous);
            // The vector must settle as well; otherwise λ and −λ would look converged while v flips sign.
            $shift = Matrix::normInf(array_map(static fn($a, $c) => $a - $c, $x, $old));
            $row = ['n' => $k, 'lambda' => $lambda];
            foreach ($x as $i => $v)
                $row['v' . ($i + 1)] = $v;
            $rows[] = $row + ['error' => $error];
            $previous = $lambda;
            if ($error !== null && $error <= $q['tolerance'] * max(1.0, abs($lambda)) && $shift <= $q['tolerance']) {
                $status = 'converged';
                $message = 'Converged within the selected tolerance.';
                break;
            }
        }
        $names = self::unknowns($n, 'v');
        $residual = Matrix::normInf(array_map(static fn($ax, $v) => $ax - $lambda * $v, Matrix::times($A, $x), $x));
        $columns = array_merge(['lambda'], array_keys($names), ['error']);
        $labels = ['lambda' => '\\lambda_n', 'error' => '\\varepsilon'];
        foreach (array_keys($names) as $i => $key)
            $labels[$key] = 'v_' . ($i + 1) . '^{(n)}';
        $vector = [];
        foreach ($x as $i => $v)
            $vector['v' . self::sub($i + 1)] = $v;
        $blocks = [
            Blocks::metrics('Result', ['Dominant eigenvalue λ' => $lambda, 'Residual ‖Av − λv‖∞' => $residual, 'Iterations' => count($rows)]),
            Blocks::metrics('Eigenvector (largest component scaled to 1)', $vector),
            Blocks::steps('How the method works', [
                ['title' => 'Multiply by A', 'text' => 'Repeated multiplication stretches a vector toward the eigenvector of largest magnitude.', 'math' => 'y^{(k)}=A\\,x^{(k-1)}'],
                ['title' => 'Scale by the largest component', 'text' => 'That component is the eigenvalue estimate, and dividing by it keeps the numbers from growing.', 'math' => '\\lambda_k=y^{(k)}_{m},\\qquad x^{(k)}=\\frac{y^{(k)}}{\\lambda_k}'],
                ['title' => 'Stop when λ settles', 'text' => 'Iteration ends when two successive eigenvalue estimates, and the scaled vectors, differ by less than the tolerance.'],
            ]),
            Blocks::table('Iteration table', array_merge(['n', 'λₙ'], array_values($names), ['Change in λ']), array_map(static fn($r) => array_values($r), $rows)),
            Blocks::plot('Eigenvalue estimate', [Blocks::line('λ', array_column($rows, 'n'), array_column($rows, 'lambda'), '#087e76', ['mode' => 'lines+markers'])], ['xaxis' => ['title' => 'Iteration'], 'yaxis' => ['title' => 'λ']]),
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
            'answer' => [$lambda],
            'data' => ['lambda' => $lambda, 'vector' => $x],
            'blocks' => $blocks,
        ];
    }

    protected function python(array $q): string
    {
        return <<<PY
import sys

data = sys.stdin.read().split()
n, tol, limit = int(data[0]), float(data[1]), int(data[2])
values = list(map(float, data[3:]))
a = [values[i * n:(i + 1) * n] for i in range(n)]
x = values[n * n:n * n + n]

lam = 0.0
for k in range(limit):
    y = [sum(a[i][j] * x[j] for j in range(n)) for i in range(n)]
    new = max(y, key=abs)
    old = x
    x = [v / new for v in y]
    converged = (k > 0 and abs(new - lam) <= tol * max(1.0, abs(new))
                 and max(abs(p - q) for p, q in zip(x, old)) <= tol)
    lam = new
    if converged:
        break
print(f"{lam:.12g}")

PY;
    }

    protected function c(array $q): string
    {
        return <<<'C'
#include <stdio.h>
#include <math.h>

#define MAXN 8

int main(void) {
    int n, limit;
    double tol, a[MAXN][MAXN], x[MAXN];
    if (scanf("%d %lf %d", &n, &tol, &limit) != 3 || n < 1 || n > MAXN) return 1;
    for (int i = 0; i < n; i++)
        for (int j = 0; j < n; j++)
            if (scanf("%lf", &a[i][j]) != 1) return 1;
    for (int i = 0; i < n; i++) if (scanf("%lf", &x[i]) != 1) return 1;

    double lam = 0;
    for (int k = 0; k < limit; k++) {
        double y[MAXN];
        int big = 0;
        for (int i = 0; i < n; i++) {
            y[i] = 0;
            for (int j = 0; j < n; j++) y[i] += a[i][j] * x[j];
            if (fabs(y[i]) > fabs(y[big])) big = i;
        }
        double next = y[big], shift = 0;
        for (int i = 0; i < n; i++) {
            double v = y[i] / next;
            shift = fmax(shift, fabs(v - x[i]));
            x[i] = v;
        }
        int done = k > 0 && fabs(next - lam) <= tol * fmax(1.0, fabs(next)) && shift <= tol;
        lam = next;
        if (done) break;
    }
    printf("%.12g\n", lam);
    return 0;
}

C;
    }
}

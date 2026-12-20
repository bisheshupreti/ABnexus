<?php
declare(strict_types=1);

/** Solves A x = b. Subclasses supply the algorithm and the explanatory blocks. */
abstract class LinearSystem extends MatrixEngine
{
    public const DEFAULT_VECTOR = '8 -11 -3';

    public function family(): string
    {
        return 'Linear Equations';
    }

    abstract protected function extraFields(): array;
    abstract protected function extraDefaults(): array;
    /** @return array solve() result produced by report() */
    abstract protected function run(array $A, array $b, array $q): array;

    public function fields(): array
    {
        return array_merge([self::matrixField(), self::vectorField('b', 'Right-hand side b')], $this->extraFields());
    }

    public function defaults(): array
    {
        return ['A' => self::DEFAULT_MATRIX, 'b' => self::DEFAULT_VECTOR] + $this->extraDefaults();
    }

    protected function check(array $q): array
    {
        $this->vector($q, 'b', 'right-hand side b', $this->size($q));
        return $q;
    }

    public function describe(array $q): string
    {
        $n = $this->size($q);
        return $n . '×' . $n . ' system, b = (' . implode(', ', array_map([self::class, 'fmt'], $this->vector($q, 'b', 'right-hand side b', $n))) . ')';
    }

    public function solve(array $q): array
    {
        $A = $this->matrix($q);
        return $this->run($A, $this->vector($q, 'b', 'right-hand side b', count($A)), $q);
    }

    /** Pivoting option shared by the three direct methods. */
    protected static function pivotingField(): array
    {
        return ['key' => 'pivoting', 'label' => 'Pivoting', 'type' => 'select', 'options' => [
            ['value' => 'partial', 'label' => 'Partial pivoting (recommended)'],
            ['value' => 'none', 'label' => 'No pivoting (textbook form)'],
        ], 'help' => 'Partial pivoting swaps in the largest available pivot to keep rounding errors small.'];
    }

    /** Index of the row, from $from down, holding the largest entry in column $k. */
    protected static function pivotRow(array $m, int $k, int $from): int
    {
        $best = $from;
        for ($i = $from + 1; $i < count($m); $i++)
            if (abs($m[$i][$k]) > abs($m[$best][$k]))
                $best = $i;
        return $best;
    }

    protected function singular(string $pivoting): array
    {
        return $this->failure($pivoting === 'none'
            ? 'A zero (or nearly zero) pivot appeared. Switch to partial pivoting, or reorder the equations.'
            : 'The matrix is singular or too close to singular, so a unique solution was not established.', [
            Blocks::text('Check the equations', 'A singular matrix means the equations are dependent or contradictory: there may be no solution or infinitely many.'),
        ]);
    }

    /**
     * Builds the standard successful result: solution, residual and determinant first,
     * then the method-specific blocks, then the numeric practice table.
     */
    protected function report(array $A, array $b, array $x, array $blocks, array $rows, array $columns, array $labels, ?float $det = null): array
    {
        $n = count($A);
        $residual = Matrix::residual($A, $x, $b);
        if (!Matrix::allFinite($x) || !is_finite($residual))
            return $this->failure('The result exceeds the finite numerical range.');
        $solution = [];
        foreach ($x as $i => $v)
            $solution['x' . self::sub($i + 1)] = $v;
        $summary = Blocks::metrics('Solution', $solution + ['Residual ‖Ax − b‖∞' => $residual] + ($det === null ? [] : ['Determinant of A' => $det]));
        return [
            'status' => 'converged',
            'message' => 'Solved ' . $n . ' equations in ' . $n . ' unknowns. Substituting the answer back gives a residual of ' . sprintf('%.3g', $residual) . '.',
            'residual' => $residual,
            'iterations' => 0,
            'rows' => $rows,
            'columns' => $columns,
            'column_labels' => $labels,
            'answer' => $x,
            'data' => ['x' => $x, 'determinant' => $det],
            'blocks' => array_merge([$summary], $blocks),
        ];
    }

    // Shared pieces of the generated sample programs for direct methods.

    protected static function pyHeader(): string
    {
        return "import sys\n\n";
    }

    protected static function pyReadSystem(): string
    {
        return "data = sys.stdin.read().split()\nn = int(data[0])\nvalues = list(map(float, data[1:]))\na = [values[i * n:(i + 1) * n] + [values[n * n + i]] for i in range(n)]\n";
    }

    protected static function cReadSystem(): string
    {
        return <<<'C'
#include <stdio.h>
#include <math.h>

#define MAXN 8

int main(void) {
    int n;
    double a[MAXN][MAXN + 1], x[MAXN];
    if (scanf("%d", &n) != 1 || n < 1 || n > MAXN) return 1;
    for (int i = 0; i < n; i++)
        for (int j = 0; j < n; j++)
            if (scanf("%lf", &a[i][j]) != 1) return 1;
    for (int i = 0; i < n; i++)
        if (scanf("%lf", &a[i][n]) != 1) return 1;

C;
    }

    protected static function cPrintSolution(): string
    {
        return <<<'C'
    for (int i = 0; i < n; i++) printf(i ? " %.12g" : "%.12g", x[i]);
    printf("\n");
    return 0;
}

C;
    }

    public function stdin(array $q): string
    {
        $n = $this->size($q);
        return $n . "\n" . self::matrixLines($this->matrix($q)) . self::line($this->vector($q, 'b', 'right-hand side b', $n));
    }

    public function stdinHelp(): string
    {
        return 'n, then n rows of A, then the n values of b';
    }
}

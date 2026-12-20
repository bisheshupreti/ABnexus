<?php
declare(strict_types=1);

/** Laplace's equation ∇²u = 0 on a square plate with constant temperatures on each edge (Liebmann / Gauss-Seidel). */
final class LaplaceEquation extends Engine
{
    public const MAX_SIDE = 8;

    public function key(): string
    {
        return 'laplace';
    }

    public function name(): string
    {
        return 'Laplace Equation';
    }

    public function family(): string
    {
        return 'Partial Differential Equations';
    }

    public function defaults(): array
    {
        return ['m' => 3, 'top' => 100, 'bottom' => 0, 'left' => 0, 'right' => 0, 'tolerance' => 1e-8, 'max_iterations' => 400, 'omega' => 1];
    }

    public function fields(): array
    {
        return [
            self::numberField('m', 'Interior nodes per side m', ['min' => 2, 'max' => self::MAX_SIDE, 'step' => 1, 'integer' => true, 'help' => 'The grid has (m + 2) × (m + 2) nodes; the m × m interior nodes are unknown.']),
            self::numberField('top', 'Temperature on the top edge'),
            self::numberField('bottom', 'Temperature on the bottom edge'),
            self::numberField('left', 'Temperature on the left edge'),
            self::numberField('right', 'Temperature on the right edge'),
            self::toleranceField(),
            self::numberField('max_iterations', 'Sweep limit', ['min' => 1, 'max' => 400, 'step' => 1, 'integer' => true]),
            self::numberField('omega', 'Relaxation factor ω', ['min' => 0.1, 'max' => 1.95, 'help' => '1 is plain Gauss-Seidel (Liebmann’s method). Values between 1 and 2 can speed convergence (SOR).']),
        ];
    }

    public function describe(array $q): string
    {
        return $q['m'] . '×' . $q['m'] . ' interior grid, edges ' . $q['top'] . ' / ' . $q['bottom'] . ' / ' . $q['left'] . ' / ' . $q['right'];
    }

    public function stdinHelp(): string
    {
        return 'm tolerance max_sweeps omega, then top bottom left right';
    }

    public function stdin(array $q): string
    {
        return self::line([$q['m'], (float) $q['tolerance'], $q['max_iterations'], (float) $q['omega']]) . self::line([(float) $q['top'], (float) $q['bottom'], (float) $q['left'], (float) $q['right']]);
    }

    public function solve(array $q): array
    {
        $m = $q['m'];
        $w = (float) $q['omega'];
        $u = array_fill(0, $m + 2, array_fill(0, $m + 2, 0.0));
        for ($j = 0; $j < $m + 2; $j++) {
            $u[0][$j] = (float) $q['top'];
            $u[$m + 1][$j] = (float) $q['bottom'];
        }
        for ($i = 0; $i < $m + 2; $i++) {
            $u[$i][0] = (float) $q['left'];
            $u[$i][$m + 1] = (float) $q['right'];
        }
        $start = ($q['top'] + $q['bottom'] + $q['left'] + $q['right']) / 4;
        for ($i = 1; $i <= $m; $i++)
            for ($j = 1; $j <= $m; $j++)
                $u[$i][$j] = $start;
        $c = intdiv($m + 1, 2);
        $rows = [];
        $status = 'max_iterations';
        $message = 'Sweep limit reached; the values were still changing by more than the tolerance.';
        for ($k = 1; $k <= $q['max_iterations']; $k++) {
            $change = 0.0;
            for ($i = 1; $i <= $m; $i++)
                for ($j = 1; $j <= $m; $j++) {
                    $new = (1 - $w) * $u[$i][$j] + $w * ($u[$i - 1][$j] + $u[$i + 1][$j] + $u[$i][$j - 1] + $u[$i][$j + 1]) / 4;
                    $change = max($change, abs($new - $u[$i][$j]));
                    $u[$i][$j] = $new;
                }
            $big = 0.0;
            for ($i = 1; $i <= $m; $i++)
                for ($j = 1; $j <= $m; $j++)
                    $big = max($big, abs($u[$i][$j]));
            $rows[] = ['n' => $k, 'center' => $u[$c][$c], 'change' => $change];
            if (!is_finite($change)) {
                return $this->failure('The iteration diverged. Use a relaxation factor below 2.');
            }
            if ($change <= $q['tolerance'] * max(1.0, $big)) {
                $status = 'converged';
                $message = 'Converged within the selected tolerance.';
                break;
            }
        }
        $answer = [];
        for ($i = 1; $i <= $m; $i++)
            for ($j = 1; $j <= $m; $j++)
                $answer[] = $u[$i][$j];

        // The exact solution of the same finite-difference equations, for comparison.
        $size = $m * $m;
        $A = array_fill(0, $size, array_fill(0, $size, 0.0));
        $b = array_fill(0, $size, 0.0);
        for ($i = 1; $i <= $m; $i++)
            for ($j = 1; $j <= $m; $j++) {
                $r = ($i - 1) * $m + ($j - 1);
                $A[$r][$r] = 4.0;
                foreach ([[$i - 1, $j], [$i + 1, $j], [$i, $j - 1], [$i, $j + 1]] as [$ni, $nj]) {
                    if ($ni >= 1 && $ni <= $m && $nj >= 1 && $nj <= $m)
                        $A[$r][($ni - 1) * $m + ($nj - 1)] = -1.0;
                    else
                        $b[$r] += $ni === 0 ? $q['top'] : ($ni === $m + 1 ? $q['bottom'] : ($nj === 0 ? $q['left'] : $q['right']));
                }
            }
        $direct = Matrix::solve($A, $b);
        $gap = $direct === null ? null : Matrix::normInf(array_map(static fn($a, $d) => $a - $d, $answer, $direct));

        $grid = [];
        for ($i = 0; $i < $m + 2; $i++) {
            $line = [];
            for ($j = 0; $j < $m + 2; $j++)
                $line[] = (($i === 0 || $i === $m + 1) && ($j === 0 || $j === $m + 1)) ? '·' : $u[$i][$j];
            $grid[] = $line;
        }
        $lo = min($q['top'], $q['bottom'], $q['left'], $q['right']);
        $hi = max($q['top'], $q['bottom'], $q['left'], $q['right']);
        $position = array_map(static fn($i) => $i / ($m + 1), range(0, $m + 1));
        $blocks = [
            Blocks::metrics('Result', ['Value at the centre' => $u[$c][$c], 'Sweeps used' => count($rows), 'Last change' => $rows[count($rows) - 1]['change']] + ($gap === null ? [] : ['Difference from the direct solution of the same equations' => $gap])),
            Blocks::text('Is the answer sensible?', 'Every interior value must lie between the lowest edge temperature (' . self::fmt((float) $lo) . ') and the highest (' . self::fmt((float) $hi) . '). This is the maximum principle for Laplace’s equation: there are no hot or cold spots inside the plate.'),
            Blocks::matrix('Temperature grid (corners are not used and shown as ·)', $grid),
            Blocks::table('Sweep table', ['Sweep', 'Centre value', 'Largest change'], array_map(static fn($r) => array_values($r), $rows)),
            Blocks::math('The equation and its stencil', '\\nabla^2u=\\frac{\\partial^2u}{\\partial x^2}+\\frac{\\partial^2u}{\\partial y^2}=0\\;\\Longrightarrow\\;u_{i,j}=\\frac{u_{i-1,j}+u_{i+1,j}+u_{i,j-1}+u_{i,j+1}}{4}'),
            Blocks::steps('How the method works', [
                ['title' => 'Cover the plate with a grid', 'text' => 'Equal spacing in both directions turns the two second derivatives into simple differences.', 'math' => '\\frac{u_{i+1,j}-2u_{i,j}+u_{i-1,j}}{h^2}+\\frac{u_{i,j+1}-2u_{i,j}+u_{i,j-1}}{h^2}=0'],
                ['title' => 'Every node is the average of its four neighbours', 'text' => 'Solving that equation for the centre value gives the averaging rule. The edge temperatures are fixed; the interior values are the unknowns.', 'math' => 'u_{i,j}=\\tfrac14\\left(u_{i-1,j}+u_{i+1,j}+u_{i,j-1}+u_{i,j+1}\\right)'],
                ['title' => 'Sweep until it settles', 'text' => 'Start from a guess (the average edge temperature), then replace every interior value by the average of its neighbours, using values already updated in the same sweep. This is Gauss-Seidel iteration, called Liebmann’s method in this setting.', 'math' => 'u^{(k+1)}_{i,j}=(1-\\omega)u^{(k)}_{i,j}+\\frac{\\omega}{4}\\left(\\cdots\\right)'],
                ['title' => 'Stop when the change is small', 'text' => 'The largest change in a sweep measures how far the grid still is from balance.', 'math' => '\\max_{i,j}|u^{(k+1)}_{i,j}-u^{(k)}_{i,j}|\\le\\tau'],
            ]),
            Blocks::plot('Temperature along the middle lines', [
                Blocks::line('Horizontal middle row', $position, $u[$c], '#087e76', ['mode' => 'lines+markers']),
                Blocks::line('Vertical middle column', $position, array_column($u, $c), '#d87a39', ['mode' => 'lines+markers']),
            ], ['xaxis' => ['title' => 'Position across the plate (0 to 1)'], 'yaxis' => ['title' => 'Temperature']]),
        ];
        return [
            'status' => $status,
            'message' => $message,
            'residual' => $rows[count($rows) - 1]['change'],
            'iterations' => count($rows),
            'rows' => $rows,
            'columns' => ['center', 'change'],
            'column_labels' => ['center' => 'u_{c,c}', 'change' => '\\varepsilon'],
            'answer' => $answer,
            'data' => ['grid' => $u, 'direct_gap' => $gap],
            'blocks' => $blocks,
        ];
    }

    protected function python(array $q): string
    {
        return <<<'PY'
import sys

data = sys.stdin.read().split()
m, tol, limit, omega = int(data[0]), float(data[1]), int(data[2]), float(data[3])
top, bottom, left, right = map(float, data[4:8])
u = [[0.0] * (m + 2) for _ in range(m + 2)]
for j in range(m + 2):
    u[0][j], u[m + 1][j] = top, bottom
for i in range(m + 2):
    u[i][0], u[i][m + 1] = left, right
start = (top + bottom + left + right) / 4
for i in range(1, m + 1):
    for j in range(1, m + 1):
        u[i][j] = start

for _ in range(limit):
    change = 0.0
    for i in range(1, m + 1):
        for j in range(1, m + 1):
            new = (1 - omega) * u[i][j] + omega * (u[i - 1][j] + u[i + 1][j] + u[i][j - 1] + u[i][j + 1]) / 4
            change = max(change, abs(new - u[i][j]))
            u[i][j] = new
    big = max(abs(u[i][j]) for i in range(1, m + 1) for j in range(1, m + 1))
    if change <= tol * max(1.0, big):
        break
print(" ".join(f"{u[i][j]:.12g}" for i in range(1, m + 1) for j in range(1, m + 1)))

PY;
    }

    protected function c(array $q): string
    {
        return <<<'C'
#include <stdio.h>
#include <math.h>

#define MAXG 10

int main(void) {
    int m, limit;
    double tol, omega, top, bottom, left, right, u[MAXG][MAXG];
    if (scanf("%d %lf %d %lf %lf %lf %lf %lf", &m, &tol, &limit, &omega, &top, &bottom, &left, &right) != 8) return 1;
    if (m < 2 || m + 2 > MAXG) return 1;
    for (int j = 0; j < m + 2; j++) { u[0][j] = top; u[m + 1][j] = bottom; }
    for (int i = 0; i < m + 2; i++) { u[i][0] = left; u[i][m + 1] = right; }
    for (int i = 1; i <= m; i++)
        for (int j = 1; j <= m; j++) u[i][j] = (top + bottom + left + right) / 4;

    for (int k = 0; k < limit; k++) {
        double change = 0, big = 0;
        for (int i = 1; i <= m; i++)
            for (int j = 1; j <= m; j++) {
                double next = (1 - omega) * u[i][j] + omega * (u[i - 1][j] + u[i + 1][j] + u[i][j - 1] + u[i][j + 1]) / 4;
                change = fmax(change, fabs(next - u[i][j]));
                u[i][j] = next;
            }
        for (int i = 1; i <= m; i++)
            for (int j = 1; j <= m; j++) big = fmax(big, fabs(u[i][j]));
        if (change <= tol * fmax(1.0, big)) break;
    }
    int first = 1;
    for (int i = 1; i <= m; i++)
        for (int j = 1; j <= m; j++) { printf(first ? "%.12g" : " %.12g", u[i][j]); first = 0; }
    printf("\n");
    return 0;
}

C;
    }
}

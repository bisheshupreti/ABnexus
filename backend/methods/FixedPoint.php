<?php
declare(strict_types=1);

/** Fixed-point iteration x_{n+1} = g(x_n) with a cobweb diagram and a convergence check on |g'(x)|. */
final class FixedPoint extends Engine
{
    public function key(): string
    {
        return 'fixed_point';
    }

    public function name(): string
    {
        return 'Fixed-Point Iteration';
    }

    public function family(): string
    {
        return 'Root Finding';
    }

    public function defaults(): array
    {
        return ['g' => 'cos(x)', 'x0' => 0.5, 'tolerance' => 1e-6, 'max_iterations' => 100];
    }

    public function fields(): array
    {
        return [
            self::textField('g', 'Iteration function g(x)', 'Rewrite f(x) = 0 as x = g(x). Write 2*x, x^3, cos(x). Functions: sin, cos, tan, asin, acos, atan, sqrt, log/ln, exp, abs.') + ['data_type' => 'FUNCTION'],
            self::numberField('x0', 'Starting value x₀'),
            self::toleranceField(),
            self::limitField(),
        ];
    }

    public function stdinHelp(): string
    {
        return 'x0 tolerance max_iterations';
    }

    protected function check(array $q): array
    {
        (new Expression($q['g']))->ast();
        return $q;
    }

    public function describe(array $q): string
    {
        return 'x = ' . $q['g'] . ', x₀ = ' . $q['x0'];
    }

    public function stdin(array $q): string
    {
        return self::line([(float) $q['x0'], (float) $q['tolerance'], $q['max_iterations']]);
    }

    public function solve(array $q): array
    {
        $ast = (new Expression($q['g']))->ast();
        $x = (float) $q['x0'];
        $rows = [];
        $status = 'max_iterations';
        $message = 'Iteration limit reached; convergence was not established.';
        try {
            for ($n = 1; $n <= $q['max_iterations']; $n++) {
                $next = Expression::value($ast, $x);
                if (abs($next) > 1e12)
                    throw new DomainException('The iteration diverged. Check that |g′(x)| < 1 near the root, or rearrange the equation.');
                $error = abs($next - $x);
                $rows[] = ['n' => $n, 'x' => $x, 'gx' => $next, 'error' => $error];
                $x = $next;
                if ($error <= $q['tolerance'] * max(1.0, abs($x))) {
                    $status = 'converged';
                    $message = 'Converged within the selected tolerance.';
                    break;
                }
            }
        } catch (Throwable $e) {
            $status = 'failed';
            $message = $e->getMessage();
        }
        if (!$rows)
            return $this->failure($message);
        [$atEstimate, $slope] = Expression::dual($ast, $x);
        $residual = is_finite($atEstimate) ? abs($x - $atEstimate) : null;
        $blocks = [
            Blocks::metrics('Result', ['Fixed point estimate' => $x, 'Residual |x − g(x)|' => $residual ?? 'undefined', 'Iterations' => count($rows), '|g′(x)| at the estimate' => is_finite($slope) ? abs($slope) : 'undefined']),
            Blocks::text('Will this converge?', $this->verdict($slope)),
            Blocks::table('Iteration table', ['n', 'xₙ₋₁', 'xₙ = g(xₙ₋₁)', 'Error'], array_map(static fn($r) => [$r['n'], $r['x'], $r['gx'], $r['error']], $rows)),
            $this->cobweb($ast, $q, $rows),
            Blocks::errorPlot($rows),
        ];
        return [
            'status' => $status,
            'message' => $message,
            'root' => $x,
            'residual' => $residual,
            'iterations' => count($rows),
            'rows' => $rows,
            'columns' => ['x', 'gx', 'error'],
            'column_labels' => ['x' => 'x_{n-1}', 'gx' => 'x_n=g(x_{n-1})', 'error' => '\\varepsilon'],
            'answer' => [$x],
            'blocks' => $blocks,
        ];
    }

    private function verdict(float $slope): string
    {
        if (!is_finite($slope))
            return 'The derivative of g is undefined at the estimate, so the usual convergence test cannot be applied.';
        $s = abs($slope);
        if ($s < 1)
            return 'Near the estimate |g′(x)| = ' . round($s, 6) . ', which is below 1. The Banach fixed-point theorem guarantees convergence close to the root, and each step shrinks the error by roughly that factor.';
        return 'Near the estimate |g′(x)| = ' . round($s, 6) . ', which is not below 1. Iteration moves away from a fixed point where |g′| ≥ 1, so rewrite the equation as a different g(x).';
    }

    /** y = g(x), y = x and the staircase path that the iteration follows. */
    private function cobweb(array $ast, array $q, array $rows): array
    {
        $xs = array_merge([(float) $q['x0']], array_column($rows, 'gx'));
        $lo = min($xs);
        $hi = max($xs);
        $pad = max(($hi - $lo) * 0.25, 0.5);
        [$cx, $cy] = Blocks::sample(static fn($t) => Expression::value($ast, $t), $lo - $pad, $hi + $pad);
        $px = [$xs[0]];
        $py = [0.0];
        foreach ($rows as $r) {
            array_push($px, $r['x'], $r['gx']);
            array_push($py, $r['gx'], $r['gx']);
        }
        return Blocks::plot('Cobweb diagram', [
            Blocks::line('y = g(x)', $cx, $cy, '#087e76'),
            Blocks::line('y = x', [$lo - $pad, $hi + $pad], [$lo - $pad, $hi + $pad], '#172f50', ['line' => ['color' => '#172f50', 'width' => 1.5, 'dash' => 'dash']]),
            Blocks::line('Iteration path', $px, $py, '#d87a39', ['line' => ['color' => '#d87a39', 'width' => 1.5]]),
        ], ['xaxis' => ['title' => 'x', 'range' => [$lo - $pad, $hi + $pad]], 'yaxis' => ['title' => 'y', 'range' => [$lo - $pad, $hi + $pad]]]);
    }

    protected function python(array $q): string
    {
        $g = CodeSamples::expression((new Expression($q['g']))->ast(), 'Python');
        return <<<PY
import math
import sys


def g(x):
    return $g


values = sys.stdin.read().split()
x, tol = float(values[0]), float(values[1])
limit = int(values[2])
for _ in range(limit):
    nxt = g(x)
    error = abs(nxt - x)
    x = nxt
    if error <= tol * max(1.0, abs(x)):
        break
print(f"{x:.12g}")

PY;
    }

    protected function c(array $q): string
    {
        $g = CodeSamples::expression((new Expression($q['g']))->ast(), 'C');
        return <<<C
#include <stdio.h>
#include <math.h>

double g(double x) { return $g; }

int main(void) {
    double x, tol;
    int limit;
    if (scanf("%lf %lf %d", &x, &tol, &limit) != 3) return 1;
    for (int i = 0; i < limit; i++) {
        double next = g(x);
        double error = fabs(next - x);
        x = next;
        if (error <= tol * fmax(1.0, fabs(x))) break;
    }
    printf("%.12g\\n", x);
    return 0;
}

C;
    }
}

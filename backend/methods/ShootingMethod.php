<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/OdeExpression.php';

/** Shooting method for the boundary-value problem y″ = f(x, y, y′), y(a) = α, y(b) = β. */
final class ShootingMethod extends Engine
{
    public function key(): string
    {
        return 'shooting';
    }

    public function name(): string
    {
        return 'Shooting Method';
    }

    public function family(): string
    {
        return 'Ordinary Differential Equations';
    }

    public function defaults(): array
    {
        return ['f' => '-y', 'a' => 0, 'b' => 1.5707963267948966, 'ya' => 0, 'yb' => 1, 's0' => 0.5, 's1' => 2, 'tolerance' => 1e-10, 'max_iterations' => 20, 'n' => 50];
    }

    public function fields(): array
    {
        return [
            self::textField('f', 'Right-hand side f(x, y, z)', 'The equation is y″ = f(x, y, z) where z stands for y′. Write -y, 6*x, z-y, sin(x)-z. Functions: sin, cos, exp, log/ln, sqrt; whole-number powers.') + ['data_type' => 'FUNCTION'],
            self::numberField('a', 'Left end a'),
            self::numberField('b', 'Right end b'),
            self::numberField('ya', 'Boundary value y(a)'),
            self::numberField('yb', 'Boundary value y(b)'),
            self::numberField('s0', 'First slope guess y′(a)'),
            self::numberField('s1', 'Second slope guess y′(a)', ['help' => 'Choose two different guesses; the second should differ from the first.']),
            self::toleranceField(),
            self::numberField('max_iterations', 'Shot limit', ['min' => 1, 'max' => 50, 'step' => 1, 'integer' => true]),
            self::numberField('n', 'RK4 steps per shot', ['min' => 2, 'max' => 200, 'step' => 1, 'integer' => true]),
        ];
    }

    protected function check(array $q): array
    {
        OdeExpression::parse($q['f'], true);
        if ($q['b'] <= $q['a'])
            throw new InvalidArgumentException('The right end b must be larger than the left end a.');
        if ($q['s0'] == $q['s1'])
            throw new InvalidArgumentException('The two slope guesses must be different.');
        return $q;
    }

    public function describe(array $q): string
    {
        return "y″ = " . $q['f'] . ', y(' . $q['a'] . ') = ' . $q['ya'] . ', y(' . $q['b'] . ') = ' . $q['yb'];
    }

    public function stdinHelp(): string
    {
        return 'a b y(a) y(b) s0 s1 tolerance max_shots n';
    }

    public function stdin(array $q): string
    {
        return self::line([(float) $q['a'], (float) $q['b'], (float) $q['ya'], (float) $q['yb'], (float) $q['s0'], (float) $q['s1'], (float) $q['tolerance'], $q['max_iterations'], $q['n']]);
    }

    /** One initial-value shot with RK4; returns the path as a list of [x, y, z]. */
    private static function shoot(OdeExpression $f, array $q, float $slope): array
    {
        $h = ((float) $q['b'] - (float) $q['a']) / $q['n'];
        $y = (float) $q['ya'];
        $z = $slope;
        $path = [[(float) $q['a'], $y, $z]];
        for ($i = 0; $i < $q['n']; $i++) {
            $x = (float) $q['a'] + $i * $h;
            $k1y = $z;
            $k1z = $f->evaluate($x, $y, $z);
            $k2y = $z + $h / 2 * $k1z;
            $k2z = $f->evaluate($x + $h / 2, $y + $h / 2 * $k1y, $z + $h / 2 * $k1z);
            $k3y = $z + $h / 2 * $k2z;
            $k3z = $f->evaluate($x + $h / 2, $y + $h / 2 * $k2y, $z + $h / 2 * $k2z);
            $k4y = $z + $h * $k3z;
            $k4z = $f->evaluate($x + $h, $y + $h * $k3y, $z + $h * $k3z);
            $y += $h / 6 * ($k1y + 2 * $k2y + 2 * $k3y + $k4y);
            $z += $h / 6 * ($k1z + 2 * $k2z + 2 * $k3z + $k4z);
            if (!is_finite($y) || !is_finite($z) || abs($y) > 1e12)
                throw new DomainException('A trial shot grew beyond the finite range. Try slope guesses closer to the true slope.');
            $path[] = [(float) $q['a'] + ($i + 1) * $h, $y, $z];
        }
        return $path;
    }

    public function solve(array $q): array
    {
        $f = OdeExpression::parse($q['f'], true);
        $tol = (float) $q['tolerance'];
        $target = (float) $q['yb'];
        $shots = [];
        $rows = [];
        $status = 'max_iterations';
        $message = 'Shot limit reached without hitting the boundary value within the tolerance.';
        try {
            $slopes = [(float) $q['s0'], (float) $q['s1']];
            $misses = [];
            for ($k = 0; $k < $q['max_iterations']; $k++) {
                $s = $k < 2 ? $slopes[$k] : $slopes[$k - 1] - $misses[$k - 1] * ($slopes[$k - 1] - $slopes[$k - 2]) / ($misses[$k - 1] - $misses[$k - 2]);
                if ($k >= 2 && $misses[$k - 1] == $misses[$k - 2]) {
                    $status = 'failed';
                    $message = 'Two shots missed by exactly the same amount, so the secant step is undefined. Choose different slope guesses.';
                    break;
                }
                $slopes[$k] = $s;
                $path = self::shoot($f, $q, $s);
                $reached = $path[count($path) - 1][1];
                $misses[$k] = $reached - $target;
                $shots[] = $path;
                $rows[] = ['n' => $k + 1, 's' => $s, 'yb' => $reached, 'miss' => $misses[$k]];
                if (abs($misses[$k]) <= $tol) {
                    $status = 'converged';
                    $message = 'The shot hit the boundary value within the selected tolerance.';
                    break;
                }
            }
        } catch (DomainException | InvalidArgumentException $e) {
            return $this->failure($e->getMessage());
        }
        if (!$rows)
            return $this->failure($message);
        $last = count($rows) - 1;
        $final = $shots[$last];
        $slope = $rows[$last]['s'];
        $table = array_map(static fn($i) => [$rows[$i]['n'], $rows[$i]['s'], $rows[$i]['yb'], $rows[$i]['miss']], range(0, $last));
        $traces = [];
        foreach ($shots as $i => $path)
            if ($i < $last)
                $traces[] = Blocks::line('Shot ' . ($i + 1), array_column($path, 0), array_column($path, 1), '#9fb1b0', ['line' => ['color' => '#9fb1b0', 'width' => 1, 'dash' => 'dot'], 'showlegend' => $i < 2]);
        $traces[] = Blocks::line('Final shot', array_column($final, 0), array_column($final, 1), '#087e76');
        $traces[] = Blocks::points('Boundary values', [(float) $q['a'], (float) $q['b']], [(float) $q['ya'], $target], '#d87a39', 12);
        $blocks = [
            Blocks::metrics('Result', ['Initial slope y′(a)' => $slope, 'Reached y(b)' => $rows[$last]['yb'], 'Required y(b)' => $target, 'Miss at b' => $rows[$last]['miss'], 'Shots used' => count($rows)]),
            Blocks::math('Problem', "y''=f(x,y,y'),\\quad y(a)=\\alpha,\\quad y(b)=\\beta"),
            Blocks::table('The shots', ['Shot', 'Slope y′(a)', 'y(b) reached', 'Miss y(b) − β'], $table),
            Blocks::table('Solution from the final shot', ['xᵢ', 'yᵢ', 'y′ᵢ'], array_map(static fn($p) => $p, $final)),
            Blocks::steps('How the method works', [
                ['title' => 'Turn the boundary problem into initial-value problems', 'text' => 'The value y′(a) is unknown. Guess it, and the problem becomes an ordinary initial-value problem that RK4 can solve from a to b.', 'math' => "y'=z,\\quad z'=f(x,y,z),\\quad y(a)=\\alpha,\\; z(a)=s"],
                ['title' => 'Measure the miss', 'text' => 'Compare the value the shot reaches at b with the required boundary value. The miss is a function of the slope guess.', 'math' => 'F(s)=y(b;s)-\\beta'],
                ['title' => 'Refine the guess with the secant method', 'text' => 'Use the two latest shots to draw a line through their misses and aim the next shot where that line crosses zero. For a linear equation F is a straight line, so one correction already lands on the answer.', 'math' => 's_{k+1}=s_k-F(s_k)\\frac{s_k-s_{k-1}}{F(s_k)-F(s_{k-1})}'],
                ['title' => 'Stop when the shot lands', 'text' => 'The final shot is the solution of the boundary-value problem.', 'math' => '|F(s)|\\le\\tau'],
            ]),
            Blocks::plot('Trial shots and the solution', $traces, ['xaxis' => ['title' => 'x'], 'yaxis' => ['title' => 'y']]),
        ];
        return [
            'status' => $status,
            'message' => $message,
            'residual' => abs($rows[$last]['miss']),
            'iterations' => count($rows),
            'rows' => $rows,
            'columns' => ['s', 'yb', 'miss'],
            'column_labels' => ['s' => 's_k', 'yb' => 'y(b;s_k)', 'miss' => 'F(s_k)'],
            'answer' => [$slope],
            'data' => ['slope' => $slope, 'path' => $final],
            'blocks' => $blocks,
        ];
    }

    protected function python(array $q): string
    {
        $f = OdeExpression::parse($q['f'], true)->toCode('Python');
        return <<<PY
import math
import sys


def f(x, y, z):
    return $f


a, b, ya, yb, s0, s1, tol, limit, n = sys.stdin.read().split()
a, b, ya, yb, s0, s1, tol = map(float, (a, b, ya, yb, s0, s1, tol))
limit, n = int(limit), int(n)
h = (b - a) / n


def shoot(s):
    y, z = ya, s
    for i in range(n):
        x = a + i * h
        k1y, k1z = z, f(x, y, z)
        k2y, k2z = z + h / 2 * k1z, f(x + h / 2, y + h / 2 * k1y, z + h / 2 * k1z)
        k3y, k3z = z + h / 2 * k2z, f(x + h / 2, y + h / 2 * k2y, z + h / 2 * k2z)
        k4y, k4z = z + h * k3z, f(x + h, y + h * k3y, z + h * k3z)
        y += h / 6 * (k1y + 2 * k2y + 2 * k3y + k4y)
        z += h / 6 * (k1z + 2 * k2z + 2 * k3z + k4z)
    return y - yb


slopes, misses = [], []
for k in range(limit):
    s = (s0, s1)[k] if k < 2 else slopes[-1] - misses[-1] * (slopes[-1] - slopes[-2]) / (misses[-1] - misses[-2])
    slopes.append(s)
    misses.append(shoot(s))
    if abs(misses[-1]) <= tol:
        break
print(f"{slopes[-1]:.12g}")

PY;
    }

    protected function c(array $q): string
    {
        $f = OdeExpression::parse($q['f'], true)->toCode('C');
        return <<<C
#include <stdio.h>
#include <math.h>

double f(double x, double y, double z) { return $f; }

double a, b, ya, yb;
int n;

double shoot(double s) {
    double h = (b - a) / n, y = ya, z = s;
    for (int i = 0; i < n; i++) {
        double x = a + i * h;
        double k1y = z, k1z = f(x, y, z);
        double k2y = z + h / 2 * k1z, k2z = f(x + h / 2, y + h / 2 * k1y, z + h / 2 * k1z);
        double k3y = z + h / 2 * k2z, k3z = f(x + h / 2, y + h / 2 * k2y, z + h / 2 * k2z);
        double k4y = z + h * k3z, k4z = f(x + h, y + h * k3y, z + h * k3z);
        y += h / 6 * (k1y + 2 * k2y + 2 * k3y + k4y);
        z += h / 6 * (k1z + 2 * k2z + 2 * k3z + k4z);
    }
    return y - yb;
}

int main(void) {
    double s0, s1, tol, slopes[64], misses[64];
    int limit;
    if (scanf("%lf %lf %lf %lf %lf %lf %lf %d %d", &a, &b, &ya, &yb, &s0, &s1, &tol, &limit, &n) != 9) return 1;
    int k;
    for (k = 0; k < limit && k < 64; k++) {
        slopes[k] = k == 0 ? s0 : k == 1 ? s1 : slopes[k - 1] - misses[k - 1] * (slopes[k - 1] - slopes[k - 2]) / (misses[k - 1] - misses[k - 2]);
        misses[k] = shoot(slopes[k]);
        if (fabs(misses[k]) <= tol) { k++; break; }
    }
    printf("%.12g\\n", slopes[k - 1]);
    return 0;
}

C;
    }
}

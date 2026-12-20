<?php
declare(strict_types=1);

require_once __DIR__ . '/Expression.php';

final class Numerics
{
    public const COLUMNS = ['bisection' => ['a', 'b', 'fa', 'fb', 'x', 'fx', 'error'], 'false_position' => ['a', 'b', 'fa', 'fb', 'x', 'fx', 'error'], 'newton' => ['x', 'fx', 'dfx', 'x_next', 'fx_next', 'error']];
    public static function normalize(array $input): array
    {
        $method = $input['method'] ?? '';
        if (!is_string($method) || !isset(self::COLUMNS[$method]))
            throw new InvalidArgumentException('Unknown method.');
        $eq = $input['equation'] ?? '';
        if (!is_string($eq) || mb_strlen($eq, 'UTF-8') > 240)
            throw new InvalidArgumentException('Use an equation up to 240 characters.');
        $eq = trim($eq);
        (new Expression($eq))->ast();
        $num = static function (string $key, $default) use ($input): float {
            $v = $input[$key] ?? $default;
            if (is_bool($v) || !is_scalar($v) || !is_numeric($v) || !is_finite((float) $v))
                throw new InvalidArgumentException('Enter a finite number for ' . $key);
            return (float) $v; };
        $tol = $num('tolerance', 1e-6);
        $max = $num('max_iterations', 100);
        if ($tol < 1e-12 || $tol > 0.1)
            throw new InvalidArgumentException('Tolerance must be between 1e-12 and 0.1.');
        if ($max < 1 || $max > 200 || floor($max) != $max)
            throw new InvalidArgumentException('Use 1–200 iterations.');
        $q = ['method' => $method, 'equation' => $eq, 'tolerance' => $tol, 'max_iterations' => (int) $max];
        if ($method === 'newton') {
            $q['x0'] = $num('x0', 1.5);
            $d = $input['derivative'] ?? '';
            if (!is_string($d) || mb_strlen($d, 'UTF-8') > 240)
                throw new InvalidArgumentException('Invalid derivative.');
            $q['derivative'] = trim($d);
            if ($q['derivative'] !== '')
                (new Expression($q['derivative']))->ast();
            if (abs($q['x0']) > 1e8)
                throw new InvalidArgumentException('Initial guess is too large.');
        } else {
            $q['a'] = $num('a', 1);
            $q['b'] = $num('b', 2);
            if ($q['a'] >= $q['b'] || max(abs($q['a']), abs($q['b'])) > 1e8)
                throw new InvalidArgumentException('Use a < b and endpoints within ±1e8.');
        }
        return $q;
    }
    public static function solve(array $raw): array
    {
        $q = self::normalize($raw);
        $ast = (new Expression($q['equation']))->ast();
        $df = isset($q['derivative']) && $q['derivative'] !== '' ? (new Expression($q['derivative']))->ast() : null;
        $r = ['method' => $q['method'], 'input' => $q, 'columns' => self::COLUMNS[$q['method']], 'rows' => [], 'status' => 'max_iterations', 'root' => null, 'residual' => null, 'iterations' => 0, 'message' => 'Iteration limit reached; convergence was not established.'];
        $done = static function ($x, $fx) use (&$r) {
            $r['root'] = $x;
            $r['residual'] = abs($fx);
            $r['iterations'] = count($r['rows']); };
        $success = static function ($x, $fx) use (&$r, $done) {
            $done($x, $fx);
            $r['status'] = 'converged';
            $r['message'] = 'Converged within the selected tolerance.';
            return $r; };
        try {
            if ($q['method'] === 'newton') {
                $x = $q['x0'];
                for ($n = 1; $n <= $q['max_iterations']; $n++) {
                    $fx = Expression::value($ast, $x);
                    $d = $df ? Expression::value($df, $x) : Expression::dual($ast, $x)[1];
                    if ($fx == 0) {
                        $r['rows'][] = ['n' => $n, 'x' => $x, 'fx' => $fx, 'dfx' => is_finite($d) ? $d : null, 'x_next' => $x, 'fx_next' => $fx, 'error' => 0];
                        return $success($x, $fx);
                    }
                    if (!is_finite($d) || $d == 0)
                        throw new DomainException('Derivative is zero or undefined. Try another starting point.');
                    $next = $x - $fx / $d;
                    if (!is_finite($next) || abs($next) > 1e12)
                        throw new DomainException('Newton iteration diverged. Try another starting point.');
                    $fnext = Expression::value($ast, $next);
                    $error = abs($next - $x);
                    $r['rows'][] = ['n' => $n, 'x' => $x, 'fx' => $fx, 'dfx' => $d, 'x_next' => $next, 'fx_next' => $fnext, 'error' => $error];
                    $done($next, $fnext);
                    if ($fnext == 0 || ($error <= $q['tolerance'] * max(1, abs($next)) && abs($fnext) <= $q['tolerance']))
                        return $success($next, $fnext);
                    if ($next == $x)
                        throw new DomainException('Iteration stagnated before the residual tolerance was met.');
                    $x = $next;
                }
            } else {
                $a = $q['a'];
                $b = $q['b'];
                $fa = Expression::value($ast, $a);
                $fb = Expression::value($ast, $b);
                $previous = null;
                if ($fa == 0 || $fb == 0) {
                    $x = $fa == 0 ? $a : $b;
                    $r['rows'][] = ['n' => 1, 'a' => $a, 'b' => $b, 'fa' => $fa, 'fb' => $fb, 'x' => $x, 'fx' => 0, 'error' => 0];
                    return $success($x, 0);
                }
                if (($fa > 0) === ($fb > 0))
                    throw new DomainException('The endpoints must have opposite signs: f(a) × f(b) < 0.');
                for ($n = 1; $n <= $q['max_iterations']; $n++) {
                    if ($q['method'] === 'false_position' && (!is_finite($fb - $fa) || $fb == $fa))
                        throw new DomainException('Secant denominator is zero or outside the finite range.');
                    $x = $q['method'] === 'bisection' ? $a + ($b - $a) / 2 : $a - $fa / ($fb - $fa) * ($b - $a);
                    $fx = Expression::value($ast, $x);
                    $error = $q['method'] === 'bisection' ? ($b - $a) / 2 : ($previous === null ? $b - $a : abs($x - $previous));
                    $r['rows'][] = compact('n', 'a', 'b', 'fa', 'fb', 'x', 'fx', 'error');
                    $done($x, $fx);
                    if ($fx == 0 || ($error <= $q['tolerance'] * max(1, abs($x)) && abs($fx) <= $q['tolerance']))
                        return $success($x, $fx);
                    if (($fa > 0) !== ($fx > 0)) {
                        $b = $x;
                        $fb = $fx;
                    } else {
                        $a = $x;
                        $fa = $fx;
                    }
                    $previous = $x;
                }
            }
        } catch (Throwable $e) {
            $r['status'] = 'failed';
            $r['message'] = $e->getMessage();
        }
        return $r;
    }
}

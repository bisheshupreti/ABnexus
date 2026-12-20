<?php
// Checks every calculation engine against answers that can be verified by hand.
//   php tests/engines.php
if (PHP_SAPI !== 'cli')
    exit;
require __DIR__ . '/../backend/bootstrap.php';

$failures = 0;
$checks = 0;

function expect(string $label, bool $condition, string $detail = ''): void
{
    global $failures, $checks;
    $checks++;
    if (!$condition) {
        $failures++;
        echo "FAIL  $label" . ($detail !== '' ? " ($detail)" : '') . "\n";
    }
}

function near(array $got, array $want, float $tol = 1e-6): bool
{
    if (count($got) !== count($want))
        return false;
    foreach ($want as $i => $w)
        if (abs($got[$i] - $w) > $tol * max(1.0, abs($w)))
            return false;
    return true;
}

function run(string $method, array $input): array
{
    return MethodRegistry::solve(['method' => $method] + $input);
}

// Systems with known solutions, solved by every direct method with and without pivoting.
$systems = [
    ['A' => "2 1 -1\n-3 -1 2\n-2 1 2", 'b' => '8 -11 -3', 'x' => [2, 3, -1]],
    ['A' => "0 2 1\n1 1 1\n2 1 -1", 'b' => '7 6 1', 'x' => [1, 2, 3]],
    ['A' => "4 1 -1 2\n1 5 2 -1\n2 -1 6 1\n1 2 1 7", 'b' => '1 0 15 1', 'x' => [1, -1, 2, 0]],
    ['A' => "1 2\n3 4", 'b' => '5 6', 'x' => [-4, 4.5]],
];
foreach (['gauss', 'gauss_jordan', 'lu'] as $method)
    foreach ($systems as $i => $s)
        foreach (['partial', 'none'] as $pivoting) {
            if ($pivoting === 'none' && $i === 1)
                continue; // its first pivot is zero, covered separately below
            $r = run($method, $s + ['pivoting' => $pivoting]);
            expect("$method system $i ($pivoting)", $r['status'] === 'converged' && near($r['answer'], $s['x'], 1e-9), $r['message']);
        }

expect('iteration limit above the cap is rejected', (function () {
    try {
        run('jacobi', ['A' => "4 1\n1 4", 'b' => '1 1', 'x0' => '0 0', 'tolerance' => 1e-6, 'max_iterations' => 5000]);
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
})());

// A zero pivot defeats the unpivoted textbook form but not partial pivoting.
expect('gauss without pivoting stops on a zero pivot', run('gauss', ['A' => "0 1\n1 1", 'b' => '1 2', 'pivoting' => 'none'])['status'] === 'failed');
expect('gauss with pivoting survives it', near(run('gauss', ['A' => "0 1\n1 1", 'b' => '1 2', 'pivoting' => 'partial'])['answer'], [1, 1]));

// Singular systems are reported, never "solved".
foreach (['gauss', 'gauss_jordan', 'lu'] as $method)
    expect("$method rejects a singular matrix", run($method, ['A' => "1 2\n2 4", 'b' => '1 2', 'pivoting' => 'partial'])['status'] === 'failed');

// Determinant: det [[2,1,-1],[-3,-1,2],[-2,1,2]] = -1.
foreach (['gauss', 'gauss_jordan', 'lu'] as $method)
    expect("$method determinant", abs(run($method, $systems[0] + ['pivoting' => 'partial'])['data']['determinant'] + 1) < 1e-9);

// Iterative methods on a diagonally dominant system; Gauss-Seidel needs fewer passes than Jacobi.
$dominant = ['A' => "10 -1 2 0\n-1 11 -1 3\n2 -1 10 -1\n0 3 -1 8", 'b' => '6 25 -11 15', 'x0' => '0 0 0 0', 'tolerance' => 1e-10, 'max_iterations' => 200];
$jacobi = run('jacobi', $dominant);
$seidel = run('gauss_seidel', $dominant);
expect('jacobi solution', $jacobi['status'] === 'converged' && near($jacobi['answer'], [1, 2, -1, 1], 1e-8));
expect('gauss-seidel solution', $seidel['status'] === 'converged' && near($seidel['answer'], [1, 2, -1, 1], 1e-8));
expect('gauss-seidel converges faster', $seidel['iterations'] < $jacobi['iterations']);
foreach (['jacobi', 'gauss_seidel'] as $method) {
    expect("$method diverges on a non-dominant system", run($method, ['A' => "1 3\n4 1", 'b' => '1 2', 'x0' => '0 0', 'tolerance' => 1e-8, 'max_iterations' => 200])['status'] === 'failed');
    expect("$method rejects a zero diagonal", run($method, ['A' => "0 1\n1 1", 'b' => '1 2', 'x0' => '0 0', 'tolerance' => 1e-8, 'max_iterations' => 50])['status'] === 'failed');
}

// Power method: tridiagonal matrix has dominant eigenvalue 2 + sqrt(2); [[4,1],[2,3]] has 5.
expect('power tridiagonal', near(run('power', ['A' => "2 -1 0\n-1 2 -1\n0 -1 2", 'x0' => '1 1 1', 'tolerance' => 1e-10, 'max_iterations' => 200])['answer'], [2 + sqrt(2)], 1e-8));
expect('power 2x2', near(run('power', ['A' => "4 1\n2 3", 'x0' => '1 1', 'tolerance' => 1e-10, 'max_iterations' => 200])['answer'], [5], 1e-8));
expect('power refuses to converge when λ and −λ tie', run('power', ['A' => "0 1\n1 0", 'x0' => '1 0', 'tolerance' => 1e-8, 'max_iterations' => 60])['status'] === 'max_iterations');

// Fixed-point iteration.
expect('fixed point x = cos x', near(run('fixed_point', ['g' => 'cos(x)', 'x0' => 0.5, 'tolerance' => 1e-10, 'max_iterations' => 200])['answer'], [0.7390851332], 1e-8));
expect('fixed point cube root', near(run('fixed_point', ['g' => '(x+2)^(1/3)', 'x0' => 1.5, 'tolerance' => 1e-10, 'max_iterations' => 200])['answer'], [1.5213797068], 1e-8));
expect('fixed point reports divergence', run('fixed_point', ['g' => 'x^2-2', 'x0' => 3, 'tolerance' => 1e-8, 'max_iterations' => 100])['status'] === 'failed');

// Interpolation: data from f(x) = x^3 + 1 are reproduced exactly by every method that has enough points.
$cube = ['xs' => '0 1 2 3 4', 'ys' => '1 2 9 28 65'];
foreach (['newton_forward', 'newton_backward', 'newton_divided', 'lagrange'] as $method)
    foreach ([0.5, 2.5, 3.5, 5.0] as $at)
        expect("$method reproduces a cubic at $at", near(run($method, $cube + ['x' => $at])['answer'], [$at ** 3 + 1], 1e-9));
expect('divided differences accept uneven spacing', near(run('newton_divided', ['xs' => '1 2 4 5', 'ys' => '2 9 65 126', 'x' => 3])['answer'], [28], 1e-9));
expect('lagrange accepts unordered points', near(run('lagrange', ['xs' => '4 1 2', 'ys' => '16 1 4', 'x' => 3])['answer'], [9], 1e-9));
expect('a node returns its own value', near(run('lagrange', ['xs' => '1 2 4', 'ys' => '1 4 16', 'x' => 2])['answer'], [4], 1e-12));
foreach (['newton_forward', 'newton_backward'] as $method) {
    foreach ([['xs' => '0 1 3', 'ys' => '1 2 3', 'x' => 1], ['xs' => '3 2 1', 'ys' => '1 2 3', 'x' => 1]] as $bad) {
        try {
            run($method, $bad);
            expect("$method rejects uneven or decreasing x", false);
        } catch (InvalidArgumentException) {
            expect("$method rejects uneven or decreasing x", true);
        }
    }
}
foreach ([['newton_divided', ['xs' => '1 1 2', 'ys' => '1 2 3', 'x' => 1]], ['lagrange', ['xs' => '1 2 3', 'ys' => '1 2', 'x' => 1]]] as [$method, $bad]) {
    try {
        run($method, $bad);
        expect("$method rejects duplicate x or a length mismatch", false);
    } catch (InvalidArgumentException) {
        expect("$method rejects duplicate x or a length mismatch", true);
    }
}

// Least squares: exact data must give back the exact parameters, with R² = 1.
$fits = [
    'linear' => ['xs' => '0 1 2 3 4', 'ys' => '3 5 7 9 11', 'want' => [3, 2]],
    'quadratic' => ['xs' => '0 1 2 3 4 5', 'ys' => '1 4 9 16 25 36', 'want' => [1, 2, 1]],
    'exponential' => ['xs' => '0 1 2 3', 'ys' => (string) (2 * exp(0)) . ' ' . 2 * exp(0.5) . ' ' . 2 * exp(1.0) . ' ' . 2 * exp(1.5), 'want' => [2, 0.5]],
    'power' => ['xs' => '1 2 3 4', 'ys' => '3 ' . 3 * 2 ** 1.5 . ' ' . 3 * 3 ** 1.5 . ' 24', 'want' => [3, 1.5]],
    'logarithmic' => ['xs' => '1 2 3 4 5', 'ys' => '2 ' . (2 + 3 * log(2)) . ' ' . (2 + 3 * log(3)) . ' ' . (2 + 3 * log(4)) . ' ' . (2 + 3 * log(5)), 'want' => [2, 3]],
];
foreach ($fits as $model => $f) {
    $r = run('least_squares', ['model' => $model, 'xs' => $f['xs'], 'ys' => $f['ys'], 'x' => 2]);
    expect("least squares $model recovers exact parameters", $r['status'] === 'converged' && near($r['answer'], $f['want'], 1e-9), $r['message']);
    expect("least squares $model has R² = 1 on exact data", abs(($r['data']['r2'] ?? 0) - 1) < 1e-9);
}
$noisy = run('least_squares', ['model' => 'linear', 'xs' => '1 2 3 4 5', 'ys' => '2.2 2.8 3.6 4.5 5.1', 'x' => 6]);
expect('least squares linear on noisy data', near($noisy['answer'], [1.39, 0.75], 1e-9) && $noisy['data']['r2'] < 1 && $noisy['data']['r2'] > 0.99);
foreach ([
    ['exponential', '1 2 3', '1 -2 3'], ['power', '0 1 2', '1 2 3'], ['logarithmic', '-1 1 2', '1 2 3'],
    ['quadratic', '1 2', '1 2'], ['linear', '2 2 2', '1 2 3'], ['linear', '1 2 3', '1 2'],
] as [$model, $xs, $ys]) {
    try {
        run('least_squares', ['model' => $model, 'xs' => $xs, 'ys' => $ys, 'x' => 1]);
        expect("least squares $model rejects unsuitable data", false);
    } catch (InvalidArgumentException) {
        expect("least squares $model rejects unsuitable data", true);
    }
}

// Numerical integration: each rule is exact for the polynomials it is built for.
function integral(string $method, string $f, float $a, float $b, int $n, string $key = 'n'): array
{
    return run($method, ['f' => $f, 'a' => $a, 'b' => $b, $key => $n]);
}
expect('trapezoid is exact for a line', near(integral('trapezoidal', '3*x+2', 0, 2, 5)['answer'], [10], 1e-12));
expect('trapezoid overestimates a convex curve', integral('trapezoidal', 'x^3', 0, 2, 4)['answer'][0] > 4);
expect('trapezoid value for x^3', near(integral('trapezoidal', 'x^3', 0, 2, 4)['answer'], [4.25], 1e-12));
expect('simpson 1/3 is exact for a cubic', near(integral('simpson_13', 'x^3-2*x', 0, 2, 4)['answer'], [4 - 4], 1e-12));
expect('simpson 3/8 is exact for a cubic', near(integral('simpson_38', 'x^3', 0, 3, 3)['answer'], [20.25], 1e-12));
expect('simpson 1/3 estimates pi', abs(integral('simpson_13', '4/(1+x^2)', 0, 1, 8)['answer'][0] - M_PI) < 1e-6);
expect('simpson 3/8 estimates pi', abs(integral('simpson_38', '4/(1+x^2)', 0, 1, 6)['answer'][0] - M_PI) < 1e-4);
expect('romberg is exact for a quintic with three rows', near(integral('romberg', 'x^5', 0, 1, 3, 'levels')['answer'], [1 / 6], 1e-12));
expect('romberg estimates pi to 10 digits with six rows', abs(integral('romberg', '4/(1+x^2)', 0, 1, 6, 'levels')['answer'][0] - M_PI) < 1e-9);
expect('romberg one row equals the trapezoid', near(integral('romberg', 'x^2', 0, 2, 1, 'levels')['answer'], [integral('trapezoidal', 'x^2', 0, 2, 1)['answer'][0]], 1e-12));
expect('integrand undefined on the interval is reported', integral('simpson_13', 'log(x)', -1, 1, 4)['status'] === 'failed');
foreach ([['simpson_13', 'x^2', 0, 1, 5], ['simpson_38', 'x^2', 0, 1, 4], ['trapezoidal', 'x^2', 1, 0, 4], ['trapezoidal', 'x^2', 0, 1, 0], ['trapezoidal', 'bad(x)', 0, 1, 4]] as [$m, $f, $a, $b, $n]) {
    try {
        integral($m, $f, $a, $b, $n);
        expect("$m rejects n=$n on [$a, $b]", false);
    } catch (InvalidArgumentException) {
        expect("$m rejects n=$n on [$a, $b]", true);
    }
}

// Numerical differentiation: every formula is exact for the polynomials it handles.
function derivative(string $f, float $x, float $h, string $scheme): array
{
    return run('numerical_differentiation', ['f' => $f, 'x' => $x, 'h' => $h, 'scheme' => $scheme]);
}
expect('central difference is exact for a quadratic', near(derivative('x^2', 1, 0.1, 'central')['answer'], [2], 1e-9));
expect('five-point formula is exact for a quartic', near(derivative('x^4', 1, 0.1, 'five_point')['answer'], [4], 1e-9));
expect('second-derivative formula is exact for a cubic', near(derivative('x^3', 1, 0.1, 'second')['answer'], [6], 1e-8));
expect('forward difference of x^2 has error h', near(derivative('x^2', 1, 0.1, 'forward')['answer'], [2.1], 1e-9));
expect('backward difference of x^2 has error -h', near(derivative('x^2', 1, 0.1, 'backward')['answer'], [1.9], 1e-9));
$halved = derivative('sin(x)', 1, 0.2, 'central')['data']['estimates'];
$errors = array_map(static fn($e) => abs($e - cos(1)), $halved);
expect('central error falls about 4× when h is halved', abs($errors[0] / $errors[1] - 4) < 0.2);
expect('derivative of an undefined function is reported', derivative('log(x)', 0.05, 0.1, 'central')['status'] === 'failed');

// Differential equations: exact on the solutions each method is built for, and the right convergence order otherwise.
function ode(string $method, array $input): array
{
    return run($method, $input + ['f' => 'x+y', 'x0' => 0, 'y0' => 1, 'xn' => 1, 'n' => 5, 'exact' => '']);
}
expect('euler is exact for a constant slope', near(ode('euler', ['f' => '3', 'y0' => 2, 'n' => 4])['answer'], [5], 1e-12));
expect('heun is exact for y′ = 2x', near(ode('heun', ['f' => '2*x', 'y0' => 0, 'n' => 3])['answer'], [1], 1e-12));
expect('taylor order 2 is exact for y′ = 2x', near(ode('taylor', ['f' => '2*x', 'y0' => 0, 'n' => 3, 'order' => '2'])['answer'], [1], 1e-12));
expect('rk4 is exact for y′ = 4x³', near(ode('rk4', ['f' => '4*x^3', 'y0' => 0, 'n' => 2])['answer'], [1], 1e-12));
$truth = 2 * M_E - 2;
foreach (['euler' => 1, 'heun' => 2, 'taylor' => 3, 'rk4' => 4] as $method => $order) {
    $coarse = abs(ode($method, ['n' => 10, 'order' => '3'])['answer'][0] - $truth);
    $fine = abs(ode($method, ['n' => 20, 'order' => '3'])['answer'][0] - $truth);
    expect("$method converges with order $order", abs(log($coarse / $fine, 2) - $order) < 0.35, sprintf('measured %.2f', log($coarse / $fine, 2)));
}
expect('taylor order 4 beats order 2', abs(ode('taylor', ['order' => '4'])['answer'][0] - $truth) < abs(ode('taylor', ['order' => '2'])['answer'][0] - $truth) / 100);
expect('ode reports an exact-solution error', ode('rk4', ['exact' => '2*exp(x)-x-1'])['blocks'][0]['items'][2]['label'] === 'Exact y(1)');
expect('ode blow-up is reported', ode('euler', ['f' => 'y^2', 'y0' => 1, 'xn' => 50, 'n' => 6])['status'] === 'failed');
expect('ode undefined slope is reported', ode('rk4', ['f' => 'log(y)', 'y0' => -1])['status'] === 'failed');
foreach ([['f' => 'x+', 'x' => 0], ['xn' => -1], ['n' => 0], ['f' => 'x+y+z']] as $bad) {
    try {
        ode('euler', $bad);
        expect('ode rejects ' . json_encode($bad), false);
    } catch (InvalidArgumentException) {
        expect('ode rejects ' . json_encode($bad), true);
    }
}

// Shooting: the slope must match the analytic one for problems with known solutions.
function shooting(array $input): array
{
    return run('shooting', $input + ['f' => '-y', 'a' => 0, 'b' => M_PI / 2, 'ya' => 0, 'yb' => 1, 's0' => 0.5, 's1' => 2, 'tolerance' => 1e-10, 'max_iterations' => 20, 'n' => 60]);
}
expect('shooting y″ = −y gives slope 1', near(shooting([])['answer'], [1], 1e-8));
expect('shooting y″ = 6x gives slope 0', near(shooting(['f' => '6*x', 'b' => 1, 's0' => 1, 's1' => 3])['answer'], [0], 1e-8));
expect('shooting y″ = y gives slope 1', near(shooting(['f' => 'y', 'b' => 1, 'yb' => sinh(1)])['answer'], [1], 1e-8));
expect('shooting a linear problem needs only three shots', shooting([])['iterations'] <= 3);
expect('shooting handles a nonlinear equation', shooting(['f' => '-y^3-y', 'yb' => 0.5, 'b' => 1, 's0' => 0.2, 's1' => 1])['status'] === 'converged');
expect('shooting rejects identical guesses', (function () {
    try {
        shooting(['s0' => 1, 's1' => 1]);
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
})());

// Laplace: the symmetric plate has a centre of 25, the maximum principle holds, and iteration agrees with the direct solve.
function plate(array $input): array
{
    return run('laplace', $input + ['m' => 3, 'top' => 100, 'bottom' => 0, 'left' => 0, 'right' => 0, 'tolerance' => 1e-11, 'max_iterations' => 400, 'omega' => 1]);
}
$p = plate([]);
expect('laplace centre of the symmetric plate is 25', $p['status'] === 'converged' && abs($p['answer'][4] - 25) < 1e-6);
expect('laplace is symmetric left to right', abs($p['answer'][0] - $p['answer'][2]) < 1e-6);
expect('laplace obeys the maximum principle', min($p['answer']) > 0 && max($p['answer']) < 100);
expect('laplace agrees with the direct solution', $p['data']['direct_gap'] < 1e-8);
expect('laplace with equal edges is constant', near(plate(['top' => 7, 'bottom' => 7, 'left' => 7, 'right' => 7])['answer'], array_fill(0, 9, 7.0), 1e-9));
expect('over-relaxation needs fewer sweeps', plate(['m' => 6, 'omega' => 1.5])['iterations'] < plate(['m' => 6])['iterations']);
expect('laplace sweep limit is reported', plate(['max_iterations' => 2])['status'] === 'max_iterations');

// Input validation.
foreach ([
    ['gauss', ['A' => "1 2 3\n4 5 6", 'b' => '1 2']],
    ['gauss', ['A' => "1 2\n3 4", 'b' => '1']],
    ['gauss', ['A' => "1 x\n3 4", 'b' => '1 2']],
    ['jacobi', ['A' => "1 2\n3 4", 'b' => '1 2', 'x0' => '0 0', 'tolerance' => 0, 'max_iterations' => 10]],
    ['fixed_point', ['g' => 'foo(x)', 'x0' => 1, 'tolerance' => 1e-6, 'max_iterations' => 10]],
    ['power', ['A' => "1 2\n3 4", 'x0' => '0 0', 'tolerance' => 1e-6, 'max_iterations' => 10]],
] as [$method, $input]) {
    try {
        run($method, $input);
        expect("$method rejects bad input", false);
    } catch (InvalidArgumentException) {
        expect("$method rejects bad input", true);
    }
}

echo $failures ? "$failures of $checks checks failed.\n" : "All $checks engine checks passed.\n";
exit($failures ? 1 : 0);

<?php
// Registers every calculation engine except the three original root finders (see Numerics).
// Registration makes an engine available to administrators; lessons reach students only when a
// method using the engine is published.
foreach (['FixedPoint', 'MatrixEngine', 'LinearSystem', 'GaussElimination', 'GaussJordan', 'LuDecomposition', 'IterativeLinear', 'Jacobi', 'GaussSeidel', 'PowerMethod', 'InterpolationEngine', 'FiniteDifference', 'NewtonForward', 'NewtonBackward', 'NewtonDivided', 'Lagrange', 'LeastSquares', 'FunctionEngine', 'Quadrature', 'Trapezoidal', 'Simpson13', 'Simpson38', 'Romberg', 'Differentiation', 'OdeEngine', 'Euler', 'Heun', 'RungeKutta4', 'TaylorSeries', 'ShootingMethod', 'LaplaceEquation'] as $class)
    require_once __DIR__ . '/' . $class . '.php';

$engines = [
    new FixedPoint(),
    new GaussElimination(),
    new GaussJordan(),
    new LuDecomposition(),
    new Jacobi(),
    new GaussSeidel(),
    new PowerMethod(),
    new NewtonForward(),
    new NewtonBackward(),
    new NewtonDivided(),
    new Lagrange(),
    new LeastSquares(),
    new Trapezoidal(),
    new Simpson13(),
    new Simpson38(),
    new Romberg(),
    new Differentiation(),
    new Euler(),
    new TaylorSeries(),
    new Heun(),
    new RungeKutta4(),
    new ShootingMethod(),
    new LaplaceEquation(),
];

$registry = [];
foreach ($engines as $engine)
    $registry[$engine->key()] = $engine->definition();

// Kept so that any method an administrator already attached to this engine keeps working.
$registry['linear_2x2'] = require __DIR__ . '/linear_2x2.php';

return $registry;

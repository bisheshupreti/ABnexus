<?php
declare(strict_types=1);

/** Finite-difference estimates of f'(x) and f''(x), compared across a sequence of halving step sizes. */
final class Differentiation extends FunctionEngine
{
    private const SCHEMES = [
        'forward' => ['name' => 'Forward difference', 'order' => 1, 'tex' => "f'(x)\\approx\\frac{f(x+h)-f(x)}{h}", 'derivative' => 1],
        'backward' => ['name' => 'Backward difference', 'order' => 1, 'tex' => "f'(x)\\approx\\frac{f(x)-f(x-h)}{h}", 'derivative' => 1],
        'central' => ['name' => 'Central difference', 'order' => 2, 'tex' => "f'(x)\\approx\\frac{f(x+h)-f(x-h)}{2h}", 'derivative' => 1],
        'five_point' => ['name' => 'Five-point central difference', 'order' => 4, 'tex' => "f'(x)\\approx\\frac{-f(x+2h)+8f(x+h)-8f(x-h)+f(x-2h)}{12h}", 'derivative' => 1],
        'second' => ['name' => 'Second derivative (central)', 'order' => 2, 'tex' => "f''(x)\\approx\\frac{f(x+h)-2f(x)+f(x-h)}{h^2}", 'derivative' => 2],
    ];
    private const STEPS = 5;

    public function key(): string
    {
        return 'numerical_differentiation';
    }

    public function name(): string
    {
        return 'Numerical Differentiation';
    }

    public function family(): string
    {
        return 'Numerical Differentiation';
    }

    public function defaults(): array
    {
        return ['f' => 'sin(x)', 'x' => 1, 'h' => 0.1, 'scheme' => 'central'];
    }

    public function fields(): array
    {
        $options = [];
        foreach (self::SCHEMES as $key => $s)
            $options[] = ['value' => $key, 'label' => $s['name'] . ' · error O(h' . ($s['order'] > 1 ? '^' . $s['order'] : '') . ')'];
        return [
            self::functionField(),
            self::numberField('x', 'Point x'),
            self::numberField('h', 'Step size h', ['min' => 1e-5, 'max' => 1, 'help' => 'The table also shows h/2, h/4, h/8 and h/16. Very small steps lose accuracy to rounding.']),
            ['key' => 'scheme', 'label' => 'Formula', 'type' => 'select', 'options' => $options],
        ];
    }

    public function describe(array $q): string
    {
        return self::SCHEMES[$q['scheme']]['name'] . ' of ' . $q['f'] . ' at x = ' . $q['x'] . ', h = ' . $q['h'];
    }

    public function stdinHelp(): string
    {
        return 'x h';
    }

    public function stdin(array $q): string
    {
        return self::line([(float) $q['x'], (float) $q['h']]);
    }

    private static function estimate(string $scheme, array $ast, float $x, float $h): float
    {
        return match ($scheme) {
            'forward' => (self::at($ast, $x + $h) - self::at($ast, $x)) / $h,
            'backward' => (self::at($ast, $x) - self::at($ast, $x - $h)) / $h,
            'central' => (self::at($ast, $x + $h) - self::at($ast, $x - $h)) / (2 * $h),
            'five_point' => (-self::at($ast, $x + 2 * $h) + 8 * self::at($ast, $x + $h) - 8 * self::at($ast, $x - $h) + self::at($ast, $x - 2 * $h)) / (12 * $h),
            'second' => (self::at($ast, $x + $h) - 2 * self::at($ast, $x) + self::at($ast, $x - $h)) / ($h * $h),
        };
    }

    protected function compute(array $q): array
    {
        $ast = self::ast($q['f']);
        $scheme = $q['scheme'];
        $meta = self::SCHEMES[$scheme];
        [$x, $h] = [(float) $q['x'], (float) $q['h']];
        $estimates = $steps = [];
        for ($k = 0; $k < self::STEPS; $k++) {
            $steps[$k] = $h / 2 ** $k;
            $estimates[$k] = self::estimate($scheme, $ast, $x, $steps[$k]);
        }
        if ($meta['derivative'] === 1) {
            $reference = Expression::dual($ast, $x)[1];
            $referenceLabel = 'Exact derivative';
        } else {
            $p = 2 ** $meta['order'];
            $reference = ($p * $estimates[self::STEPS - 1] - $estimates[self::STEPS - 2]) / ($p - 1);
            $referenceLabel = 'Best available value (Richardson extrapolation)';
        }
        if (!is_finite($reference) || !Matrix::allFinite($estimates))
            return $this->failure('The derivative is not defined at this point.');

        $rows = $table = [];
        $previous = null;
        foreach ($estimates as $k => $est) {
            $error = abs($est - $reference);
            $ratio = $previous !== null && $error > 0 ? $previous / $error : null;
            $previous = $error;
            $rows[] = ['n' => $k + 1, 'h' => $steps[$k], 'est' => $est, 'err' => $error];
            $table[] = [$k + 1, $steps[$k], $est, $error, $ratio ?? ''];
        }
        $first = $estimates[0];
        $d = $meta['derivative'] === 1 ? "f'(x)" : "f''(x)";
        $blocks = [
            Blocks::metrics('Result', [$d . ' estimate with h = ' . self::fmt($h) => $first, $referenceLabel => $reference, 'Absolute error at this h' => abs($first - $reference)]),
            Blocks::math('Formula used', $meta['tex']),
            Blocks::table('Halving the step', ['Row', 'h', 'Estimate', 'Error', 'Error ratio'], $table),
            Blocks::text('What the error ratio tells you', 'When h is halved, the error of an order-' . $meta['order'] . ' formula should shrink by about ' . 2 ** $meta['order'] . '. Ratios near that value confirm the order. Once h gets very small the ratios fall apart: subtracting nearly equal numbers amplifies rounding error.'),
            Blocks::steps('How the method works', [
                ['title' => 'Replace the limit by a small step', 'text' => 'The derivative is a limit of difference quotients. A numerical method simply stops at a small but finite h.', 'math' => "f'(x)=\\lim_{h\\to0}\\frac{f(x+h)-f(x)}{h}"],
                ['title' => 'Choose a formula', 'text' => 'Forward and backward differences use one side and have error proportional to h. Central formulas use both sides, so the largest error terms cancel, leaving error proportional to h² (or h⁴ with five points).', 'math' => $meta['tex']],
                ['title' => 'Balance truncation against rounding', 'text' => 'A smaller h reduces the formula’s own error but increases cancellation error. The best step is moderate, not as small as possible.'],
            ]),
            Blocks::plot('Error against step size', [Blocks::line('Error', $steps, array_map(static fn($e) => max(abs($e - $reference), 1e-16), $estimates), '#087e76', ['mode' => 'lines+markers'])], ['xaxis' => ['title' => 'h', 'type' => 'log'], 'yaxis' => ['title' => 'Error', 'type' => 'log']]),
        ];
        return [
            'status' => 'converged',
            'message' => $meta['name'] . ': ' . $d . ' ≈ ' . self::fmt($first) . ' (error ' . sprintf('%.2g', abs($first - $reference)) . ').',
            'iterations' => 0,
            'rows' => $rows,
            'columns' => ['h', 'est', 'err'],
            'column_labels' => ['h' => 'h', 'est' => 'D(h)', 'err' => '\\text{error}'],
            'answer' => [$first],
            'data' => ['estimates' => $estimates, 'reference' => $reference],
            'blocks' => $blocks,
        ];
    }

    protected function python(array $q): string
    {
        $expr = match ($q['scheme']) {
            'forward' => '(f(x + h) - f(x)) / h',
            'backward' => '(f(x) - f(x - h)) / h',
            'central' => '(f(x + h) - f(x - h)) / (2 * h)',
            'five_point' => '(-f(x + 2 * h) + 8 * f(x + h) - 8 * f(x - h) + f(x - 2 * h)) / (12 * h)',
            'second' => '(f(x + h) - 2 * f(x) + f(x - h)) / h ** 2',
        };
        return self::pyFunction($q) . "x, h = map(float, sys.stdin.read().split())\nprint(f\"{" . $expr . ":.12g}\")\n";
    }

    protected function c(array $q): string
    {
        $expr = match ($q['scheme']) {
            'forward' => '(f(x + h) - f(x)) / h',
            'backward' => '(f(x) - f(x - h)) / h',
            'central' => '(f(x + h) - f(x - h)) / (2 * h)',
            'five_point' => '(-f(x + 2 * h) + 8 * f(x + h) - 8 * f(x - h) + f(x - 2 * h)) / (12 * h)',
            'second' => '(f(x + h) - 2 * f(x) + f(x - h)) / (h * h)',
        };
        return self::cFunction($q) . "int main(void) {\n    double x, h;\n    if (scanf(\"%lf %lf\", &x, &h) != 2) return 1;\n    printf(\"%.12g\\n\", $expr);\n    return 0;\n}\n";
    }
}

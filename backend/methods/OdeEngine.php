<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/OdeExpression.php';

/** One-step methods for the initial-value problem y' = f(x, y), y(x₀) = y₀, on equal steps. */
abstract class OdeEngine extends Engine
{
    public const MAX_STEPS = 200;

    /** Keys of the numeric columns between yᵢ and yᵢ₊₁, such as k1, k2. */
    abstract protected function columns(): array;
    /** TeX labels for those columns. */
    abstract protected function labels(): array;
    /** One step: returns [next y, column values keyed by columns()]. */
    abstract protected function advance(OdeExpression $f, float $x, float $y, float $h, array $context): array;
    abstract protected function order(): string;
    abstract protected function formulaTex(): string;
    abstract protected function explanation(): array;
    abstract protected function pyBody(array $q): string;
    abstract protected function cBody(array $q): string;

    public function family(): string
    {
        return 'Ordinary Differential Equations';
    }

    public function defaults(): array
    {
        return ['f' => 'x+y', 'x0' => 0, 'y0' => 1, 'xn' => 1, 'n' => 5, 'exact' => '2*exp(x)-x-1'];
    }

    protected function extraFields(): array
    {
        return [];
    }

    protected function context(OdeExpression $f, array $q): array
    {
        return [];
    }

    public function fields(): array
    {
        return array_merge([
            self::textField('f', 'Slope function f(x, y)', 'The right-hand side of y′ = f(x, y). Write x+y, y*(1-y), sin(x)-y. Functions: sin, cos, exp, log/ln, sqrt; whole-number powers.') + ['data_type' => 'FUNCTION'],
            self::numberField('x0', 'Initial x₀'),
            self::numberField('y0', 'Initial y₀'),
            self::numberField('xn', 'Final x'),
            self::numberField('n', 'Number of steps n', ['min' => 1, 'max' => self::MAX_STEPS, 'step' => 1, 'integer' => true, 'help' => 'The step size is h = (final x − x₀) / n.']),
        ], $this->extraFields(), [
            ['key' => 'exact', 'label' => 'Exact solution y(x) (optional)', 'type' => 'text', 'required' => false, 'data_type' => 'FUNCTION', 'help' => 'If you know it, the table shows the true error at every step. Use only x, for example 2*exp(x)-x-1.'],
        ]);
    }

    protected function check(array $q): array
    {
        OdeExpression::parse($q['f']);
        if ($q['xn'] <= $q['x0'])
            throw new InvalidArgumentException('The final x must be larger than x₀.');
        if ($q['exact'] !== '')
            (new Expression($q['exact']))->ast();
        return $q;
    }

    public function describe(array $q): string
    {
        return "y′ = " . $q['f'] . ', y(' . $q['x0'] . ') = ' . $q['y0'] . ', up to x = ' . $q['xn'] . ', ' . $q['n'] . ' steps';
    }

    public function stdinHelp(): string
    {
        return 'x0 y0 final_x n';
    }

    public function stdin(array $q): string
    {
        return self::line([(float) $q['x0'], (float) $q['y0'], (float) $q['xn'], $q['n']]);
    }

    public function solve(array $q): array
    {
        $f = OdeExpression::parse($q['f']);
        $exact = $q['exact'] !== '' ? (new Expression($q['exact']))->ast() : null;
        $x0 = (float) $q['x0'];
        $n = $q['n'];
        $h = ((float) $q['xn'] - $x0) / $n;
        $context = $this->context($f, $q);
        $y = (float) $q['y0'];
        $columns = $this->columns();
        $nodesX = [$x0];
        $nodesY = [$y];
        $rows = $table = [];
        try {
            for ($i = 0; $i < $n; $i++) {
                $x = $x0 + $i * $h;
                [$next, $cells] = $this->advance($f, $x, $y, $h, $context);
                if (!is_finite($next) || abs($next) > 1e12)
                    throw new DomainException('The solution grew beyond the finite range. Try a smaller step (a larger n) or check the equation.');
                $row = ['n' => $i + 1, 'x' => $x, 'y' => $y] + $cells + ['next' => $next];
                $rows[] = $row;
                $line = array_values($row);
                if ($exact !== null) {
                    $truth = Expression::value($exact, $x0 + ($i + 1) * $h);
                    $line[] = $truth;
                    $line[] = abs($truth - $next);
                }
                $table[] = $line;
                $y = $next;
                $nodesX[] = $x0 + ($i + 1) * $h;
                $nodesY[] = $y;
            }
        } catch (DomainException | InvalidArgumentException $e) {
            return $this->failure($e->getMessage());
        }
        $head = array_merge(['Step', 'xᵢ', 'yᵢ'], array_map(static fn($c) => $c, $this->headings()), ['yᵢ₊₁']);
        $metrics = ['Estimate of y(' . self::fmt((float) $q['xn']) . ')' => $y, 'Step size h' => $h];
        $note = 'Without an exact solution to compare against, halve h (double n) and see how much the final value changes.';
        if ($exact !== null) {
            $truth = Expression::value($exact, (float) $q['xn']);
            $metrics += ['Exact y(' . self::fmt((float) $q['xn']) . ')' => $truth, 'Global error at the end' => abs($truth - $y)];
            $head = array_merge($head, ['Exact y(xᵢ₊₁)', 'Error']);
            $note = 'The error at the last step is ' . sprintf('%.3g', abs($truth - $y)) . '. This method has order ' . $this->order() . ', so halving h should shrink the global error by about ' . (2 ** (int) $this->order()) . '.';
        }
        $blocks = [
            Blocks::metrics('Result', $metrics),
            Blocks::text('How accurate is it?', $note),
            Blocks::math('Formula used', $this->formulaTex()),
            Blocks::table('Step-by-step table', $head, $table),
            Blocks::steps('How the method works', $this->explanation()),
            $this->plot($nodesX, $nodesY, $exact, $x0, (float) $q['xn']),
        ];
        $blocks = array_merge($blocks, $this->extraBlocks($context));
        return [
            'status' => 'converged',
            'message' => 'Estimated y(' . self::fmt((float) $q['xn']) . ') ≈ ' . self::fmt($y) . ' in ' . $n . ' steps.',
            'iterations' => 0,
            'rows' => $rows,
            'columns' => array_merge(['x', 'y'], $columns, ['next']),
            'column_labels' => ['x' => 'x_i', 'y' => 'y_i', 'next' => 'y_{i+1}'] + $this->labels(),
            'answer' => [$y],
            'data' => ['x' => $nodesX, 'y' => $nodesY, 'h' => $h],
            'blocks' => $blocks,
        ];
    }

    /** Column headings for the step table. */
    protected function headings(): array
    {
        return array_values(array_map(static fn($k) => $k, $this->columns()));
    }

    protected function extraBlocks(array $context): array
    {
        return [];
    }

    private function plot(array $x, array $y, ?array $exact, float $a, float $b): array
    {
        $traces = [];
        if ($exact !== null) {
            [$cx, $cy] = Blocks::sample(static fn($t) => Expression::value($exact, $t), $a, $b, 200);
            $traces[] = Blocks::line('Exact solution', $cx, $cy, '#172f50');
        }
        $traces[] = Blocks::line('Numerical solution', $x, $y, '#087e76', ['mode' => 'lines+markers']);
        return Blocks::plot('Solution curve', $traces, ['xaxis' => ['title' => 'x'], 'yaxis' => ['title' => 'y']]);
    }

    protected function python(array $q): string
    {
        return "import math\nimport sys\n\n\ndef f(x, y):\n    return " . OdeExpression::parse($q['f'])->toCode('Python') . "\n" . $this->pyDefs($q)
            . "\n\nx0, y, xn, n = sys.stdin.read().split()\nx0, y, xn, n = float(x0), float(y), float(xn), int(n)\nh = (xn - x0) / n\nfor i in range(n):\n    x = x0 + i * h\n" . $this->pyBody($q) . "print(f\"{y:.12g}\")\n";
    }

    protected function c(array $q): string
    {
        return "#include <stdio.h>\n#include <math.h>\n\ndouble f(double x, double y) { return " . OdeExpression::parse($q['f'])->toCode('C') . "; }\n" . $this->cDefs($q)
            . "\nint main(void) {\n    double x0, y, xn;\n    int n;\n    if (scanf(\"%lf %lf %lf %d\", &x0, &y, &xn, &n) != 4 || n < 1) return 1;\n    double h = (xn - x0) / n;\n    for (int i = 0; i < n; i++) {\n        double x = x0 + i * h;\n" . $this->cBody($q) . "    }\n    printf(\"%.12g\\n\", y);\n    return 0;\n}\n";
    }

    protected function pyDefs(array $q): string
    {
        return '';
    }

    protected function cDefs(array $q): string
    {
        return '';
    }
}

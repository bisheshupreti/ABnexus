<?php
declare(strict_types=1);

/** Composite Newton–Cotes rules on equally spaced nodes: trapezoidal, Simpson 1/3 and Simpson 3/8. */
abstract class Quadrature extends FunctionEngine
{
    public const MAX_PANELS = 200;

    /** Weight of every node for n subintervals. */
    abstract protected function weights(int $n): array;
    /** Multiplier applied to the weighted sum. */
    abstract protected function scale(float $h): float;
    abstract protected function validCount(int $n): bool;
    abstract protected function requirement(): string;
    /** Order p of the error: halving h divides the error by about 2^p. */
    abstract protected function order(): int;
    /** Nodes in one panel of the rule, minus one (1 for trapezoid, 2 for Simpson 1/3, 3 for Simpson 3/8). */
    abstract protected function span(): int;
    abstract protected function formulaTex(): string;
    abstract protected function explanation(): array;

    public function family(): string
    {
        return 'Numerical Integration';
    }

    public function fields(): array
    {
        return [
            self::functionField(),
            self::numberField('a', 'Lower limit a'),
            self::numberField('b', 'Upper limit b'),
            self::numberField('n', 'Number of subintervals n', ['min' => 1, 'max' => self::MAX_PANELS, 'step' => 1, 'integer' => true, 'help' => $this->requirement()]),
        ];
    }

    protected function check(array $q): array
    {
        parent::check($q);
        if ($q['b'] <= $q['a'])
            throw new InvalidArgumentException('The upper limit b must be larger than the lower limit a.');
        if (!$this->validCount($q['n']))
            throw new InvalidArgumentException($this->requirement());
        return $q;
    }

    public function describe(array $q): string
    {
        return '∫ ' . $q['f'] . ' dx from ' . $q['a'] . ' to ' . $q['b'] . ', n = ' . $q['n'];
    }

    public function stdinHelp(): string
    {
        return 'a b n';
    }

    public function stdin(array $q): string
    {
        return self::line([(float) $q['a'], (float) $q['b'], $q['n']]);
    }

    private function estimate(array $ast, float $a, float $b, int $n): float
    {
        $h = ($b - $a) / $n;
        $w = $this->weights($n);
        $sum = 0.0;
        for ($i = 0; $i <= $n; $i++)
            $sum += $w[$i] * self::at($ast, $a + $i * $h);
        return $this->scale($h) * $sum;
    }

    protected function compute(array $q): array
    {
        $ast = self::ast($q['f']);
        [$a, $b, $n] = [(float) $q['a'], (float) $q['b'], $q['n']];
        $h = ($b - $a) / $n;
        $w = $this->weights($n);
        $x = $fx = $table = $rows = [];
        $sum = 0.0;
        for ($i = 0; $i <= $n; $i++) {
            $x[$i] = $a + $i * $h;
            $fx[$i] = self::at($ast, $x[$i]);
            $sum += $w[$i] * $fx[$i];
            $table[] = [$i, $x[$i], $fx[$i], $w[$i], $w[$i] * $fx[$i]];
            $rows[] = ['n' => $i + 1, 'x' => $x[$i], 'fx' => $fx[$i], 'wfx' => $w[$i] * $fx[$i]];
        }
        $integral = $this->scale($h) * $sum;
        if (!is_finite($integral))
            return $this->failure('The result left the finite numerical range.');

        $metrics = ['Integral estimate' => $integral, 'Step size h' => $h, 'Multiplier on the weighted sum' => $this->scale($h)];
        $note = 'Subdivide further (a larger n) for a more accurate estimate.';
        if ($n % 2 === 0 && $this->validCount(intdiv($n, 2))) {
            $coarse = $this->estimate($ast, $a, $b, intdiv($n, 2));
            $error = ($integral - $coarse) / (2 ** $this->order() - 1);
            $metrics['Estimated error (Richardson)'] = abs($error);
            $metrics['Extrapolated value'] = $integral + $error;
            $note = 'Comparing with the same rule on n/2 subintervals suggests the error is about ' . sprintf('%.3g', abs($error)) . '. Halving h should cut it by roughly ' . 2 ** $this->order() . '.';
        }

        $blocks = [
            Blocks::metrics('Result', $metrics),
            Blocks::text('How accurate is it?', $note),
            Blocks::table('Nodes and weights', ['i', 'xᵢ', 'f(xᵢ)', 'Weight', 'Weight × f(xᵢ)'], $table),
            Blocks::math('Formula used', $this->formulaTex()),
            Blocks::steps('How the method works', $this->explanation()),
            $this->shape($ast, $x, $fx, $a, $b),
        ];
        return [
            'status' => 'converged',
            'message' => 'Integral estimate ' . self::fmt($integral) . ' using ' . $n . ' subintervals.',
            'iterations' => 0,
            'rows' => $rows,
            'columns' => ['x', 'fx', 'wfx'],
            'column_labels' => ['x' => 'x_i', 'fx' => 'f(x_i)', 'wfx' => 'w_if(x_i)'],
            'answer' => [$integral],
            'data' => ['integral' => $integral, 'h' => $h],
            'blocks' => $blocks,
        ];
    }

    /** The function with the area the rule actually adds up, drawn panel by panel. */
    private function shape(array $ast, array $x, array $fx, float $a, float $b): array
    {
        [$cx, $cy] = Blocks::sample(static fn($t) => Expression::value($ast, $t), $a, $b, 240);
        $px = $py = [];
        $span = $this->span();
        for ($p = 0; $p + $span < count($x); $p += $span) {
            $nx = array_slice($x, $p, $span + 1);
            $ny = array_slice($fx, $p, $span + 1);
            for ($s = 0; $s <= 16; $s++) {
                $t = $nx[0] + ($nx[$span] - $nx[0]) * $s / 16;
                $px[] = $t;
                $py[] = self::lagrange($nx, $ny, $t);
            }
        }
        return Blocks::plot('The area being added up', [
            ['x' => $px, 'y' => $py, 'mode' => 'lines', 'name' => 'Rule', 'fill' => 'tozeroy', 'fillcolor' => 'rgba(8,126,118,0.18)', 'line' => ['color' => '#087e76', 'width' => 1.5]],
            Blocks::line('f(x)', $cx, $cy, '#172f50'),
            Blocks::points('Nodes', $x, $fx, '#d87a39', 7),
        ], ['xaxis' => ['title' => 'x'], 'yaxis' => ['title' => 'f(x)']]);
    }

    private static function lagrange(array $x, array $y, float $t): float
    {
        $sum = 0.0;
        foreach ($x as $i => $xi) {
            $term = $y[$i];
            foreach ($x as $j => $xj)
                if ($j !== $i)
                    $term *= ($t - $xj) / ($xi - $xj);
            $sum += $term;
        }
        return $sum;
    }

    /** Loop body (Python) that adds the interior nodes to `total`. */
    abstract protected function pyLoop(): string;
    abstract protected function cLoop(): string;

    protected function python(array $q): string
    {
        $multiplier = $this->pyMultiplier();
        return self::pyFunction($q) . "a, b, n = sys.stdin.read().split()\na, b, n = float(a), float(b), int(n)\nh = (b - a) / n\ntotal = f(a) + f(b)\nfor i in range(1, n):\n" . $this->pyLoop() . "print(f\"{total * $multiplier:.12g}\")\n";
    }

    protected function c(array $q): string
    {
        $multiplier = $this->cMultiplier();
        return self::cFunction($q) . "int main(void) {\n    double a, b;\n    int n;\n    if (scanf(\"%lf %lf %d\", &a, &b, &n) != 3 || n < 1) return 1;\n    double h = (b - a) / n, total = f(a) + f(b);\n" . $this->cLoop() . "    printf(\"%.12g\\n\", total * $multiplier);\n    return 0;\n}\n";
    }

    abstract protected function pyMultiplier(): string;
    abstract protected function cMultiplier(): string;
}

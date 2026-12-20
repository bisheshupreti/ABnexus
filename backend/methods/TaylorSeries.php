<?php
declare(strict_types=1);

/** Taylor's series method: y(x+h) ≈ y + h y′ + h²/2 y″ + … with the derivatives found symbolically from f. */
final class TaylorSeries extends OdeEngine
{
    public function key(): string { return 'taylor'; }
    public function name(): string { return 'Taylor’s Series Method'; }
    protected function order(): string { return (string) $this->order; }
    protected function formulaTex(): string { return 'y_{i+1}=y_i+hy_i^{\\prime}+\\frac{h^2}{2!}y_i^{\\prime\\prime}+\\cdots+\\frac{h^{m}}{m!}y_i^{(m)}'; }
    private int $order = 3;

    public function defaults(): array
    {
        return parent::defaults() + ['order' => '3'];
    }

    protected function extraFields(): array
    {
        return [['key' => 'order', 'label' => 'Order m of the series', 'type' => 'select', 'options' => [
            ['value' => '2', 'label' => '2 (through y″)'],
            ['value' => '3', 'label' => '3 (through y‴)'],
            ['value' => '4', 'label' => '4 (through y⁗)'],
        ], 'help' => 'Higher orders are more accurate per step but need symbolic derivatives of f.']];
    }

    protected function check(array $q): array
    {
        parent::check($q);
        OdeExpression::parse($q['f'])->taylorDerivatives((int) $q['order']);
        return $q;
    }

    protected function context(OdeExpression $f, array $q): array
    {
        $this->order = (int) $q['order'];
        return ['derivatives' => $f->taylorDerivatives($this->order)];
    }

    protected function columns(): array
    {
        return array_map(static fn($k) => 'd' . $k, range(1, $this->order));
    }

    protected function labels(): array
    {
        $out = [];
        foreach (range(1, $this->order) as $k)
            $out['d' . $k] = 'y^{(' . $k . ')}';
        return $out;
    }

    protected function headings(): array
    {
        return array_map(static fn($k) => "y⁽{$k}⁾", range(1, $this->order));
    }

    protected function advance(OdeExpression $f, float $x, float $y, float $h, array $context): array
    {
        $sum = $y;
        $cells = [];
        $factorial = 1.0;
        foreach ($context['derivatives'] as $k => $g) {
            $factorial *= $k;
            $d = $g->evaluate($x, $y);
            $cells['d' . $k] = $d;
            $sum += $h ** $k / $factorial * $d;
        }
        return [$sum, $cells];
    }

    protected function extraBlocks(array $context): array
    {
        $items = [];
        foreach ($context['derivatives'] as $k => $g) {
            $tex = $g->toLatex();
            $items[] = ['title' => 'y' . str_repeat('′', $k) . ' along the solution', 'text' => strlen($tex) > 400 ? 'The expression is too long to display, but it is computed exactly.' : '', 'math' => strlen($tex) > 400 ? '' : $tex];
        }
        return [Blocks::steps('The derivatives used (found symbolically from f)', $items)];
    }

    protected function explanation(): array
    {
        return [
            ['title' => 'Differentiate the equation', 'text' => 'Since y′ = f(x, y), the chain rule gives every higher derivative of y in terms of x and y alone.', 'math' => "y''=f_x+f\\,f_y,\\qquad y'''=\\frac{\\partial y''}{\\partial x}+f\\frac{\\partial y''}{\\partial y}"],
            ['title' => 'Evaluate them at the current point', 'text' => 'Substitute the current (xᵢ, yᵢ) into each derivative.', 'math' => "y_i',\\;y_i'',\\;y_i''',\\dots"],
            ['title' => 'Sum the Taylor series', 'text' => 'Truncate the series after the chosen order. The first neglected term is the error of one step.', 'math' => 'y_{i+1}=\\sum_{k=0}^{m}\\frac{h^k}{k!}y_i^{(k)}'],
        ];
    }

    protected function pyDefs(array $q): string
    {
        $out = '';
        foreach (OdeExpression::parse($q['f'])->taylorDerivatives((int) $q['order']) as $k => $g)
            $out .= "\n\ndef d$k(x, y):\n    return " . $g->toCode('Python') . "\n";
        return $out;
    }

    protected function cDefs(array $q): string
    {
        $out = '';
        foreach (OdeExpression::parse($q['f'])->taylorDerivatives((int) $q['order']) as $k => $g)
            $out .= "\ndouble d$k(double x, double y) { return " . $g->toCode('C') . "; }\n";
        return $out;
    }

    protected function pyBody(array $q): string
    {
        $m = (int) $q['order'];
        $terms = [];
        foreach (range(1, $m) as $k)
            $terms[] = "h ** $k / " . self::factorial($k) . " * d$k(x, y)";
        return "    y += " . implode(' + ', $terms) . "\n";
    }

    protected function cBody(array $q): string
    {
        $m = (int) $q['order'];
        $terms = [];
        foreach (range(1, $m) as $k)
            $terms[] = "pow(h, $k) / " . self::factorial($k) . ".0 * d$k(x, y)";
        return "        y += " . implode(' + ', $terms) . ";\n";
    }

    private static function factorial(int $k): int
    {
        return $k <= 1 ? 1 : $k * self::factorial($k - 1);
    }
}

<?php
declare(strict_types=1);

final class Euler extends OdeEngine
{
    public function key(): string { return 'euler'; }
    public function name(): string { return 'Euler’s Method'; }
    protected function columns(): array { return ['k1']; }
    protected function labels(): array { return ['k1' => 'f(x_i,y_i)']; }
    protected function headings(): array { return ['f(xᵢ, yᵢ)']; }
    protected function order(): string { return '1'; }
    protected function formulaTex(): string { return 'y_{i+1}=y_i+h\\,f(x_i,y_i)'; }

    protected function advance(OdeExpression $f, float $x, float $y, float $h, array $context): array
    {
        $k1 = $f->evaluate($x, $y);
        return [$y + $h * $k1, ['k1' => $k1]];
    }

    protected function explanation(): array
    {
        return [
            ['title' => 'Read the slope', 'text' => 'The equation tells you the slope of the solution at any point. At the current point it is f(x, y).', 'math' => "y'(x_i)=f(x_i,y_i)"],
            ['title' => 'Walk along the tangent', 'text' => 'Move forward by the step h along the tangent line. The new height is the old height plus slope times h.', 'math' => 'y_{i+1}=y_i+h\\,f(x_i,y_i)'],
            ['title' => 'Repeat', 'text' => 'Each step starts from the point the previous step reached, so small errors are carried forward and add up.', 'math' => 'x_{i+1}=x_i+h'],
        ];
    }

    protected function pyBody(array $q): string { return "    y += h * f(x, y)\n"; }
    protected function cBody(array $q): string { return "        y += h * f(x, y);\n"; }
}

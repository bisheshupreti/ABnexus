<?php
declare(strict_types=1);

final class RungeKutta4 extends OdeEngine
{
    public function key(): string { return 'rk4'; }
    public function name(): string { return 'Runge-Kutta Method (RK4)'; }
    protected function columns(): array { return ['k1', 'k2', 'k3', 'k4']; }
    protected function labels(): array { return ['k1' => 'k_1', 'k2' => 'k_2', 'k3' => 'k_3', 'k4' => 'k_4']; }
    protected function headings(): array { return ['k₁', 'k₂', 'k₃', 'k₄']; }
    protected function order(): string { return '4'; }
    protected function formulaTex(): string { return 'y_{i+1}=y_i+\\frac{h}{6}\\left(k_1+2k_2+2k_3+k_4\\right)'; }

    protected function advance(OdeExpression $f, float $x, float $y, float $h, array $context): array
    {
        $k1 = $f->evaluate($x, $y);
        $k2 = $f->evaluate($x + $h / 2, $y + $h / 2 * $k1);
        $k3 = $f->evaluate($x + $h / 2, $y + $h / 2 * $k2);
        $k4 = $f->evaluate($x + $h, $y + $h * $k3);
        return [$y + $h / 6 * ($k1 + 2 * $k2 + 2 * $k3 + $k4), ['k1' => $k1, 'k2' => $k2, 'k3' => $k3, 'k4' => $k4]];
    }

    protected function explanation(): array
    {
        return [
            ['title' => 'Slope at the start', 'text' => 'The same slope Euler’s method uses.', 'math' => 'k_1=f(x_i,y_i)'],
            ['title' => 'Two slopes at the midpoint', 'text' => 'Estimate the midpoint height using k₁, read the slope there (k₂), then re-estimate the midpoint height using k₂ and read the slope again (k₃).', 'math' => 'k_2=f\\left(x_i+\\tfrac h2,\\,y_i+\\tfrac h2k_1\\right),\\quad k_3=f\\left(x_i+\\tfrac h2,\\,y_i+\\tfrac h2k_2\\right)'],
            ['title' => 'Slope at the end', 'text' => 'Use k₃ to estimate the height at the end of the step and read the slope there.', 'math' => 'k_4=f(x_i+h,\\,y_i+hk_3)'],
            ['title' => 'Blend the four slopes', 'text' => 'The midpoint slopes count twice, the end slopes once, matching the weights of Simpson’s rule.', 'math' => 'y_{i+1}=y_i+\\frac h6(k_1+2k_2+2k_3+k_4)'],
        ];
    }

    protected function pyBody(array $q): string { return "    k1 = f(x, y)\n    k2 = f(x + h / 2, y + h / 2 * k1)\n    k3 = f(x + h / 2, y + h / 2 * k2)\n    k4 = f(x + h, y + h * k3)\n    y += h / 6 * (k1 + 2 * k2 + 2 * k3 + k4)\n"; }
    protected function cBody(array $q): string { return "        double k1 = f(x, y);\n        double k2 = f(x + h / 2, y + h / 2 * k1);\n        double k3 = f(x + h / 2, y + h / 2 * k2);\n        double k4 = f(x + h, y + h * k3);\n        y += h / 6 * (k1 + 2 * k2 + 2 * k3 + k4);\n"; }
}

<?php
declare(strict_types=1);

final class Heun extends OdeEngine
{
    public function key(): string { return 'heun'; }
    public function name(): string { return 'Heun’s Method'; }
    protected function columns(): array { return ['k1', 'k2']; }
    protected function labels(): array { return ['k1' => 'k_1', 'k2' => 'k_2']; }
    protected function headings(): array { return ['k₁', 'k₂']; }
    protected function order(): string { return '2'; }
    protected function formulaTex(): string { return 'k_1=f(x_i,y_i),\\quad k_2=f(x_i+h,\\,y_i+hk_1),\\quad y_{i+1}=y_i+\\frac{h}{2}(k_1+k_2)'; }

    protected function advance(OdeExpression $f, float $x, float $y, float $h, array $context): array
    {
        $k1 = $f->evaluate($x, $y);
        $k2 = $f->evaluate($x + $h, $y + $h * $k1);
        return [$y + $h / 2 * ($k1 + $k2), ['k1' => $k1, 'k2' => $k2]];
    }

    protected function explanation(): array
    {
        return [
            ['title' => 'Predict with Euler', 'text' => 'Take an Euler step to guess where the solution will be at the end of the interval.', 'math' => 'y^{*}=y_i+hk_1,\\quad k_1=f(x_i,y_i)'],
            ['title' => 'Measure the slope there', 'text' => 'Evaluate the slope at the predicted end point.', 'math' => 'k_2=f(x_{i+1},y^{*})'],
            ['title' => 'Correct with the average slope', 'text' => 'Use the average of the slopes at the two ends, like the trapezoidal rule. This is why Heun’s method is also called the improved Euler or predictor–corrector method.', 'math' => 'y_{i+1}=y_i+\\frac{h}{2}(k_1+k_2)'],
        ];
    }

    protected function pyBody(array $q): string { return "    k1 = f(x, y)\n    k2 = f(x + h, y + h * k1)\n    y += h / 2 * (k1 + k2)\n"; }
    protected function cBody(array $q): string { return "        double k1 = f(x, y);\n        double k2 = f(x + h, y + h * k1);\n        y += h / 2 * (k1 + k2);\n"; }
}

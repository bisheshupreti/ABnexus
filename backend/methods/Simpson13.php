<?php
declare(strict_types=1);

final class Simpson13 extends Quadrature
{
    public function key(): string { return 'simpson_13'; }
    public function name(): string { return 'Simpson’s 1/3 Rule'; }
    public function defaults(): array { return ['f' => '4/(1+x^2)', 'a' => 0, 'b' => 1, 'n' => 8]; }
    protected function validCount(int $n): bool { return $n >= 2 && $n % 2 === 0; }
    protected function requirement(): string { return 'n must be even (2, 4, 6, …) because each parabola uses two subintervals.'; }
    protected function order(): int { return 4; }
    protected function span(): int { return 2; }
    protected function scale(float $h): float { return $h / 3; }
    protected function weights(int $n): array { return array_map(static fn($i) => $i === 0 || $i === $n ? 1 : ($i % 2 ? 4 : 2), range(0, $n)); }
    protected function formulaTex(): string { return '\\int_a^b f(x)\\,dx\\approx\\frac{h}{3}\\left[f(x_0)+4\\sum_{\\text{odd }i}f(x_i)+2\\sum_{\\text{even }i}f(x_i)+f(x_n)\\right]'; }

    protected function explanation(): array
    {
        return [
            ['title' => 'Use an even number of pieces', 'text' => 'Simpson’s rule works on pairs of subintervals, so n must be even.', 'math' => 'h=\\frac{b-a}{n},\\quad n=2,4,6,\\dots'],
            ['title' => 'Fit a parabola through three points', 'text' => 'Over each pair of subintervals, replace the curve with the parabola through the three heights. Its exact area is one third of h times a weighted sum.', 'math' => '\\frac{h}{3}\\left[f(x_{i-1})+4f(x_i)+f(x_{i+1})\\right]'],
            ['title' => 'Combine the panels', 'text' => 'Neighbouring parabolas share an end point, so odd-numbered nodes get weight 4 and even-numbered interior nodes get weight 2.', 'math' => '\\frac{h}{3}\\left[f_0+4f_1+2f_2+4f_3+\\cdots+4f_{n-1}+f_n\\right]'],
        ];
    }

    protected function pyLoop(): string { return "    total += (4 if i % 2 else 2) * f(a + i * h)\n"; }
    protected function cLoop(): string { return "    for (int i = 1; i < n; i++) total += (i % 2 ? 4 : 2) * f(a + i * h);\n"; }
    protected function pyMultiplier(): string { return 'h / 3'; }
    protected function cMultiplier(): string { return 'h / 3'; }
}

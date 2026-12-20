<?php
declare(strict_types=1);

final class Simpson38 extends Quadrature
{
    public function key(): string { return 'simpson_38'; }
    public function name(): string { return 'Simpson’s 3/8 Rule'; }
    public function defaults(): array { return ['f' => '4/(1+x^2)', 'a' => 0, 'b' => 1, 'n' => 6]; }
    protected function validCount(int $n): bool { return $n >= 3 && $n % 3 === 0; }
    protected function requirement(): string { return 'n must be a multiple of 3 (3, 6, 9, …) because each cubic uses three subintervals.'; }
    protected function order(): int { return 4; }
    protected function span(): int { return 3; }
    protected function scale(float $h): float { return 3 * $h / 8; }
    protected function weights(int $n): array { return array_map(static fn($i) => $i === 0 || $i === $n ? 1 : ($i % 3 === 0 ? 2 : 3), range(0, $n)); }
    protected function formulaTex(): string { return '\\int_a^b f(x)\\,dx\\approx\\frac{3h}{8}\\left[f(x_0)+3f(x_1)+3f(x_2)+2f(x_3)+\\cdots+f(x_n)\\right]'; }

    protected function explanation(): array
    {
        return [
            ['title' => 'Use a multiple of three pieces', 'text' => 'The 3/8 rule works on groups of three subintervals.', 'math' => 'h=\\frac{b-a}{n},\\quad n=3,6,9,\\dots'],
            ['title' => 'Fit a cubic through four points', 'text' => 'Over each group, replace the curve with the cubic through the four heights and integrate it exactly.', 'math' => '\\frac{3h}{8}\\left[f_{i}+3f_{i+1}+3f_{i+2}+f_{i+3}\\right]'],
            ['title' => 'Combine the groups', 'text' => 'Groups share their end points, so every node that is a multiple of three (apart from the two ends) carries weight 2 and all others carry weight 3.', 'math' => '\\frac{3h}{8}\\left[f_0+3f_1+3f_2+2f_3+3f_4+3f_5+2f_6+\\cdots+f_n\\right]'],
        ];
    }

    protected function pyLoop(): string { return "    total += (2 if i % 3 == 0 else 3) * f(a + i * h)\n"; }
    protected function cLoop(): string { return "    for (int i = 1; i < n; i++) total += (i % 3 == 0 ? 2 : 3) * f(a + i * h);\n"; }
    protected function pyMultiplier(): string { return '3 * h / 8'; }
    protected function cMultiplier(): string { return '3 * h / 8'; }
}

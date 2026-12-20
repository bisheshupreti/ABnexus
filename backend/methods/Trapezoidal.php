<?php
declare(strict_types=1);

final class Trapezoidal extends Quadrature
{
    public function key(): string { return 'trapezoidal'; }
    public function name(): string { return 'Trapezoidal Rule'; }
    public function defaults(): array { return ['f' => '4/(1+x^2)', 'a' => 0, 'b' => 1, 'n' => 8]; }
    protected function validCount(int $n): bool { return $n >= 1; }
    protected function requirement(): string { return 'Any whole number of subintervals from 1 to ' . self::MAX_PANELS . '.'; }
    protected function order(): int { return 2; }
    protected function span(): int { return 1; }
    protected function scale(float $h): float { return $h / 2; }
    protected function weights(int $n): array { return array_map(static fn($i) => $i === 0 || $i === $n ? 1 : 2, range(0, $n)); }
    protected function formulaTex(): string { return '\\int_a^b f(x)\\,dx\\approx\\frac{h}{2}\\left[f(x_0)+2\\sum_{i=1}^{n-1}f(x_i)+f(x_n)\\right]'; }

    protected function explanation(): array
    {
        return [
            ['title' => 'Split the interval', 'text' => 'Divide [a, b] into n equal pieces of width h.', 'math' => 'h=\\frac{b-a}{n},\\quad x_i=a+ih'],
            ['title' => 'Replace each piece by a trapezoid', 'text' => 'Join the curve’s heights at the two ends of a piece with a straight line. The area of one trapezoid is the average height times the width.', 'math' => '\\frac{h}{2}\\left[f(x_{i-1})+f(x_i)\\right]'],
            ['title' => 'Add them up', 'text' => 'Every interior height is used by two neighbouring trapezoids, so it carries weight 2; the two end heights carry weight 1.', 'math' => '\\frac{h}{2}\\left[f(x_0)+2f(x_1)+\\cdots+2f(x_{n-1})+f(x_n)\\right]'],
        ];
    }

    protected function pyLoop(): string { return "    total += 2 * f(a + i * h)\n"; }
    protected function cLoop(): string { return "    for (int i = 1; i < n; i++) total += 2 * f(a + i * h);\n"; }
    protected function pyMultiplier(): string { return 'h / 2'; }
    protected function cMultiplier(): string { return 'h / 2'; }
}

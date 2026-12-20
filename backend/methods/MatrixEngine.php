<?php
declare(strict_types=1);

/** Shared behaviour for engines whose main input is a square matrix typed as rows of numbers. */
abstract class MatrixEngine extends Engine
{
    public const DEFAULT_MATRIX = "2 1 -1\n-3 -1 2\n-2 1 2";

    protected static function matrixField(string $key = 'A', string $label = 'Coefficient matrix A'): array
    {
        return self::textField($key, $label, 'One row per line, entries separated by spaces. Use 2×2 up to 8×8.', 'textarea') + ['data_type' => 'MATRIX'];
    }

    protected static function vectorField(string $key, string $label, string $help = 'Separate the numbers with spaces.'): array
    {
        return self::textField($key, $label, $help) + ['data_type' => 'VECTOR'];
    }

    protected function matrix(array $q): array
    {
        return Matrix::parseSquare($q['A']);
    }

    protected function vector(array $q, string $key, string $label, int $n): array
    {
        return Matrix::parseVector($q[$key], $n, $label);
    }

    protected static function matrixLines(array $a): string
    {
        return implode("\n", array_map(static fn($row) => self::line($row), $a));
    }

    /** Labels x₁ … xₙ keyed by x1 … xn, used for metrics and table headings. */
    protected static function unknowns(int $n, string $base = 'x'): array
    {
        $out = [];
        for ($i = 1; $i <= $n; $i++)
            $out[$base . $i] = $base . self::sub($i);
        return $out;
    }

    protected function size(array $q): int
    {
        return count($this->matrix($q));
    }
}

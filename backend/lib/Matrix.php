<?php
declare(strict_types=1);

/** Dense-matrix helpers shared by every linear-algebra engine. Matrices are lists of rows. */
final class Matrix
{
    public const MIN_SIZE = 2;
    public const MAX_SIZE = 8;
    public const MAX_ABS = 1e8;

    /** Reads rows separated by new lines or semicolons; entries are separated by spaces or commas. */
    public static function parse(string $text, string $label = 'matrix'): array
    {
        $lines = preg_split('/[\r\n;]+/', trim($text)) ?: [];
        $rows = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '')
                continue;
            $row = [];
            foreach (preg_split('/[\s,]+/', $line) as $cell)
                $row[] = self::number($cell, $label);
            $rows[] = $row;
        }
        if (!$rows)
            throw new InvalidArgumentException('Enter the ' . $label . '.');
        if (count($rows) > self::MAX_SIZE)
            throw new InvalidArgumentException('Use at most ' . self::MAX_SIZE . ' rows in the ' . $label . '.');
        foreach ($rows as $row)
            if (count($row) !== count($rows[0]))
                throw new InvalidArgumentException('Every row of the ' . $label . ' must have the same number of entries.');
        return $rows;
    }

    /** Reads a square coefficient matrix and checks its size. */
    public static function parseSquare(string $text, string $label = 'coefficient matrix'): array
    {
        $m = self::parse($text, $label);
        $n = count($m);
        if ($n < self::MIN_SIZE || count($m[0]) !== $n)
            throw new InvalidArgumentException('The ' . $label . ' must be square, from ' . self::MIN_SIZE . '×' . self::MIN_SIZE . ' to ' . self::MAX_SIZE . '×' . self::MAX_SIZE . '.');
        return $m;
    }

    /** Reads n numbers separated by spaces, commas, new lines or semicolons. */
    public static function parseVector(string $text, int $length, string $label): array
    {
        $cells = preg_split('/[\s,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($cells) !== $length)
            throw new InvalidArgumentException('The ' . $label . ' needs exactly ' . $length . ' numbers.');
        return array_map(static fn($c) => self::number($c, $label), $cells);
    }

    private static function number(string $cell, string $label): float
    {
        if (!is_numeric($cell) || !is_finite((float) $cell) || abs((float) $cell) > self::MAX_ABS)
            throw new InvalidArgumentException('Use finite numbers within ±100000000 in the ' . $label . '.');
        return (float) $cell;
    }

    /** Reads a list of numbers of any length between $min and $max. */
    public static function parseList(string $text, string $label, int $min, int $max): array
    {
        $cells = preg_split('/[\s,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($cells) < $min || count($cells) > $max)
            throw new InvalidArgumentException('Enter between ' . $min . ' and ' . $max . ' numbers for the ' . $label . '.');
        return array_map(static fn($c) => self::number($c, $label), $cells);
    }

    /** Solves Ax = b by elimination with partial pivoting; null when A is singular. */
    public static function solve(array $a, array $b): ?array
    {
        $n = count($a);
        $m = self::augment($a, $b);
        $limit = self::pivotLimit($a);
        for ($k = 0; $k < $n; $k++) {
            $p = $k;
            for ($i = $k + 1; $i < $n; $i++)
                if (abs($m[$i][$k]) > abs($m[$p][$k]))
                    $p = $i;
            if (abs($m[$p][$k]) <= $limit)
                return null;
            [$m[$k], $m[$p]] = [$m[$p], $m[$k]];
            for ($i = $k + 1; $i < $n; $i++) {
                $f = $m[$i][$k] / $m[$k][$k];
                for ($j = $k; $j <= $n; $j++)
                    $m[$i][$j] -= $f * $m[$k][$j];
            }
        }
        $x = array_fill(0, $n, 0.0);
        for ($i = $n - 1; $i >= 0; $i--) {
            $s = $m[$i][$n];
            for ($j = $i + 1; $j < $n; $j++)
                $s -= $m[$i][$j] * $x[$j];
            $x[$i] = $s / $m[$i][$i];
        }
        return $x;
    }

    public static function identity(int $n): array
    {
        $m = [];
        for ($i = 0; $i < $n; $i++)
            for ($j = 0; $j < $n; $j++)
                $m[$i][$j] = $i === $j ? 1.0 : 0.0;
        return $m;
    }

    public static function augment(array $a, array $b): array
    {
        foreach ($a as $i => $row)
            $a[$i][] = $b[$i];
        return $a;
    }

    public static function times(array $a, array $v): array
    {
        return array_map(static fn($row) => array_sum(array_map(static fn($x, $y) => $x * $y, $row, $v)), $a);
    }

    public static function product(array $a, array $b): array
    {
        $out = [];
        foreach ($a as $i => $row)
            foreach (array_keys($b[0]) as $j) {
                $s = 0.0;
                foreach ($row as $k => $v)
                    $s += $v * $b[$k][$j];
                $out[$i][$j] = $s;
            }
        return $out;
    }

    public static function normInf(array $v): float
    {
        return $v ? max(array_map('abs', $v)) : 0.0;
    }

    public static function maxAbs(array $m): float
    {
        return max(array_map([self::class, 'normInf'], $m));
    }

    /** Largest absolute difference between two same-shaped matrices. */
    public static function distance(array $a, array $b): float
    {
        $worst = 0.0;
        foreach ($a as $i => $row)
            foreach ($row as $j => $v)
                $worst = max($worst, abs($v - $b[$i][$j]));
        return $worst;
    }

    /** Residual ‖Ax − b‖∞. */
    public static function residual(array $a, array $x, array $b): float
    {
        return self::normInf(array_map(static fn($ax, $bi) => $ax - $bi, self::times($a, $x), $b));
    }

    /** True when every row is strictly diagonally dominant. */
    public static function diagonallyDominant(array $a): bool
    {
        foreach ($a as $i => $row) {
            $off = 0.0;
            foreach ($row as $j => $v)
                if ($j !== $i)
                    $off += abs($v);
            if (abs($row[$i]) <= $off)
                return false;
        }
        return true;
    }

    /** Smallest pivot magnitude treated as nonzero for a matrix of this scale. */
    public static function pivotLimit(array $a): float
    {
        return 1e-12 * max(1.0, self::maxAbs($a));
    }

    public static function allFinite(array $values): bool
    {
        foreach ($values as $v)
            if (is_array($v) ? !self::allFinite($v) : !is_finite((float) $v))
                return false;
        return true;
    }
}

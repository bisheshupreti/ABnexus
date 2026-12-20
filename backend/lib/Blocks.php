<?php
declare(strict_types=1);

/** Builders for the result blocks that the browser knows how to draw. */
final class Blocks
{
    public static function text(string $title, string $text): array
    {
        return ['type' => 'text', 'title' => $title, 'text' => $text];
    }

    public static function math(string $title, string $tex): array
    {
        return ['type' => 'math', 'title' => $title, 'tex' => $tex];
    }

    /** $items is a map of label => number (or text). */
    public static function metrics(string $title, array $items): array
    {
        $list = [];
        foreach ($items as $label => $value)
            $list[] = ['label' => (string) $label, 'value' => $value];
        return ['type' => 'metrics', 'title' => $title, 'items' => $list];
    }

    public static function matrix(string $title, array $values): array
    {
        return ['type' => 'matrix', 'title' => $title, 'values' => $values];
    }

    /** A titled series of matrices, for example the stages of an elimination. */
    public static function matrices(string $title, array $items): array
    {
        return ['type' => 'matrices', 'title' => $title, 'items' => $items];
    }

    /** Each item: title, text and an optional TeX string in math. */
    public static function steps(string $title, array $items): array
    {
        return ['type' => 'steps', 'title' => $title, 'items' => $items];
    }

    public static function table(string $title, array $columns, array $rows): array
    {
        return ['type' => 'table', 'title' => $title, 'columns' => $columns, 'rows' => $rows];
    }

    /** A chart described as Plotly traces; one shared renderer draws every method's chart. */
    public static function plot(string $title, array $traces, array $layout = []): array
    {
        return ['type' => 'graph', 'title' => $title, 'plot' => ['data' => $traces, 'layout' => $layout]];
    }

    public static function line(string $name, array $x, array $y, string $color, array $extra = []): array
    {
        return $extra + ['x' => $x, 'y' => $y, 'mode' => 'lines', 'name' => $name, 'line' => ['color' => $color, 'width' => 2]];
    }

    public static function points(string $name, array $x, array $y, string $color, int $size = 9): array
    {
        return ['x' => $x, 'y' => $y, 'mode' => 'markers', 'name' => $name, 'marker' => ['color' => $color, 'size' => $size]];
    }

    /** Error-versus-iteration chart on a log axis; zero errors are skipped. */
    public static function errorPlot(array $rows, string $key = 'error'): array
    {
        $n = $e = [];
        foreach ($rows as $row)
            if (isset($row[$key]) && $row[$key] > 0) {
                $n[] = $row['n'];
                $e[] = $row[$key];
            }
        return self::plot('Error at each iteration', [self::line('Error', $n, $e, '#087e76', ['mode' => 'lines+markers'])], [
            'xaxis' => ['title' => 'Iteration'],
            'yaxis' => ['title' => 'Error', 'type' => 'log'],
        ]);
    }

    /** Evenly spaced sample of a function over [a, b] for curve drawing. */
    public static function sample(callable $f, float $a, float $b, int $count = 160): array
    {
        $x = $y = [];
        for ($i = 0; $i <= $count; $i++) {
            $t = $a + ($b - $a) * $i / $count;
            try {
                $v = $f($t);
            } catch (Throwable) {
                $v = null;
            }
            $x[] = $t;
            $y[] = $v !== null && is_finite($v) && abs($v) < 1e12 ? $v : null;
        }
        return [$x, $y];
    }
}

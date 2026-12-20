<?php
/** Working extension example: a direct solution with no iteration table. */
$defaults = ['a' => 2, 'b' => 1, 'c' => 5, 'd' => 1, 'e' => -1, 'f' => 1];
$labels = [
    'a' => 'First equation · x coefficient',
    'b' => 'First equation · y coefficient',
    'c' => 'First equation · right side',
    'd' => 'Second equation · x coefficient',
    'e' => 'Second equation · y coefficient',
    'f' => 'Second equation · right side',
];
$fields = [];
foreach ($labels as $key => $label) {
    $fields[] = [
        'key' => $key,
        'label' => $label,
        'type' => 'number',
        'required' => true,
        'min' => -1e8,
        'max' => 1e8,
        'step' => 'any',
    ];
}
return [
    'name' => 'Linear system 2 × 2 · extension example',
    'family' => 'Linear Equations',
    'presentation' => 'blocks',
    'capabilities' => ['solver' => true, 'iteration' => false, 'code' => false],
    'defaults' => $defaults,
    'fields' => $fields,
    'normalize' => static function (array $raw) use ($defaults): array {
        $q = [];
        foreach ($defaults as $key => $default) {
            $v = $raw[$key] ?? $default;
            if (is_bool($v) || !is_scalar($v) || !is_numeric($v) || !is_finite((float) $v) || abs((float) $v) > 1e8) {
                throw new InvalidArgumentException('Enter a finite coefficient within ±100000000 for ' . $key . '.');
            }
            $q[$key] = (float) $v;
        }
        return $q;
    },
    'solve' => static function (array $q): array {
        ['a' => $a, 'b' => $b, 'c' => $c, 'd' => $d, 'e' => $e, 'f' => $f] = $q;
        $det = $a * $e - $b * $d;
        $scale = max(abs($a * $e), abs($b * $d), 1e-300);
        if (abs($det) <= 1e-12 * $scale) {
            return [
                'status' => 'failed',
                'message' =>
                    'The system is singular or too close to singular for this teaching example. A reliable unique solution was not established.',
                'blocks' => [
                    [
                        'type' => 'text',
                        'title' => 'Check the equations',
                        'text' =>
                            'Use independent equations. A zero determinant can mean no solution or infinitely many solutions.',
                    ],
                ],
            ];
        }
        $dx = $c * $e - $b * $f;
        $dy = $a * $f - $c * $d;
        $x = $dx / $det;
        $y = $dy / $det;
        $residual = max(abs($a * $x + $b * $y - $c), abs($d * $x + $e * $y - $f));
        if (!is_finite($x) || !is_finite($y) || !is_finite($residual)) {
            return ['status' => 'failed', 'message' => 'The result exceeds the finite numerical range.'];
        }
        return [
            'status' => 'converged',
            'message' =>
                'Solved directly using determinants. This method has no iterative stopping tolerance or iteration table.',
            'residual' => $residual,
            'data' => ['x' => $x, 'y' => $y, 'det' => $det, 'dx' => $dx, 'dy' => $dy],
            'blocks' => [
                [
                    'type' => 'metrics',
                    'title' => 'Solution',
                    'items' => [
                        ['label' => 'x', 'value' => $x],
                        ['label' => 'y', 'value' => $y],
                        ['label' => 'Maximum equation residual', 'value' => $residual],
                    ],
                ],
                [
                    'type' => 'matrix',
                    'title' => 'Augmented coefficient matrix',
                    'values' => [[$a, $b, $c], [$d, $e, $f]],
                ],
                [
                    'type' => 'steps',
                    'title' => 'Follow the calculation',
                    'items' => [
                        [
                            'title' => 'Calculate the determinant',
                            'text' =>
                                'Multiply across each diagonal and subtract. A nonzero determinant allows a unique solution.',
                            'math' => 'D=ae-bd',
                        ],
                        [
                            'title' => 'Replace one column at a time',
                            'text' =>
                                'Replace the x column with the right sides to obtain Dx. Replace the y column to obtain Dy.',
                            'math' => 'D_x=ce-bf,\\qquad D_y=af-cd',
                        ],
                        [
                            'title' => 'Divide by the determinant',
                            'text' => 'Use these two ratios, then substitute into both original equations.',
                            'math' => 'x=\\frac{D_x}{D},\\qquad y=\\frac{D_y}{D}',
                        ],
                    ],
                ],
                [
                    'type' => 'metrics',
                    'title' => 'Determinants',
                    'items' => [
                        ['label' => 'D', 'value' => $det],
                        ['label' => 'Dx', 'value' => $dx],
                        ['label' => 'Dy', 'value' => $dy],
                    ],
                ],
                ['type' => 'graph', 'title' => 'Where the equations meet', 'key' => 'linear-system'],
            ],
        ];
    },
];

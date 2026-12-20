<?php
declare(strict_types=1);

/** Jacobi iteration: every unknown is updated from the previous pass only. */
final class Jacobi extends IterativeLinear
{
    public function key(): string
    {
        return 'jacobi';
    }

    public function name(): string
    {
        return 'Jacobi Iteration';
    }

    protected function sweep(array $A, array $b, array $x): array
    {
        $next = [];
        foreach ($A as $i => $row) {
            $s = $b[$i];
            foreach ($row as $j => $v)
                if ($j !== $i)
                    $s -= $v * $x[$j];
            $next[$i] = $s / $row[$i];
        }
        return $next;
    }

    protected function updateTex(): string
    {
        return 'x_i^{(k+1)}=\\frac{1}{a_{ii}}\\left(b_i-\\sum_{j\\ne i}a_{ij}x_j^{(k)}\\right)';
    }

    protected function updateText(): string
    {
        return 'Every new value uses only the previous estimate, so all unknowns could be updated at the same time.';
    }

    protected function pyLoop(): string
    {
        return "    new = [(b[i] - sum(a[i][j] * x[j] for j in range(n) if j != i)) / a[i][i] for i in range(n)]\n    error = max(abs(new[i] - x[i]) for i in range(n))\n    x = new\n";
    }

    protected function cLoop(): string
    {
        return "        double error = 0;\n        for (int i = 0; i < n; i++) {\n            double s = b[i];\n            for (int j = 0; j < n; j++) if (j != i) s -= a[i][j] * x[j];\n            next[i] = s / a[i][i];\n            error = fmax(error, fabs(next[i] - x[i]));\n        }\n        for (int i = 0; i < n; i++) x[i] = next[i];\n";
    }
}

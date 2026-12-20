<?php
declare(strict_types=1);

/** Gauss-Seidel iteration: new values are used immediately within the same pass. */
final class GaussSeidel extends IterativeLinear
{
    public function key(): string
    {
        return 'gauss_seidel';
    }

    public function name(): string
    {
        return 'Gauss-Seidel Iterative Method';
    }

    protected function sweep(array $A, array $b, array $x): array
    {
        foreach ($A as $i => $row) {
            $s = $b[$i];
            foreach ($row as $j => $v)
                if ($j !== $i)
                    $s -= $v * $x[$j];
            $x[$i] = $s / $row[$i];
        }
        return $x;
    }

    protected function updateTex(): string
    {
        return 'x_i^{(k+1)}=\\frac{1}{a_{ii}}\\left(b_i-\\sum_{j<i}a_{ij}x_j^{(k+1)}-\\sum_{j>i}a_{ij}x_j^{(k)}\\right)';
    }

    protected function updateText(): string
    {
        return 'Values already improved in this pass are used straight away, which usually makes Gauss-Seidel converge faster than Jacobi.';
    }

    protected function pyLoop(): string
    {
        return "    old = x[:]\n    for i in range(n):\n        x[i] = (b[i] - sum(a[i][j] * x[j] for j in range(n) if j != i)) / a[i][i]\n    error = max(abs(x[i] - old[i]) for i in range(n))\n";
    }

    protected function cLoop(): string
    {
        return "        double error = 0;\n        for (int i = 0; i < n; i++) {\n            double s = b[i];\n            for (int j = 0; j < n; j++) if (j != i) s -= a[i][j] * x[j];\n            s /= a[i][i];\n            error = fmax(error, fabs(s - x[i]));\n            x[i] = s;\n        }\n";
    }
}

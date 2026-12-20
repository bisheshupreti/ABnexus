<?php
declare(strict_types=1);

final class NewtonForward extends FiniteDifference
{
    public function key(): string
    {
        return 'newton_forward';
    }

    public function name(): string
    {
        return 'Newton’s Forward Difference Interpolation';
    }

    protected function forward(): bool
    {
        return true;
    }
}

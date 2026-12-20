<?php
declare(strict_types=1);

final class NewtonBackward extends FiniteDifference
{
    public function key(): string
    {
        return 'newton_backward';
    }

    public function name(): string
    {
        return 'Newton’s Backward Difference Interpolation';
    }

    protected function forward(): bool
    {
        return false;
    }
}

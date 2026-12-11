<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano;

final class SystemClock implements Clock
{
    public function now(): int
    {
        return time();
    }
}

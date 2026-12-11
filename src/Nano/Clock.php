<?php

declare(strict_types=1);

namespace DhyabiNanoUcp\Nano;

interface Clock
{
    public function now(): int;
}

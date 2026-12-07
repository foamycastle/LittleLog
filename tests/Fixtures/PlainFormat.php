<?php

namespace Foamycastle\LittleLog\Tests\Fixtures;

use Foamycastle\LittleLog\LogFormat;

/** Deterministic output: "<level> <message>", no timestamp. */
final class PlainFormat extends LogFormat
{
    protected function formatMessage(): string
    {
        return $this->getLogEntry()->getLevel() . ' ' . $this->getLogEntry()->getMessage();
    }
}

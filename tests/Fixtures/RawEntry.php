<?php

namespace Foamycastle\LittleLog\Tests\Fixtures;

use DateTimeImmutable;
use DateTimeZone;
use Foamycastle\LittleLog\LogEntryInterface;

/**
 * Implements the interface directly, with no validation, so tests can
 * hand storage an entry whose level is not a valid PSR-3 level.
 */
final class RawEntry implements LogEntryInterface
{
    private DateTimeImmutable $timestamp;

    public function __construct(private string $level, private string $message = '')
    {
        $this->timestamp = new DateTimeImmutable('2026-01-01T12:00:00+00:00');
    }

    public function getTimestamp(): DateTimeImmutable { return $this->timestamp; }
    public function setTimestamp(DateTimeImmutable $timeStamp): void { $this->timestamp = $timeStamp; }
    public function getTimezone(): ?DateTimeZone { return $this->timestamp->getTimezone(); }
    public function setTimezone(DateTimeZone $timezone): void { $this->timestamp = $this->timestamp->setTimezone($timezone); }
    public function getLevel(): string { return $this->level; }
    public function setLevel(string $level): void { $this->level = $level; }
    public function getMessage(): string { return $this->message; }
    public function setMessage(string $message): void { $this->message = $message; }
    public function getContext(): array { return []; }
    public function setContext(array $context): void {}
}

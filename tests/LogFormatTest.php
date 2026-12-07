<?php

namespace Foamycastle\LittleLog\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Foamycastle\LittleLog\LineFormat;
use Foamycastle\LittleLog\LogFormat;
use Foamycastle\LittleLog\Tests\Fixtures\TestEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

#[CoversClass(LogFormat::class)]
#[CoversClass(LineFormat::class)]
final class LogFormatTest extends TestCase
{
    private function entry(string $level = LogLevel::ERROR, string $message = 'boom'): TestEntry
    {
        $entry = new TestEntry($level, $message);
        $entry->setTimestamp(new DateTimeImmutable('2026-01-01T12:00:00', new DateTimeZone('UTC')));
        return $entry;
    }

    public function testIsStringable(): void
    {
        self::assertInstanceOf(\Stringable::class, new LineFormat($this->entry()));
    }

    public function testHoldsTheEntryItWasBuiltWith(): void
    {
        $entry = $this->entry();
        $format = new LineFormat($entry);

        self::assertSame($entry, $format->getLogEntry());
    }

    public function testSetLogEntrySwapsTheEntry(): void
    {
        $format = new LineFormat($this->entry(LogLevel::ERROR, 'first'));
        $second = $this->entry(LogLevel::INFO, 'second');

        $format->setLogEntry($second);

        self::assertSame($second, $format->getLogEntry());
        self::assertSame('2026-01-01T12:00:00+00:00 info second', (string)$format);
    }

    public function testLineFormatLayout(): void
    {
        self::assertSame(
            '2026-01-01T12:00:00+00:00 error boom',
            (string)new LineFormat($this->entry())
        );
    }

    public function testLineFormatHasNoLineEnding(): void
    {
        $out = (string)new LineFormat($this->entry());

        self::assertStringEndsNotWith("\n", $out);
        self::assertStringEndsNotWith("\r", $out);
    }

    public function testLineFormatUsesTheEntryTimezone(): void
    {
        $entry = $this->entry();
        $entry->setTimezone(new DateTimeZone('Asia/Tokyo'));

        self::assertSame('2026-01-01T21:00:00+09:00 error boom', (string)new LineFormat($entry));
    }

    public function testOutputReflectsLaterChangesToTheEntry(): void
    {
        $entry = $this->entry();
        $format = new LineFormat($entry);
        self::assertSame('2026-01-01T12:00:00+00:00 error boom', (string)$format);

        $entry->setMessage('changed');
        $entry->setLevel(LogLevel::ALERT);

        self::assertSame('2026-01-01T12:00:00+00:00 alert changed', (string)$format);
    }

    public function testMultilineMessageStaysOnOneLine(): void
    {
        $out = (string)new LineFormat($this->entry(LogLevel::ERROR, "a\nb"));

        self::assertSame('2026-01-01T12:00:00+00:00 error a -- b', $out);
    }
}

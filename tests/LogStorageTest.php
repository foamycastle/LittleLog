<?php

namespace Foamycastle\LittleLog\Tests;

use Foamycastle\LittleLog\LineFormat;
use Foamycastle\LittleLog\LogEntry;
use Foamycastle\LittleLog\LogFormat;
use Foamycastle\LittleLog\LogStorage;
use Foamycastle\LittleLog\LogStorageInterface;
use Foamycastle\LittleLog\Tests\Fixtures\AbstractFormat;
use Foamycastle\LittleLog\Tests\Fixtures\PlainFormat;
use Foamycastle\LittleLog\Tests\Fixtures\PrivateCtorFormat;
use Foamycastle\LittleLog\Tests\Fixtures\RawEntry;
use Foamycastle\LittleLog\Tests\Fixtures\SpyStorage;
use Foamycastle\LittleLog\Tests\Fixtures\TestEntry;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

#[CoversClass(LogStorage::class)]
final class LogStorageTest extends TestCase
{
    // ---- constructor ----------------------------------------------------

    public function testImplementsTheStorageInterface(): void
    {
        self::assertInstanceOf(LogStorageInterface::class, new SpyStorage(PlainFormat::class));
    }

    public static function badFormatters(): array
    {
        return [
            'not a LogFormat'      => [\stdClass::class],
            'nonexistent class'    => ['No\\Such\\Format'],
            'empty string'         => [''],
            'the abstract base'    => [LogFormat::class],
            'abstract subclass'    => [AbstractFormat::class],
            'private constructor'  => [PrivateCtorFormat::class],
        ];
    }

    #[DataProvider('badFormatters')]
    public function testRejectsFormatterThatCannotBeUsed(string $formatter): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SpyStorage($formatter);
    }

    public function testRejectsInvalidMinimumLevel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SpyStorage(PlainFormat::class, 'verbose');
    }

    public function testAcceptsMinimumLevelInAnyCase(): void
    {
        $storage = new SpyStorage(PlainFormat::class, 'ERROR');
        $storage->write(new TestEntry(LogLevel::CRITICAL));
        $storage->write(new TestEntry(LogLevel::WARNING));

        self::assertCount(1, $storage->written);
    }

    public function testDefaultMinimumLevelIsDebugSoEverythingIsWritten(): void
    {
        $storage = new SpyStorage(PlainFormat::class);
        foreach (LogEntry::SEVERITY_RANK as $level) {
            $storage->write(new TestEntry($level));
        }

        self::assertCount(8, $storage->written);
    }

    // ---- createFormatter ------------------------------------------------

    public function testCreateFormatterBuildsTheConfiguredClassForTheEntry(): void
    {
        $storage = new SpyStorage(LineFormat::class);
        $entry = new TestEntry();

        $format = $storage->exposeCreateFormatter($entry);

        self::assertInstanceOf(LineFormat::class, $format);
        self::assertSame($entry, $format->getLogEntry());
    }

    public function testCreateFormatterReturnsANewInstanceEachTime(): void
    {
        $storage = new SpyStorage(PlainFormat::class);
        $entry = new TestEntry();

        self::assertNotSame($storage->exposeCreateFormatter($entry), $storage->exposeCreateFormatter($entry));
    }

    // ---- level filtering ------------------------------------------------

    /**
     * Every (minimum, entry) pair: written when entry rank <= minimum rank.
     */
    public static function levelMatrix(): iterable
    {
        foreach (LogEntry::SEVERITY_RANK as $minRank => $minimum) {
            foreach (LogEntry::SEVERITY_RANK as $entryRank => $level) {
                yield "min $minimum, entry $level" => [$minimum, $level, $entryRank <= $minRank];
            }
        }
    }

    #[DataProvider('levelMatrix')]
    public function testFiltersByMinimumLevelInclusively(string $minimum, string $level, bool $expectWritten): void
    {
        $storage = new SpyStorage(PlainFormat::class, $minimum);
        $storage->write(new TestEntry($level));

        self::assertCount($expectWritten ? 1 : 0, $storage->written);
    }

    public function testEntryWithInvalidLevelIsDroppedSilently(): void
    {
        $storage = new SpyStorage(PlainFormat::class);
        $storage->write(new RawEntry('verbose'));

        self::assertSame([], $storage->written);
    }

    public function testEntryLevelIsComparedCaseInsensitively(): void
    {
        $storage = new SpyStorage(PlainFormat::class, LogLevel::ERROR);
        $storage->write(new RawEntry('CRITICAL'));
        $storage->write(new RawEntry('INFO'));

        self::assertCount(1, $storage->written);
    }

    public function testWrittenEntryIsTheSameObject(): void
    {
        $storage = new SpyStorage(PlainFormat::class);
        $entry = new TestEntry(LogLevel::INFO, 'x');
        $storage->write($entry);

        self::assertSame([$entry], $storage->written);
    }

    // ---- failures are swallowed -----------------------------------------

    public static function failures(): array
    {
        return [
            'Exception'      => [new \RuntimeException('disk full')],
            'Error'          => [new \Error('engine error')],
            'TypeError'      => [new \TypeError('bad type')],
        ];
    }

    #[DataProvider('failures')]
    public function testWriteNeverThrowsWhenWriteEntryFails(\Throwable $failure): void
    {
        $storage = new SpyStorage(PlainFormat::class);
        $storage->throw = $failure;

        $storage->write(new TestEntry(LogLevel::EMERGENCY));

        $this->addToAssertionCount(1); // reaching here means nothing escaped
    }

    public function testStorageKeepsWorkingAfterAFailure(): void
    {
        $storage = new SpyStorage(PlainFormat::class);
        $storage->throw = new \RuntimeException('once');
        $storage->write(new TestEntry());

        $storage->throw = null;
        $storage->write(new TestEntry());

        self::assertCount(1, $storage->written);
    }
}

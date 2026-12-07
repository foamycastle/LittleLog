<?php

namespace Foamycastle\LittleLog\Tests;

use Foamycastle\LittleLog\StreamStorage;
use Foamycastle\LittleLog\StreamStorageException;
use Foamycastle\LittleLog\Tests\Fixtures\PlainFormat;
use Foamycastle\LittleLog\Tests\Fixtures\TestEntry;
use Foamycastle\LittleLog\Tests\Fixtures\ThrowingFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

#[CoversClass(StreamStorage::class)]
#[CoversClass(StreamStorageException::class)]
final class StreamStorageTest extends TestCase
{
    // ---- construction ---------------------------------------------------

    public function testDefaultsToMemoryAndStartsEmpty(): void
    {
        $storage = new StreamStorage(PlainFormat::class);

        self::assertSame('php://memory', stream_get_meta_data($storage->getHandle())['uri']);
        self::assertSame('', (string)$storage);
        self::assertSame([], $storage->getLines());
    }

    public static function allowedOutputs(): array
    {
        return [
            'memory' => [StreamStorage::STR_MEM],
            'stdout' => [StreamStorage::STR_STDOUT],
            'stderr' => [StreamStorage::STR_STDERR],
        ];
    }

    #[DataProvider('allowedOutputs')]
    public function testOpensEachAllowedOutput(string $output): void
    {
        $storage = new StreamStorage(PlainFormat::class, LogLevel::DEBUG, $output);

        self::assertIsResource($storage->getHandle());
        self::assertSame('php://' . $output, stream_get_meta_data($storage->getHandle())['uri']);
    }

    public static function disallowedOutputs(): array
    {
        return [
            'unknown'          => ['nowhere'],
            'empty'            => [''],
            'uppercase'        => ['MEMORY'],
            'temp'             => ['temp'],
            'input'            => ['input'],
            'filter to a file' => ['filter/resource=' . sys_get_temp_dir() . '/littlelog-should-not-exist.log'],
        ];
    }

    #[DataProvider('disallowedOutputs')]
    public function testRejectsAnyOtherOutput(string $output): void
    {
        try {
            new StreamStorage(PlainFormat::class, LogLevel::DEBUG, $output);
            self::fail('Expected StreamStorageException');
        } catch (StreamStorageException $e) {
            self::assertSame(0x01, $e->getCode());
        }
    }

    // ---- writing --------------------------------------------------------

    public function testEachEntryIsFormattedAndEndsWithLf(): void
    {
        $storage = new StreamStorage(PlainFormat::class);
        $storage->write(new TestEntry(LogLevel::ERROR, 'one'));
        $storage->write(new TestEntry(LogLevel::INFO, 'two'));

        self::assertSame("error one\ninfo two\n", (string)$storage);
    }

    public function testGetLinesReturnsOneItemPerEntry(): void
    {
        $storage = new StreamStorage(PlainFormat::class);
        $storage->write(new TestEntry(LogLevel::ERROR, 'one'));
        $storage->write(new TestEntry(LogLevel::INFO, "two\nlines"));

        self::assertSame(['error one', 'info two -- lines'], $storage->getLines());
    }

    public function testReadingBackDoesNotDisturbLaterWrites(): void
    {
        $storage = new StreamStorage(PlainFormat::class);
        $storage->write(new TestEntry(LogLevel::INFO, 'a'));
        (string)$storage;
        $storage->getLines();
        $storage->write(new TestEntry(LogLevel::INFO, 'b'));

        self::assertSame("info a\ninfo b\n", (string)$storage);
    }

    public function testAlwaysAppendsEvenIfTheHandleWasRewound(): void
    {
        $storage = new StreamStorage(PlainFormat::class);
        $storage->write(new TestEntry(LogLevel::INFO, 'first'));

        rewind($storage->getHandle());
        $storage->write(new TestEntry(LogLevel::INFO, 'second'));

        self::assertSame("info first\ninfo second\n", (string)$storage);
    }

    public function testRespectsMinimumLevel(): void
    {
        $storage = new StreamStorage(PlainFormat::class, LogLevel::WARNING);
        $storage->write(new TestEntry(LogLevel::ERROR, 'kept'));
        $storage->write(new TestEntry(LogLevel::WARNING, 'kept too'));
        $storage->write(new TestEntry(LogLevel::NOTICE, 'dropped'));

        self::assertSame(['error kept', 'warning kept too'], $storage->getLines());
    }

    public function testFormatterFailureIsSwallowedAndNothingIsWritten(): void
    {
        $storage = new StreamStorage(ThrowingFormat::class);
        $storage->write(new TestEntry(LogLevel::EMERGENCY, 'x'));

        self::assertSame('', (string)$storage);
    }

    public function testSeparateStoragesDoNotShareMemory(): void
    {
        $a = new StreamStorage(PlainFormat::class);
        $b = new StreamStorage(PlainFormat::class);
        $a->write(new TestEntry(LogLevel::INFO, 'only a'));

        self::assertSame('', (string)$b);
    }

    public function testDestructorClosesTheHandle(): void
    {
        $storage = new StreamStorage(PlainFormat::class);
        $handle = $storage->getHandle();

        unset($storage);

        self::assertFalse(is_resource($handle));
    }
}

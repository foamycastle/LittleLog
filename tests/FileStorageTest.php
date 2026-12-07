<?php

namespace Foamycastle\LittleLog\Tests;

use Foamycastle\LittleLog\FileStorage;
use Foamycastle\LittleLog\FileStorageException;
use Foamycastle\LittleLog\LogStorage;
use Foamycastle\LittleLog\Tests\Fixtures\PlainFormat;
use Foamycastle\LittleLog\Tests\Fixtures\TestEntry;
use Foamycastle\LittleLog\Tests\Fixtures\ThrowingFormat;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

#[CoversClass(FileStorage::class)]
#[CoversClass(FileStorageException::class)]
final class FileStorageTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'littlelog-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        gc_collect_cycles(); // make sure storages are destroyed and handles closed
        $this->removeTree($this->dir);
    }

    private function removeTree(string $path): void
    {
        if (!file_exists($path)) {
            return;
        }
        if (is_file($path)) {
            @chmod($path, 0666);
            unlink($path);
            return;
        }
        foreach (array_diff(scandir($path), ['.', '..']) as $child) {
            $this->removeTree($path . DIRECTORY_SEPARATOR . $child);
        }
        rmdir($path);
    }

    private function path(string ...$parts): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $parts);
    }

    // ---- construction ---------------------------------------------------

    public function testIsALogStorage(): void
    {
        self::assertInstanceOf(LogStorage::class, new FileStorage($this->path('app.log'), PlainFormat::class));
    }

    public function testCreatesAMissingFile(): void
    {
        $file = $this->path('app.log');

        new FileStorage($file, PlainFormat::class);

        self::assertFileExists($file);
        self::assertSame('', file_get_contents($file));
    }

    public function testCreatesMissingParentDirectories(): void
    {
        $file = $this->path('a', 'b', 'c', 'app.log');

        new FileStorage($file, PlainFormat::class);

        self::assertDirectoryExists($this->path('a', 'b', 'c'));
        self::assertFileExists($file);
    }

    public function testGetPathReturnsTheRealPath(): void
    {
        $storage = new FileStorage($this->path('x', '..', 'app.log'), PlainFormat::class);

        self::assertSame(realpath($this->path('app.log')), $storage->getPath());
    }

    public function testDoesNotTruncateAnExistingFile(): void
    {
        $file = $this->path('app.log');
        file_put_contents($file, "old 1\nold 2\n");

        $storage = new FileStorage($file, PlainFormat::class);
        $storage->write(new TestEntry(LogLevel::ERROR, 'new'));

        self::assertSame("old 1\nold 2\nerror new\n", file_get_contents($file));
    }

    public function testRejectsADirectory(): void
    {
        $this->expectException(FileStorageException::class);
        new FileStorage($this->dir, PlainFormat::class);
    }

    public function testRejectsAReadOnlyFile(): void
    {
        $file = $this->path('readonly.log');
        file_put_contents($file, '');
        chmod($file, 0444);
        clearstatcache();
        if (is_writable($file)) {
            self::markTestSkipped('Cannot make a read-only file here (running as root?)');
        }

        try {
            new FileStorage($file, PlainFormat::class);
            self::fail('Expected FileStorageException');
        } catch (FileStorageException $e) {
            self::assertSame(0x03, $e->getCode());
        }
    }

    public function testFailsWhenTheDirectoryCannotBeCreated(): void
    {
        // A regular file sits where a directory would have to be created.
        file_put_contents($this->path('blocker'), '');

        try {
            new FileStorage($this->path('blocker', 'sub', 'app.log'), PlainFormat::class);
            self::fail('Expected FileStorageException');
        } catch (FileStorageException $e) {
            self::assertSame(0x01, $e->getCode());
        }
    }

    public function testBadFormatterIsRejectedBeforeTouchingTheDisk(): void
    {
        $file = $this->path('never', 'app.log');

        try {
            new FileStorage($file, \stdClass::class);
            self::fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException) {
        }

        self::assertDirectoryDoesNotExist($this->path('never'));
    }

    public function testBadMinimumLevelIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FileStorage($this->path('app.log'), PlainFormat::class, 'verbose');
    }

    // ---- writing --------------------------------------------------------

    public function testEachEntryEndsWithLf(): void
    {
        $file = $this->path('app.log');
        $storage = new FileStorage($file, PlainFormat::class);
        $storage->write(new TestEntry(LogLevel::ERROR, 'one'));
        $storage->write(new TestEntry(LogLevel::INFO, "two\nlines"));

        self::assertSame("error one\ninfo two -- lines\n", file_get_contents($file));
    }

    public function testRespectsMinimumLevel(): void
    {
        $file = $this->path('app.log');
        $storage = new FileStorage($file, PlainFormat::class, LogLevel::ERROR);
        $storage->write(new TestEntry(LogLevel::CRITICAL, 'kept'));
        $storage->write(new TestEntry(LogLevel::ERROR, 'kept too'));
        $storage->write(new TestEntry(LogLevel::WARNING, 'dropped'));

        self::assertSame("critical kept\nerror kept too\n", file_get_contents($file));
    }

    public function testTwoStoragesOnOneFileInterleaveInOrder(): void
    {
        $file = $this->path('app.log');
        $a = new FileStorage($file, PlainFormat::class);
        $b = new FileStorage($file, PlainFormat::class);

        $a->write(new TestEntry(LogLevel::INFO, 'A1'));
        $b->write(new TestEntry(LogLevel::INFO, 'B1'));
        $a->write(new TestEntry(LogLevel::INFO, 'A2'));

        self::assertSame("info A1\ninfo B1\ninfo A2\n", file_get_contents($file));
    }

    public function testFormatterFailureIsSwallowedAndNothingIsWritten(): void
    {
        $file = $this->path('app.log');
        $storage = new FileStorage($file, ThrowingFormat::class);
        $storage->write(new TestEntry(LogLevel::EMERGENCY, 'x'));

        self::assertSame('', file_get_contents($file));
    }

    public function testLockIsReleasedAfterAWrite(): void
    {
        $file = $this->path('app.log');
        $storage = new FileStorage($file, PlainFormat::class);
        $storage->write(new TestEntry(LogLevel::INFO, 'x'));

        $other = fopen($file, 'a');
        $gotLock = flock($other, LOCK_EX | LOCK_NB);
        flock($other, LOCK_UN);
        fclose($other);

        self::assertTrue($gotLock, 'storage still holds the lock after write()');
    }

    public function testDestructorClosesTheHandle(): void
    {
        $storage = new FileStorage($this->path('app.log'), PlainFormat::class);
        $handle = $storage->getHandle();

        unset($storage);

        self::assertFalse(is_resource($handle));
    }

    // ---- concurrency ----------------------------------------------------

    #[Group('slow')]
    public function testWriteWaitsForAnotherProcessesLockInsteadOfDroppingTheEntry(): void
    {
        $file = $this->path('app.log');
        $storage = new FileStorage($file, PlainFormat::class);

        $holdMicros = 1_000_000;
        $child = proc_open(
            [PHP_BINARY, '-r', sprintf(
                '$h = fopen(%s, "a"); flock($h, LOCK_EX); echo "locked\n"; fflush(STDOUT); usleep(%d); flock($h, LOCK_UN);',
                var_export($file, true),
                $holdMicros
            )],
            [1 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($child);

        self::assertSame("locked\n", fgets($pipes[1]), 'child process failed to take the lock');

        $start = hrtime(true);
        $storage->write(new TestEntry(LogLevel::ERROR, 'waited'));
        $waitedMicros = (hrtime(true) - $start) / 1000;

        fclose($pipes[1]);
        proc_close($child);

        self::assertGreaterThan($holdMicros * 0.5, $waitedMicros, 'write() did not wait for the lock');
        self::assertSame("error waited\n", file_get_contents($file));
    }
}

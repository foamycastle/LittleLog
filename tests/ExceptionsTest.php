<?php

namespace Foamycastle\LittleLog\Tests;

use Foamycastle\LittleLog\FileStorageException;
use Foamycastle\LittleLog\LogWriteException;
use Foamycastle\LittleLog\StreamStorageException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FileStorageException::class)]
#[CoversClass(LogWriteException::class)]
#[CoversClass(StreamStorageException::class)]
final class ExceptionsTest extends TestCase
{
    public static function exceptionClasses(): array
    {
        return [
            'FileStorageException'   => [FileStorageException::class],
            'LogWriteException'      => [LogWriteException::class],
            'StreamStorageException' => [StreamStorageException::class],
        ];
    }

    /** @param class-string<\Exception> $class */
    #[DataProvider('exceptionClasses')]
    public function testCarriesMessageCodeAndPrevious(string $class): void
    {
        $previous = new \RuntimeException('root cause');
        $e = new $class('msg', 7, $previous);

        self::assertInstanceOf(\Exception::class, $e);
        self::assertSame('msg', $e->getMessage());
        self::assertSame(7, $e->getCode());
        self::assertSame($previous, $e->getPrevious());
    }

    /** @param class-string<\Exception> $class */
    #[DataProvider('exceptionClasses')]
    public function testWorksWithNoArguments(string $class): void
    {
        $e = new $class();

        self::assertSame('', $e->getMessage());
        self::assertSame(0, $e->getCode());
        self::assertNull($e->getPrevious());
    }
}

<?php

namespace Foamycastle\LittleLog\Tests;

use Foamycastle\LittleLog\GenericLogEntry;
use Foamycastle\LittleLog\LittleLog;
use Foamycastle\LittleLog\LogEntry;
use Foamycastle\LittleLog\LogEntryInterface;
use Foamycastle\LittleLog\LogStorageInterface;
use Foamycastle\LittleLog\StreamStorage;
use Foamycastle\LittleLog\Tests\Fixtures\PlainFormat;
use Foamycastle\LittleLog\Tests\Fixtures\SpyStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

#[CoversClass(LittleLog::class)]
final class LittleLogTest extends TestCase
{
    private SpyStorage $spy;
    private LittleLog $log;

    protected function setUp(): void
    {
        $this->spy = new SpyStorage(PlainFormat::class);
        $this->log = new LittleLog($this->spy);
    }

    private function onlyEntry(): LogEntryInterface
    {
        self::assertCount(1, $this->spy->written);
        return $this->spy->written[0];
    }

    // ---- PSR-3 surface --------------------------------------------------

    public function testIsAPsr3Logger(): void
    {
        self::assertInstanceOf(LoggerInterface::class, $this->log);
    }

    public static function levelMethods(): array
    {
        return array_combine(LogEntry::SEVERITY_RANK, array_map(fn($l) => [$l], LogEntry::SEVERITY_RANK));
    }

    #[DataProvider('levelMethods')]
    public function testEachLevelMethodLogsAtThatLevel(string $level): void
    {
        $this->log->$level('msg');

        self::assertSame($level, $this->onlyEntry()->getLevel());
        self::assertSame('msg', $this->onlyEntry()->getMessage());
    }

    #[DataProvider('levelMethods')]
    public function testLogAcceptsEveryLevel(string $level): void
    {
        $this->log->log($level, 'msg');

        self::assertSame($level, $this->onlyEntry()->getLevel());
    }

    public function testLogAcceptsLevelInAnyCase(): void
    {
        $this->log->log('ERROR', 'msg');

        self::assertSame(LogLevel::ERROR, $this->onlyEntry()->getLevel());
    }

    public static function invalidLevels(): array
    {
        return [
            'unknown string' => ['verbose'],
            'empty string'   => [''],
            'null'           => [null],
            'int'            => [3],
            'float'          => [1.5],
            'bool'           => [true],
            'array'          => [[LogLevel::ERROR]],
            'object'         => [new \stdClass()],
            'Stringable'     => [new class { public function __toString(): string { return 'error'; } }],
        ];
    }

    #[DataProvider('invalidLevels')]
    public function testInvalidLevelThrowsPsrExceptionAndWritesNothing(mixed $level): void
    {
        try {
            $this->log->log($level, 'msg');
            self::fail('Expected Psr\Log\InvalidArgumentException');
        } catch (InvalidArgumentException) {
        }

        self::assertSame([], $this->spy->written);
    }

    public function testInvalidLevelDoesNotTriggerPhpWarnings(): void
    {
        // failOnWarning in phpunit.xml.dist turns any warning into a failure
        $this->expectException(InvalidArgumentException::class);
        $this->log->log(['x'], 'msg');
    }

    public function testStringableMessage(): void
    {
        $this->log->info(new class { public function __toString(): string { return 'from object'; } });

        self::assertSame('from object', $this->onlyEntry()->getMessage());
    }

    // ---- the entry ------------------------------------------------------

    public function testCreatesAGenericEntryStampedNow(): void
    {
        $before = time();
        $this->log->info('x');

        self::assertInstanceOf(GenericLogEntry::class, $this->onlyEntry());
        self::assertGreaterThanOrEqual($before, $this->onlyEntry()->getTimestamp()->getTimestamp());
    }

    public function testContextIsStoredOnTheEntryUnchanged(): void
    {
        $context = ['user' => 42, 'list' => [1, 2], 'exception' => new \RuntimeException('e')];
        $this->log->info('x', $context);

        self::assertSame($context, $this->onlyEntry()->getContext());
    }

    public function testEachCallCreatesANewEntry(): void
    {
        $this->log->info('a');
        $this->log->info('b');

        self::assertNotSame($this->spy->written[0], $this->spy->written[1]);
    }

    // ---- interpolation --------------------------------------------------

    public static function interpolations(): array
    {
        $stringable = new class { public function __toString(): string { return 'S'; } };

        return [
            'string'                     => ['hi {name}', ['name' => 'bob'], 'hi bob'],
            'int'                        => ['id {id}', ['id' => 7], 'id 7'],
            'float'                      => ['v {v}', ['v' => 1.5], 'v 1.5'],
            'true'                       => ['b {b}', ['b' => true], 'b 1'],
            'null'                       => ['n {n}', ['n' => null], 'n null'],
            'Stringable'                 => ['s {s}', ['s' => $stringable], 's S'],
            'underscore in key'          => ['{user_id}', ['user_id' => 9], '9'],
            'dot in key'                 => ['{a.b}', ['a.b' => 'x'], 'x'],
            'int key'                    => ['{0}', [0 => 'zero'], 'zero'],
            'repeated placeholder'       => ['{a}{a}', ['a' => 'x'], 'xx'],
            'several keys'               => ['{a}-{b}', ['a' => 1, 'b' => 2], '1-2'],
            'missing key stays'          => ['x {nope}', [], 'x {nope}'],
            'unused context ignored'     => ['plain', ['a' => 1], 'plain'],
            'array value stays'          => ['x {arr}', ['arr' => [1]], 'x {arr}'],
            'plain object stays'         => ['x {o}', ['o' => new \stdClass()], 'x {o}'],
            'resource stays'             => ['x {r}', ['r' => STDIN], 'x {r}'],
            'double braces not PSR-3'    => ['x {{a}}', ['a' => 1], 'x {1}'],
            'spaces in braces stay'      => ['x { a }', ['a' => 1], 'x { a }'],
            'invalid key chars ignored'  => ['x {a(}', ['a(' => 'v'], 'x {a(}'],
            'key with space ignored'     => ['x {a b}', ['a b' => 'v'], 'x {a b}'],
            'value used literally'       => ['p {p}', ['p' => 'costs $0 \\1'], 'p costs $0 \\1'],
            'no recursive substitution'  => ['{a} {b}', ['a' => '{b}', 'b' => 'B'], '{b} B'],
            'case-sensitive keys'        => ['{Name}', ['name' => 'bob'], '{Name}'],
            'exception not interpolated' => ['x {exception}', ['exception' => new \RuntimeException('e')], 'x {exception}'],
        ];
    }

    #[DataProvider('interpolations')]
    public function testInterpolatesPlaceholders(string $message, array $context, string $expected): void
    {
        $this->log->info($message, $context);

        self::assertSame($expected, $this->onlyEntry()->getMessage());
    }

    public function testInterpolatedValuesAreCleansedOfLineBreaks(): void
    {
        $this->log->info('user {name}', ['name' => "x\n2026-01-01T00:00:00+00:00 emergency forged"]);

        self::assertStringNotContainsString("\n", $this->onlyEntry()->getMessage());
        self::assertSame('user x -- 2026-01-01T00:00:00+00:00 emergency forged', $this->onlyEntry()->getMessage());
    }

    public function testStringableMessageIsInterpolated(): void
    {
        $this->log->info(new class { public function __toString(): string { return 'hi {n}'; } }, ['n' => 'bob']);

        self::assertSame('hi bob', $this->onlyEntry()->getMessage());
    }

    // ---- the exception key ----------------------------------------------

    public static function exceptionValues(): array
    {
        return [
            'Exception' => [new \RuntimeException('e')],
            'Error'     => [new \Error('e')],
            'string'    => ['not an exception'],
            'array'     => [['class' => \RuntimeException::class]],
            'null'      => [null],
        ];
    }

    #[DataProvider('exceptionValues')]
    public function testAnyExceptionValueIsAcceptedWithoutThrowing(mixed $value): void
    {
        $this->log->error('boom', ['exception' => $value]);

        self::assertSame('boom', $this->onlyEntry()->getMessage());
        self::assertSame($value, $this->onlyEntry()->getContext()['exception']);
    }

    // ---- storage --------------------------------------------------------

    public function testStorageFiltersByItsOwnMinimumLevel(): void
    {
        $storage = new StreamStorage(PlainFormat::class, LogLevel::WARNING);
        $log = new LittleLog($storage);

        $log->error('kept');
        $log->warning('kept too');
        $log->notice('dropped');

        self::assertSame(['error kept', 'warning kept too'], $storage->getLines());
    }

    public function testAThrowingStorageNeverBreaksTheCaller(): void
    {
        $log = new LittleLog(new class implements LogStorageInterface {
            public function write(LogEntryInterface $entry): void
            {
                throw new \RuntimeException('storage exploded');
            }
        });

        $log->emergency('still fine');

        $this->addToAssertionCount(1);
    }

    public function testEndToEndWithInterpolation(): void
    {
        $storage = new StreamStorage(PlainFormat::class);
        (new LittleLog($storage))->info('User {id} signed in', ['id' => 42]);

        self::assertSame("info User 42 signed in\n", (string)$storage);
    }
}

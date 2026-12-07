<?php

namespace Foamycastle\LittleLog\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Foamycastle\LittleLog\LogEntry;
use Foamycastle\LittleLog\Tests\Fixtures\TestEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;

#[CoversClass(LogEntry::class)]
final class LogEntryTest extends TestCase
{
    // ---- defaults -------------------------------------------------------

    public function testDefaultsToDebugWithEmptyMessageAndContext(): void
    {
        $entry = new TestEntry();

        self::assertSame(LogLevel::DEBUG, $entry->getLevel());
        self::assertSame('', $entry->getMessage());
        self::assertSame([], $entry->getContext());
    }

    // ---- level ----------------------------------------------------------

    public static function allLevels(): array
    {
        return array_combine(LogEntry::SEVERITY_RANK, array_map(fn($l) => [$l], LogEntry::SEVERITY_RANK));
    }

    #[DataProvider('allLevels')]
    public function testAcceptsEveryPsr3Level(string $level): void
    {
        $entry = new TestEntry();
        $entry->setLevel($level);

        self::assertSame($level, $entry->getLevel());
    }

    public function testLevelIsCaseInsensitiveAndStoredLowercase(): void
    {
        $entry = new TestEntry();
        $entry->setLevel('WaRnInG');

        self::assertSame(LogLevel::WARNING, $entry->getLevel());
    }

    public static function invalidLevels(): array
    {
        return [
            'unknown word' => ['verbose'],
            'empty'        => [''],
            'padded'       => [' error '],
            'numeric'      => ['3'],
        ];
    }

    #[DataProvider('invalidLevels')]
    public function testRejectsInvalidLevelWithPsrException(string $level): void
    {
        $entry = new TestEntry();

        $this->expectException(InvalidArgumentException::class);
        $entry->setLevel($level);
    }

    public function testInvalidLevelLeavesPreviousLevelUnchanged(): void
    {
        $entry = new TestEntry(LogLevel::ERROR);

        try {
            $entry->setLevel('nope');
        } catch (InvalidArgumentException) {
        }

        self::assertSame(LogLevel::ERROR, $entry->getLevel());
    }

    // ---- severity -------------------------------------------------------

    public static function severities(): array
    {
        return [
            [LogLevel::EMERGENCY, 0],
            [LogLevel::ALERT, 1],
            [LogLevel::CRITICAL, 2],
            [LogLevel::ERROR, 3],
            [LogLevel::WARNING, 4],
            [LogLevel::NOTICE, 5],
            [LogLevel::INFO, 6],
            [LogLevel::DEBUG, 7],
            ['EMERGENCY', 0],
            ['Debug', 7],
        ];
    }

    #[DataProvider('severities')]
    public function testSeverityFollowsSyslogOrder(string $level, int $expected): void
    {
        self::assertSame($expected, LogEntry::getSeverity($level));
    }

    #[DataProvider('invalidLevels')]
    public function testUnknownLevelHasInvalidSeverity(string $level): void
    {
        self::assertSame(LogEntry::INVALID_SEVERITY, LogEntry::getSeverity($level));
    }

    public function testInvalidSeverityRanksBelowDebug(): void
    {
        self::assertGreaterThan(LogEntry::getSeverity(LogLevel::DEBUG), LogEntry::INVALID_SEVERITY);
    }

    #[DataProvider('allLevels')]
    public function testValidateLevelAcceptsEveryLevelInAnyCase(string $level): void
    {
        self::assertTrue(LogEntry::validateLevel($level));
        self::assertTrue(LogEntry::validateLevel(strtoupper($level)));
    }

    #[DataProvider('invalidLevels')]
    public function testValidateLevelRejectsUnknownLevels(string $level): void
    {
        self::assertFalse(LogEntry::validateLevel($level));
    }

    // ---- message cleansing ----------------------------------------------

    public static function messages(): array
    {
        return [
            'plain'             => ['hello', 'hello'],
            'trims outer space' => ["  hello \t", 'hello'],
            'LF'                => ["a\nb", 'a -- b'],
            'CRLF'              => ["a\r\nb", 'a -- b'],
            'CR'                => ["a\rb", 'a -- b'],
            'mixed breaks'      => ["a\nb\r\nc\rd", 'a -- b -- c -- d'],
            'outer breaks'      => ["\n\nhello\r\n", 'hello'],
            'empty'             => ['', ''],
            'only whitespace'   => [" \n\t ", ''],
        ];
    }

    #[DataProvider('messages')]
    public function testMessageIsCleansedToASingleLine(string $input, string $expected): void
    {
        $entry = new TestEntry();
        $entry->setMessage($input);

        self::assertSame($expected, $entry->getMessage());
    }

    public function testForgedLogLineCannotStartANewLine(): void
    {
        $entry = new TestEntry();
        $entry->setMessage("login failed\n2026-01-01T00:00:00+00:00 emergency forged");

        self::assertStringNotContainsString("\n", $entry->getMessage());
        self::assertStringNotContainsString("\r", $entry->getMessage());
    }

    // ---- context --------------------------------------------------------

    public function testContextIsStoredAsGiven(): void
    {
        $context = ['user' => 42, 'nested' => ['a' => 1], 'obj' => new \stdClass()];
        $entry = new TestEntry();
        $entry->setContext($context);

        self::assertSame($context, $entry->getContext());
    }

    // ---- timestamp & timezone -------------------------------------------

    public function testTimestampIsNowAtConstruction(): void
    {
        $before = new DateTimeImmutable();
        $entry = new TestEntry();
        $after = new DateTimeImmutable();

        self::assertGreaterThanOrEqual($before->getTimestamp(), $entry->getTimestamp()->getTimestamp());
        self::assertLessThanOrEqual($after->getTimestamp(), $entry->getTimestamp()->getTimestamp());
    }

    public function testTimezoneComesFromIniWhenSet(): void
    {
        $saved = ini_get('date.timezone');
        try {
            ini_set('date.timezone', 'Asia/Tokyo');
            $entry = new TestEntry();
        } finally {
            ini_set('date.timezone', $saved);
        }

        self::assertSame('Asia/Tokyo', $entry->getTimezone()->getName());
        self::assertSame('Asia/Tokyo', $entry->getTimestamp()->getTimezone()->getName());
    }

    /**
     * "Not configured" can't be simulated in-process (PHP refuses
     * ini_set('date.timezone', '')), so run a child with no php.ini (-n),
     * i.e. PHP's built-in default, and check entries come out in UTC.
     */
    public function testTimezoneIsUtcWhenPhpIniDoesNotConfigureOne(): void
    {
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        $code = sprintf(
            'require %s; echo (new %s())->getTimezone()->getName();',
            var_export($autoload, true),
            '\\' . TestEntry::class
        );

        $process = proc_open(
            [PHP_BINARY, '-n', '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);

        self::assertSame(0, $status, "child process failed: $err");
        self::assertSame('UTC', $out);
    }

    public function testSetTimestampReplacesTimestampAndTimezone(): void
    {
        $stamp = new DateTimeImmutable('2026-01-01T12:00:00', new DateTimeZone('Europe/Paris'));
        $entry = new TestEntry();
        $entry->setTimestamp($stamp);

        self::assertEquals($stamp, $entry->getTimestamp());
        self::assertSame('Europe/Paris', $entry->getTimezone()->getName());
    }

    public function testSetTimezoneConvertsWithoutChangingTheInstant(): void
    {
        $entry = new TestEntry();
        $entry->setTimestamp(new DateTimeImmutable('2026-01-01T12:00:00', new DateTimeZone('UTC')));

        $entry->setTimezone(new DateTimeZone('Asia/Tokyo'));

        self::assertSame('Asia/Tokyo', $entry->getTimezone()->getName());
        self::assertSame('2026-01-01T21:00:00+09:00', $entry->getTimestamp()->format(DATE_ATOM));
        self::assertSame(1767268800, $entry->getTimestamp()->getTimestamp());
    }

    public function testLastCallWinsBetweenSetTimezoneAndSetTimestamp(): void
    {
        $entry = new TestEntry();
        $entry->setTimezone(new DateTimeZone('Asia/Tokyo'));
        $entry->setTimestamp(new DateTimeImmutable('2026-01-01T12:00:00', new DateTimeZone('UTC')));

        self::assertSame('UTC', $entry->getTimezone()->getName());
    }
}

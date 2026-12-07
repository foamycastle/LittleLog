# LittleLog

A small, [PSR-3](https://www.php-fig.org/psr/psr-3/)-oriented logging library for PHP 8.4.

LittleLog keeps three jobs separate:

```
LogEntry   →   LogFormat   →   LogStorage
(the record)   (entry → text)   (where it goes)
```

- An **entry** holds a level, message, context and timestamp.
- A **format** turns one entry into one line of text.
- A **storage** decides whether to keep an entry, formats it, and writes it out.

> **Status:** early development, but every layer works and is tested.

## Requirements

- PHP **8.4** or newer
- [`psr/log`](https://github.com/php-fig/log) ^3.0

## Installation

```bash
composer require foamycastle/littlelog
```

LittleLog declares `psr/log-implementation`, so it satisfies packages that require a PSR-3 logger.

## Quick start

```php
use Foamycastle\LittleLog\FileStorage;
use Foamycastle\LittleLog\LineFormat;
use Foamycastle\LittleLog\LittleLog;
use Psr\Log\LogLevel;

$logger = new LittleLog(
    new FileStorage('/var/log/myapp/app.log', LineFormat::class, LogLevel::WARNING)
);

$logger->error('Payment {id} failed for {user}', ['id' => 1042, 'user' => 'alice']);
$logger->info('Page viewed');                                      // below WARNING: skipped
$logger->warning("Disk almost full\nfree: {free}%", ['free' => 2]);
```

`app.log` now contains:

```
2026-12-07T13:13:36-06:00 error Payment 1042 failed for alice
2026-12-07T13:13:36-06:00 warning Disk almost full -- free: 2%
```

`LittleLog` implements `Psr\Log\LoggerInterface`, so you can pass it to anything that accepts a PSR-3 logger.

## The logger

`LittleLog` takes one storage, `new LittleLog(LogStorageInterface $storage)`, and provides the standard PSR-3 methods: `emergency()`, `alert()`, `critical()`, `error()`, `warning()`, `notice()`, `info()`, `debug()` and `log($level, ...)`.

- **Levels:** any PSR-3 level, in any case. Anything else, including values that aren't strings, throws `Psr\Log\InvalidArgumentException`. That's the only exception the logger throws.
- **Messages:** strings or `Stringable` objects.
- **Context:** stored on the entry unchanged, and used for placeholders.
- **Failures:** if the storage fails, the error is swallowed. Logging never breaks your application.

### Placeholders

`{key}` in the message is replaced with `$context['key']`, following PSR-3:

| Context value                 | Becomes |
|-------------------------------|---------|
| string, int, float            | its value |
| `true` / `false`              | `1` / an empty string |
| `null`                        | `null` |
| `Stringable`                  | `(string)$value` |
| array, other object, resource | left as `{key}` |

- Keys may contain `A–Z a–z 0–9 _ .` and are case-sensitive. Other keys are ignored.
- Values are inserted literally. A value that contains `{other}` isn't replaced again.
- Placeholders are replaced *before* the message is cleansed, so line breaks inside context values can't forge log lines.
- The `exception` key is never used as a placeholder. Put your `Throwable` there, as PSR-3 recommends. It stays in the context.

## Log entries

The logger creates entries for you, as `GenericLogEntry` objects. You only deal with entries directly when you write to a storage yourself, or define your own entry type. `LogEntry` is abstract: extend it, and call `parent::__construct()`, which sets the timestamp.

```php
use Foamycastle\LittleLog\GenericLogEntry;

$entry = new GenericLogEntry();
$entry->setLevel(LogLevel::NOTICE);
$entry->setMessage('written without a logger');
$storage->write($entry);
```

`LogEntry` implements `LogEntryInterface`, which has getters and setters for:

| Property  | Notes |
|-----------|-------|
| level     | One of the eight PSR-3 levels. Accepted in any case and stored in lowercase. Defaults to `debug`. An unknown level throws `Psr\Log\InvalidArgumentException`. |
| message   | Trimmed. Multi-line messages are joined into a single line with ` -- `, so a message can't forge extra log lines. |
| context   | An array, stored as given. |
| timestamp | A `DateTimeImmutable` set to "now" when the entry is created, in the `date.timezone` from `php.ini` (UTC if none is set). `setTimestamp()` replaces it. |
| timezone  | Read from the timestamp. `setTimezone()` converts the timestamp to another zone without changing the moment it records. |

```php
$entry = new GenericLogEntry();
$entry->setLevel('WARNING');
$entry->setMessage("disk almost full\nfree: 2%");

$entry->getLevel();    // "warning"
$entry->getMessage();  // "disk almost full -- free: 2%"

$entry->setTimezone(new DateTimeZone('UTC'));
```

### Severity helpers

Levels are ranked in syslog order, from `emergency` (0) to `debug` (7). **A lower number means more severe.**

```php
LogEntry::getSeverity('error');      // 3
LogEntry::getSeverity('nonsense');   // LogEntry::INVALID_SEVERITY (8)
LogEntry::validateLevel('Critical'); // true
LogEntry::SEVERITY_RANK;             // the eight levels, most severe first
```

## Formats

A format is a subclass of `LogFormat`. Storage creates a fresh formatter for every entry it writes.

### `LineFormat`

The built-in format: an ISO 8601 (`DATE_ATOM`) timestamp, the level, and the message.

```
2026-12-06T10:38:36-06:00 error Payment failed
```

Formats don't add a line ending. Storage does that.

### Writing your own format

Extend `LogFormat` and implement `formatMessage()`. The entry is available from `$this->getLogEntry()`.

```php
use Foamycastle\LittleLog\LogFormat;

final class JsonFormat extends LogFormat
{
    protected function formatMessage(): string
    {
        $entry = $this->getLogEntry();

        return json_encode([
            'time'    => $entry->getTimestamp()->format(DATE_ATOM),
            'level'   => $entry->getLevel(),
            'message' => $entry->getMessage(),
            'context' => $entry->getContext(),
        ], JSON_UNESCAPED_SLASHES);
    }
}
```

```
{"time":"2026-12-06T10:38:36-06:00","level":"info","message":"User signed in","context":{"user_id":42}}
```

## Storages

Every storage takes a **format class name** and an optional **minimum level**:

```php
new SomeStorage(..., string $formatter, string $minimumLevel = LogLevel::DEBUG);
```

Behavior shared by every storage:

- **Construction is checked.** The format must be a concrete `LogFormat` subclass, and the minimum level must be a valid PSR-3 level. Otherwise the constructor throws `InvalidArgumentException`.
- **Filtering includes the minimum level.** With a minimum of `warning`, the storage writes `warning`, `error`, `critical`, `alert` and `emergency`.
- **Entries with an invalid level are dropped silently.**
- **Logging never breaks your application.** Any failure while writing an entry is swallowed, including exceptions, errors and failing formatters. Setup problems in the constructor are still thrown.
- **Every entry ends with `"\n"`** on every platform.

### `FileStorage`

Appends to a file.

```php
$log = new FileStorage('/var/log/myapp/app.log', LineFormat::class, LogLevel::INFO);
$log->getPath();  // the resolved real path
```

- Creates missing directories (mode `0775`) and the file.
- Opens the file in **append mode**, so existing logs are never truncated.
- Takes an **exclusive `flock`** for each write. Several processes can share one log file: a writer waits for the lock instead of dropping its entry.
- Throws `FileStorageException` when the path is a directory, the directory can't be created, or the file can't be opened for writing.
- Closes the file when the storage is destroyed.

### `StreamStorage`

Writes to a PHP stream: memory (the default), stdout or stderr.

```php
use Foamycastle\LittleLog\StreamStorage;

$memory = new StreamStorage(LineFormat::class);
$stderr = new StreamStorage(LineFormat::class, LogLevel::ERROR, StreamStorage::STR_STDERR);
```

| Constant      | Stream         |
|---------------|----------------|
| `STR_MEM`     | `php://memory` |
| `STR_STDOUT`  | `php://stdout` |
| `STR_STDERR`  | `php://stderr` |

Any other value throws `StreamStorageException`.

A memory storage can be read back, which is handy in tests:

```php
(new LittleLog($memory))->notice("first line\nsecond line");

(string)$memory;     // all output, as one string
$memory->getLines(); // ["2026-12-06T10:38:36-06:00 notice first line -- second line"]
```

### Writing your own storage

Extend `LogStorage` and implement `writeEntry()`. The base class has already applied filtering by the time it's called, and catches any failure. Call `createFormatter()` to get the text:

```php
use Foamycastle\LittleLog\LogEntryInterface;
use Foamycastle\LittleLog\LogStorage;

final class ArrayStorage extends LogStorage
{
    public array $lines = [];

    protected function writeEntry(LogEntryInterface $entry): void
    {
        $this->lines[] = (string)$this->createFormatter($entry);
    }
}
```

`write()` is `final`, so the shared rules always apply.

## Exceptions

| Exception                 | Thrown when |
|---------------------------|-------------|
| `InvalidArgumentException` | A storage is constructed with an unusable format class or an invalid minimum level |
| `Psr\Log\InvalidArgumentException` | The logger or `setLevel()` receives an invalid level |
| `FileStorageException`    | `FileStorage` can't use the given path |
| `StreamStorageException`  | `StreamStorage` receives an unsupported output, or the stream can't be opened |
| `LogWriteException`       | A storage fails to write. `write()` catches it, so it never reaches your code |

## Roadmap

- Several storages per logger
- Formatting the `exception` context key
- Context serialization helpers for formats
- A way to find out that a write failed
- More storages (rotating file, syslog, null)

## Development

```bash
composer install
composer test                               # or: vendor/bin/phpunit
vendor/bin/phpunit --exclude-group slow     # skip the multi-process file-lock test
```

The tests use PHPUnit 13. Any PHP warning, notice or deprecation fails the run.

## License

MIT

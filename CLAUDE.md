# LittleLog

A small PSR-3-compliant PHP library for writing log files.

- Package: `foamycastle/littlelog`, namespace `Foamycastle\LittleLog\` → `src/` (PSR-4)
- Requires PHP ^8.4 and `psr/log` ^3.0.2
- IDE: PhpStorm (docblocks must satisfy its inspections)

## Working agreement
Claude advises on design, the user writes the code, and Claude examines what was written (reading it, running `php -l`, and running test scripts in a scratch folder). Claude doesn't write code in `src/`.

## Architecture

```
Logger  →  LogEntry  →  LogFormat  →  Storage
(PSR-3 API)  (record)    (entry → string)  (writes output)
```

Status: every layer exists and is tested: `LogEntry`, `LogFormat`/`LineFormat`, `LogStorage` with `StreamStorage` and `FileStorage`, and the PSR-3 logger `LittleLog`. MIT licensed.

## Decisions

### LogEntry (`src/LogEntry.php`, `src/LogEntryInterface.php`)
- `LogEntry` is an **abstract base class**. Concrete kinds of entries are subclasses.
- The properties (`$level`, `$message`, `$context`, `$timestamp`) are `private`. Entries can be changed through public setters.
- **Message cleansing:** `setMessage()` trims the message and joins multiple lines with ` -- `, so a message can't forge extra log lines. This is done in the entry, not the formatter.
- **Level:** defaults to `LogLevel::DEBUG`. `setLevel()` doesn't care about case and stores the level in lowercase. Unknown levels throw `Psr\Log\InvalidArgumentException`.
- **`getLevel()` is `final`.** Entry subclasses can't compute their level. They call `setLevel()`, typically in their constructor.
- **Severity ranking** (static, shared by storage):
  - `LogEntry::SEVERITY_RANK` is a public constant listing levels in syslog order. A level's position is its rank: emergency = 0 … debug = 7. **A lower number means more severe.**
  - `LogEntry::getSeverity(string $level): int` is static and ignores case. An unknown level returns `LogEntry::INVALID_SEVERITY` (`8`), which ranks below `debug`, so a normal filter drops it even without an explicit check.
  - `LogEntry::validateLevel(string $level): bool` is static and ignores case.
- **Timestamp:** a `DateTimeImmutable` that the constructor sets to "now". It uses the **`php.ini` `date.timezone`** if one is set, and **UTC** otherwise. (This deliberately replaced an earlier always-UTC rule.)
- **Timezone:** there's no separate property. The timezone always comes from the timestamp. `setTimezone()` converts the timestamp. `setTimestamp()` replaces it, along with its timezone, so the most recent call wins.
- **Subclass constructors must call `parent::__construct()`.** That's the subclass author's responsibility, so reviews don't flag what happens when one doesn't.

### Docblocks
- Use plain types PhpStorm understands. Put more precise types in `@phpstan-*` tags when needed, for example `@phpstan-return LogLevel::*`.
- The current `getLevel()` and `setLevel()` docblocks are accepted as written.

### Formatting (`src/LogFormat.php`)
- `LogFormat` is an **abstract base class** that implements `Stringable`. There is **one subclass per output format** (for example, a line format or JSON).
- There is **one formatter instance per entry**. The base constructor takes the entry, so storage can create any formatter the same way with `new $formatClass($entry)`.
- Subclasses implement `protected function formatMessage(): string`.
- `__toString()` formats again on every call, with no caching, so the output always reflects the current entry.
- Planned shared helpers for the base class: timestamp formatting and context serialization. (Newline escaping for the message is handled in `LogEntry::setMessage()` instead.)
- `LineFormat` (`src/LineFormat.php`) outputs `<DATE_ATOM timestamp> <level> <message>`, without a line ending.

### Storage (`src/LogStorage.php`, `src/LogStorageInterface.php`)
- `LogStorageInterface::write(LogEntryInterface $entry): void`. Storage receives entries, not formatted strings.
- `LogStorage` is an **abstract base class**. Its constructor is `__construct(string $formatter, string $minimumLevel = LogLevel::DEBUG)`. Both arguments are checked at construction and rejected with `InvalidArgumentException`:
  - **The formatter class** is required (`class-string<LogFormat>`). It must be a `LogFormat` subclass and instantiable, so it can't be abstract or have a private constructor.
  - **The minimum level** must be a valid PSR-3 level, in any case.
- `createFormatter($entry)` (protected) returns a **new** formatter for each entry. Storage keeps no formatter instance.
- **Template method:** `write()` is `final` and applies the shared rules, then calls `abstract protected function writeEntry(LogEntryInterface $entry): void`. Concrete storages implement only `writeEntry()`, receive the entry, and call `createFormatter()` themselves.
- **Shared rules in `write()`, in order:**
  1. **Invalid level:** if the entry's (or the minimum's) severity is `INVALID_SEVERITY`, the entry is dropped silently.
  2. **Level filtering happens per storage.** An entry is written when its rank is **less than or equal to** the minimum's rank, so the minimum level itself is included.
  3. **Failures:** `writeEntry()` runs inside `try`/`catch (Throwable)`. Failures are **swallowed**: a logging failure never throws into the app and never stops it. There's currently no way to find out that a write failed (see open questions).

### StreamStorage (`src/StreamStorage.php`)
- A concrete `LogStorage` built on a PHP stream: `php://memory` (default), `php://stdout` or `php://stderr`, chosen with the `STR_MEM`, `STR_STDOUT`, `STR_STDERR` constants. Any other output throws `StreamStorageException` (code `0x01`).
- **It will not handle files.** File storage will be a separate class.
- Each entry is written as the formatter's output followed by `"\n"`. The storage adds the line ending, not the formatter.
- It moves to the end of the stream before every write, so entries are always appended, even if a caller moved the position through `getHandle()`. A failed `fwrite()` throws `LogWriteException`, which `LogStorage::write()` swallows.
- Reading back: `(string)$storage` returns all the contents. `getLines()` returns one item per entry, and `[]` when the storage is empty.

### Line endings
- Every storage ends each entry with `"\n"`, not `PHP_EOL`, so output is the same on every platform.

### FileStorage (`src/FileStorage.php`)
- The constructor is `__construct(string $filePath, string $formatter, string $minimumLevel = LogLevel::DEBUG)`.
- It creates missing parent directories (`mkdir` 0775, recursive, safe if another process creates them at the same time) and the file. It opens the file in **append mode (`"a"`)**, so existing logs are never truncated.
- Setup errors throw `FileStorageException`: the path is a directory, the directory can't be created, or the file isn't writable or can't be opened.
- Each write takes a **blocking exclusive `flock`**, so concurrent writers wait instead of dropping entries. The lock is released in `finally`. Partial writes are detected and throw `LogWriteException`.
- `__destruct()` closes the handle. `getPath()` returns the `realpath`.

### Logger (`src/LittleLog.php`)
- `LittleLog extends Psr\Log\AbstractLogger`, so it implements `LoggerInterface`. The eight level methods come from `AbstractLogger`, and `LittleLog` implements `log()`.
- **One storage per logger** (v1): `__construct(LogStorageInterface $storage)`.
- **Level:** anything that isn't a string, or isn't a valid level, throws `Psr\Log\InvalidArgumentException` before an entry is created. That's the only exception `log()` throws.
- **Entry:** every call creates a new `GenericLogEntry` (a concrete `LogEntry` with no extra behavior) and sets its level, context (unchanged) and message.
- **Interpolation happens in the logger, before `setMessage()`**, so interpolated values are cleansed too.
  - PSR-3 `{key}` syntax. A key is used only if it matches `^[A-Za-z0-9_.]+$`. Keys are case-sensitive.
  - Values are replaced if they're scalars (`true` becomes `"1"`, `false` becomes `""`), `null` (becomes `"null"`) or `Stringable`. Other values leave the placeholder unchanged.
  - One `strtr()` pass: no regex, values are used literally (`$0` stays `$0`), and replaced text isn't substituted again.
  - The `exception` key is never interpolated. It stays in the context. If it holds a `Throwable`, `handleContextEx()` receives it, but that method is currently a stub. Context data never causes an exception.
- `storage->write()` is wrapped in `try`/`catch (Throwable)`, because a storage that implements `LogStorageInterface` directly doesn't swallow its own failures.
- `composer.json` declares `"provide": {"psr/log-implementation": "3.0.0"}`.

## Testing
- PHPUnit 13 (attributes, not docblock annotations). Config: `phpunit.xml.dist`. Run `composer test` or `vendor/bin/phpunit`.
- Tests live in `tests/` (namespace `Foamycastle\LittleLog\Tests\`, `autoload-dev`). Fixtures are in `tests/Fixtures/`: `TestEntry`, `RawEntry` (unvalidated level), `PlainFormat` (`<level> <message>`, no timestamp), `ThrowingFormat`, `AbstractFormat`, `PrivateCtorFormat`, and `SpyStorage` (records entries and can throw).
- Warnings, notices and deprecations fail the run.
- `#[Group("slow")]` marks the two-process `flock` test. Skip it with `--exclude-group slow`.

## Open questions (storage design, in order)

1. **v1 storage types.** In-memory exists (`StreamStorage`). Decided: **file storage is a separate class**, not part of `StreamStorage`. Decided: `StreamStorage` also covers `php://stdout` and `php://stderr`. Later: rotating file, null, syslog, database, HTTP.
2. ~~Is a formatter optional?~~ Decided: it's required (see Storage above).
3. **Contract:**
   - Single writes or batches? (Currently single writes.)
   - Is there a flush/close lifecycle?
   - ~~On failure, throw or swallow?~~ Decided: swallow (see Storage above). **Still open:** should the failure be reported somehow, for example by keeping the last `Throwable` (and dropped invalid-level entries) and offering a getter?
   - ~~Where does minimum-level filtering happen?~~ Decided: per storage.
   - ~~Can a logger write to several storages?~~ v1: one storage per logger. Several storages may come later.
   - How are concurrent writes to one file handled (append mode, `flock`)?
   - Is storage write-only for v1?
4. **Buffering versus mutable entries.** Should output be formatted as soon as an entry arrives, or should the entry be treated as finished once it's logged?
5. **Output details:**
   - Line format or JSON Lines?
   - How are context values serialized (arrays, objects, `Stringable`, resources, an `exception` key)?
   - Which timezone does the output use?
   - ~~Where does PSR-3 `{placeholder}` interpolation happen?~~ Decided: in the logger (see Logger above).
6. **Behaviors to test.** Write them as plain Given/When/Then sentences before writing code.

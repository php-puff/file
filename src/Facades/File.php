<?php

/*
 * PHP Unison Fiber Framework
 * https://github.com/php-puff/file
 * https://github.com/php-puff/file/issues
 * Copyright (c) Puff
 */

declare(strict_types=1);

use Puff\Di\Facade;

/**
 * @method static bool exists(string $path)
 * @method static bool isDirectory(string $path)
 * @method static bool isFile(string $path)
 * @method static bool isWritable(string $path)
 * @method static string dirname(string $path)
 * @method static string basename(string $path)
 * @method static string name(string $path)
 * @method static string extension(string $path)
 * @method static int|false lastModified(string $path)
 * @method static int|false size(string $path)
 * @method static string|false type(string $path)
 * @method static string|false mimeType(string $path)
 * @method static list<string> glob(string $pattern, int $flags = 0)
 * @method static string get(string $path, bool $lock = false)
 * @method static string|false sharedGet(string $path)
 * @method static int put(string $path, string $contents, bool $lock = false)
 * @method static int append(string $path, string $contents)
 * @method static int prepend(string $path, string $contents)
 * @method static bool copy(string $source, string $target)
 * @method static bool move(string $source, string $target)
 * @method static bool delete(string|list<string> $paths)
 * @method static \Puff\File\File touch(string $path, ?int $time = null, ?int $atime = null)
 * @method static bool makeDirectory(string $path, int $mode = 0755, bool $recursive = true)
 * @method static list<\SplFileInfo> files(string $directory, bool $hidden = false)
 * @method static list<\SplFileInfo> allFiles(string $directory, bool $hidden = false)
 * @method static list<string> directories(string $directory)
 * @method static bool cleanDirectory(string $directory)
 * @method static bool deleteDirectory(string $directory, bool $preserve = false)
 * @method static bool copyDirectory(string $source, string $target)
 * @method static bool moveDirectory(string $source, string $target, bool $overwrite = false)
 * @method static mixed getRequire(string $path, array<string, mixed> $data = [])
 * @method static mixed requireOnce(string $path, array<string, mixed> $data = [])
 */
final class File extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'file';
    }
}

<?php

/*
 * PHP Unison Fiber Framework
 * https://github.com/php-puff/file
 * https://github.com/php-puff/file/issues
 * Copyright (c) Puff
 */

declare(strict_types=1);

namespace Puff\File;

use FilesystemIterator;
use SplFileInfo;

final class File
{
    public function exists(string $path): bool
    {
        return \file_exists($path) || \is_link($path);
    }

    public function isDirectory(string $path): bool
    {
        return !\is_link($path) && \is_dir($path);
    }

    public function isFile(string $path): bool
    {
        return !\is_link($path) && \is_file($path);
    }

    public function isWritable(string $path): bool
    {
        return \is_writable($path);
    }

    public function dirname(string $path): string
    {
        return \dirname($path);
    }

    public function basename(string $path): string
    {
        return \basename($path);
    }

    public function name(string $path): string
    {
        return \pathinfo($path, PATHINFO_FILENAME);
    }

    public function extension(string $path): string
    {
        return \pathinfo($path, PATHINFO_EXTENSION);
    }

    public function lastModified(string $path): int|false
    {
        return @\filemtime($path);
    }

    public function size(string $path): int|false
    {
        return @\filesize($path);
    }

    public function type(string $path): string|false
    {
        return @\filetype($path);
    }

    public function mimeType(string $path): string|false
    {
        return @\mime_content_type($path);
    }

    /** @return list<string> */
    public function glob(string $pattern, int $flags = 0): array
    {
        $matches = \glob($pattern, $flags) ?: [];
        \sort($matches, SORT_STRING);

        return $matches;
    }

    public function get(string $path, bool $lock = false): string
    {
        $contents = $lock ? $this->sharedGet($path) : @\file_get_contents($path);
        if ($contents === false) {
            throw new FileException("Unable to read file [{$path}].");
        }

        return $contents;
    }

    public function sharedGet(string $path): string|false
    {
        $handle = @\fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }

        try {
            if (!\flock($handle, LOCK_SH)) {
                return false;
            }

            return \stream_get_contents($handle);
        } finally {
            \flock($handle, LOCK_UN);
            \fclose($handle);
        }
    }

    public function put(string $path, string $contents, bool $lock = false): int
    {
        $this->ensureParentDirectory($path);
        $written = @\file_put_contents($path, $contents, $lock ? LOCK_EX : 0);
        if ($written === false) {
            throw new FileException("Unable to write file [{$path}].");
        }

        return $written;
    }

    public function append(string $path, string $contents): int
    {
        $this->ensureParentDirectory($path);
        $written = @\file_put_contents($path, $contents, FILE_APPEND | LOCK_EX);
        if ($written === false) {
            throw new FileException("Unable to append file [{$path}].");
        }

        return $written;
    }

    public function prepend(string $path, string $contents): int
    {
        $this->ensureParentDirectory($path);
        $handle = @\fopen($path, 'c+b');
        if ($handle === false) {
            throw new FileException("Unable to open file [{$path}] for prepending.");
        }

        try {
            if (!\flock($handle, LOCK_EX)) {
                throw new FileException("Unable to lock file [{$path}].");
            }
            $existing = \stream_get_contents($handle);
            if ($existing === false || !\rewind($handle) || !\ftruncate($handle, 0)) {
                throw new FileException("Unable to prepare file [{$path}] for prepending.");
            }
            $data = $contents . $existing;
            $written = \fwrite($handle, $data);
            if ($written === false || $written !== \strlen($data) || !\fflush($handle)) {
                throw new FileException("Unable to prepend file [{$path}].");
            }

            return $written;
        } finally {
            \flock($handle, LOCK_UN);
            \fclose($handle);
        }
    }

    public function copy(string $source, string $target): bool
    {
        if (\is_link($source)) {
            throw new FileException("Refusing to copy symbolic link [{$source}].");
        }
        $this->ensureParentDirectory($target);
        if (!@\copy($source, $target)) {
            throw new FileException("Unable to copy [{$source}] to [{$target}].");
        }

        return true;
    }

    public function move(string $source, string $target): bool
    {
        $this->ensureParentDirectory($target);
        if (!@\rename($source, $target)) {
            throw new FileException("Unable to move [{$source}] to [{$target}].");
        }

        return true;
    }

    /** @param string|list<string> $paths */
    public function delete(string|array $paths): bool
    {
        foreach ((array) $paths as $path) {
            if (\is_link($path) || \is_file($path)) {
                if (!@\unlink($path)) {
                    throw new FileException("Unable to delete file [{$path}].");
                }
                continue;
            }
            if (\is_dir($path)) {
                $this->deleteDirectory($path);
            }
        }

        return true;
    }

    public function touch(string $path, ?int $time = null, ?int $atime = null): self
    {
        $this->ensureParentDirectory($path);
        $modified = $time ?? \time();
        if (!@\touch($path, $modified, $atime ?? $modified)) {
            throw new FileException("Unable to touch file [{$path}].");
        }

        return $this;
    }

    public function makeDirectory(string $path, int $mode = 0755, bool $recursive = true): bool
    {
        if (\is_dir($path) && !\is_link($path)) {
            return true;
        }
        if (\is_link($path) || !@\mkdir($path, $mode, $recursive)) {
            throw new FileException("Unable to create directory [{$path}].");
        }

        return true;
    }

    /** @return list<SplFileInfo> */
    public function files(string $directory, bool $hidden = false): array
    {
        if (!$this->isDirectory($directory)) {
            return [];
        }

        $files = [];
        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $file) {
            if (!$file instanceof SplFileInfo || $file->isLink() || !$file->isFile()) {
                continue;
            }
            if (!$hidden && \str_starts_with($file->getFilename(), '.')) {
                continue;
            }
            $files[] = $file;
        }
        $this->sortFiles($files);

        return $files;
    }

    /** @return list<SplFileInfo> */
    public function allFiles(string $directory, bool $hidden = false): array
    {
        if (!$this->isDirectory($directory)) {
            return [];
        }

        $files = [];
        $this->collectFiles($directory, $hidden, $files);
        $this->sortFiles($files);

        return $files;
    }

    /** @return list<string> */
    public function directories(string $directory): array
    {
        if (!$this->isDirectory($directory)) {
            return [];
        }

        $directories = [];
        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $file) {
            if ($file instanceof SplFileInfo && !$file->isLink() && $file->isDir()) {
                $directories[] = $file->getPathname();
            }
        }
        \sort($directories, SORT_STRING);

        return $directories;
    }

    public function cleanDirectory(string $directory): bool
    {
        if (\is_link($directory)) {
            throw new FileException("Refusing to clean symbolic link [{$directory}].");
        }
        if (!\is_dir($directory)) {
            return true;
        }

        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }
            $path = $file->getPathname();
            if ($file->isLink() || $file->isFile()) {
                if (!@\unlink($path)) {
                    throw new FileException("Unable to delete file [{$path}].");
                }
                continue;
            }
            if ($file->isDir()) {
                $this->deleteDirectory($path);
            }
        }

        return true;
    }

    public function deleteDirectory(string $directory, bool $preserve = false): bool
    {
        if (\is_link($directory)) {
            if ($preserve) {
                throw new FileException("Refusing to clean symbolic link [{$directory}].");
            }
            if (!@\unlink($directory)) {
                throw new FileException("Unable to delete symbolic link [{$directory}].");
            }
            return true;
        }
        if (!\is_dir($directory)) {
            return true;
        }

        $this->cleanDirectory($directory);
        if (!$preserve && !@\rmdir($directory)) {
            throw new FileException("Unable to delete directory [{$directory}].");
        }

        return true;
    }

    public function copyDirectory(string $source, string $target): bool
    {
        if (\is_link($source)) {
            throw new FileException("Refusing to copy symbolic link [{$source}].");
        }
        if (!\is_dir($source)) {
            throw new FileException("Source directory [{$source}] does not exist.");
        }

        $sourcePath = \realpath($source);
        $targetPath = $this->resolvedPath($target);
        if ($sourcePath === false || $targetPath === $sourcePath || \str_starts_with($targetPath, $sourcePath . DIRECTORY_SEPARATOR)) {
            throw new FileException("Target directory [{$target}] must not be inside source [{$source}].");
        }

        $this->assertTreeHasNoLinks($source);
        $this->makeDirectory($target);
        foreach (new FilesystemIterator($source, FilesystemIterator::SKIP_DOTS) as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }
            $destination = $target . DIRECTORY_SEPARATOR . $file->getFilename();
            $file->isDir()
                ? $this->copyDirectory($file->getPathname(), $destination)
                : $this->copy($file->getPathname(), $destination);
        }

        return true;
    }

    public function moveDirectory(string $source, string $target, bool $overwrite = false): bool
    {
        if (\is_link($source) || !\is_dir($source)) {
            throw new FileException("Source directory [{$source}] does not exist or is not a directory.");
        }
        if ($overwrite && $this->exists($target)) {
            $this->delete($target);
        } elseif ($this->exists($target)) {
            throw new FileException("Target [{$target}] already exists.");
        }

        return $this->move($source, $target);
    }

    /** @param array<string, mixed> $data */
    public function getRequire(string $path, array $data = []): mixed
    {
        $this->assertReadablePhpFile($path);
        \extract($data, EXTR_SKIP);

        return require $path;
    }

    /** @param array<string, mixed> $data */
    public function requireOnce(string $path, array $data = []): mixed
    {
        $this->assertReadablePhpFile($path);
        \extract($data, EXTR_SKIP);

        return require_once $path;
    }

    private function ensureParentDirectory(string $path): void
    {
        $directory = \dirname($path);
        if ($directory !== '.' && !$this->isDirectory($directory)) {
            $this->makeDirectory($directory);
        }
    }

    /** @param list<SplFileInfo> $files */
    private function collectFiles(string $directory, bool $hidden, array &$files): void
    {
        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $file) {
            if (!$file instanceof SplFileInfo || $file->isLink()) {
                continue;
            }
            if (!$hidden && \str_starts_with($file->getFilename(), '.')) {
                continue;
            }
            if ($file->isDir()) {
                $this->collectFiles($file->getPathname(), $hidden, $files);
            } elseif ($file->isFile()) {
                $files[] = $file;
            }
        }
    }

    /** @param list<SplFileInfo> $files */
    private function sortFiles(array &$files): void
    {
        \usort(
            $files,
            static fn (SplFileInfo $left, SplFileInfo $right): int => $left->getPathname() <=> $right->getPathname(),
        );
    }

    private function assertTreeHasNoLinks(string $directory): void
    {
        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }
            if ($file->isLink()) {
                throw new FileException("Refusing to copy directory containing symbolic link [{$file->getPathname()}].");
            }
            if ($file->isDir()) {
                $this->assertTreeHasNoLinks($file->getPathname());
            }
        }
    }

    private function assertReadablePhpFile(string $path): void
    {
        if (!\is_file($path) || !\is_readable($path)) {
            throw new FileException("Unable to load PHP file [{$path}].");
        }
    }

    private function resolvedPath(string $path): string
    {
        $suffix = [];
        $parent = $path;
        while (!\file_exists($parent) && !\is_link($parent)) {
            $basename = \basename($parent);
            if ($basename === '.' || $basename === DIRECTORY_SEPARATOR) {
                break;
            }
            \array_unshift($suffix, $basename);
            $next = \dirname($parent);
            if ($next === $parent) {
                break;
            }
            $parent = $next;
        }

        $resolved = \realpath($parent);
        if ($resolved === false) {
            throw new FileException("Unable to resolve target path [{$path}].");
        }

        return $suffix === [] ? $resolved : $resolved . DIRECTORY_SEPARATOR . \implode(DIRECTORY_SEPARATOR, $suffix);
    }
}

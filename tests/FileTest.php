<?php

/*
 * PHP Unison Fiber Framework
 * https://github.com/php-puff/file
 * https://github.com/php-puff/file/issues
 * Copyright (c) Puff
 */

declare(strict_types=1);

namespace Puff\File\Tests;

use PHPUnit\Framework\TestCase;
use Puff\File\File;
use Puff\File\FileException;

final class FileTest extends TestCase
{
    /** @var list<string> */
    private array $roots = [];

    protected function tearDown(): void
    {
        foreach (\array_reverse($this->roots) as $root) {
            $this->remove($root);
        }
    }

    public function testReadsWritesAppendsAndAtomicallyPrepends(): void
    {
        $root = $this->directory();
        $path = $root . '/nested/data.txt';
        $files = new File();

        self::assertSame(5, $files->put($path, 'world', lock: true));
        self::assertSame(1, $files->append($path, '!'));
        self::assertSame(12, $files->prepend($path, 'hello '));
        self::assertSame('hello world!', $files->get($path, lock: true));
    }

    public function testProvidesFileMetadataAndDeterministicGlobResults(): void
    {
        $root = $this->directory();
        $files = new File();
        $first = $root . '/b.txt';
        $second = $root . '/a.txt';
        $files->put($first, 'bb');
        $files->put($second, 'a');

        self::assertTrue($files->exists($first));
        self::assertTrue($files->isFile($first));
        self::assertFalse($files->isDirectory($first));
        self::assertSame(2, $files->size($first));
        self::assertSame('file', $files->type($first));
        self::assertIsString($files->mimeType($first));
        self::assertSame($root, $files->dirname($first));
        self::assertSame('b.txt', $files->basename($first));
        self::assertSame('b', $files->name($first));
        self::assertSame('txt', $files->extension($first));
        self::assertSame([$second, $first], $files->glob($root . '/*.txt'));
    }

    public function testListsDirectAndRecursiveFilesAndPrunesHiddenDirectories(): void
    {
        $root = $this->directory();
        $files = new File();
        $files->put($root . '/b.txt', 'b');
        $files->put($root . '/a.txt', 'a');
        $files->put($root . '/nested/c.txt', 'c');
        $files->put($root . '/.top.txt', 'hidden');
        $files->put($root . '/.hidden/nested.txt', 'hidden');

        self::assertSame(
            [$root . '/a.txt', $root . '/b.txt'],
            \array_map(static fn (\SplFileInfo $file): string => $file->getPathname(), $files->files($root)),
        );
        self::assertSame(
            [$root . '/a.txt', $root . '/b.txt', $root . '/nested/c.txt'],
            \array_map(static fn (\SplFileInfo $file): string => $file->getPathname(), $files->allFiles($root)),
        );
        self::assertSame(
            [$root . '/.hidden/nested.txt', $root . '/.top.txt', $root . '/a.txt', $root . '/b.txt', $root . '/nested/c.txt'],
            \array_map(static fn (\SplFileInfo $file): string => $file->getPathname(), $files->allFiles($root, hidden: true)),
        );
        self::assertSame([$root . '/.hidden', $root . '/nested'], $files->directories($root));
        self::assertSame([], $files->files($root . '/*.txt'));
    }

    public function testCopiesMovesCleansAndDeletesDirectories(): void
    {
        $root = $this->directory();
        $files = new File();
        $source = $root . '/source';
        $copy = $root . '/copy';
        $moved = $root . '/moved';
        $files->put($source . '/nested/data.txt', 'data');

        self::assertTrue($files->copyDirectory($source, $copy));
        self::assertSame('data', $files->get($copy . '/nested/data.txt'));
        self::assertTrue($files->moveDirectory($copy, $moved));
        self::assertFalse($files->exists($copy));
        self::assertTrue($files->cleanDirectory($moved));
        self::assertTrue($files->isDirectory($moved));
        self::assertSame([], $files->allFiles($moved));
        self::assertTrue($files->deleteDirectory($moved));
        self::assertFalse($files->exists($moved));
    }

    public function testDeleteUnlinksDirectorySymlinkWithoutTouchingTarget(): void
    {
        $root = $this->directory();
        $target = $this->directory();
        $files = new File();
        $files->put($target . '/keep.txt', 'keep');
        $link = $root . '/link';
        if (!@\symlink($target, $link)) {
            self::markTestSkipped('Symbolic links are unavailable.');
        }

        self::assertTrue($files->deleteDirectory($link));
        self::assertFalse($files->exists($link));
        self::assertSame('keep', $files->get($target . '/keep.txt'));
    }

    public function testCleanDirectoryUnlinksChildSymlinkWithoutTouchingTarget(): void
    {
        $root = $this->directory();
        $target = $this->directory();
        $files = new File();
        $files->put($target . '/keep.txt', 'keep');
        $link = $root . '/link';
        if (!@\symlink($target, $link)) {
            self::markTestSkipped('Symbolic links are unavailable.');
        }

        self::assertTrue($files->cleanDirectory($root));
        self::assertFalse($files->exists($link));
        self::assertSame('keep', $files->get($target . '/keep.txt'));
    }

    public function testCopyDirectoryRejectsSymlinksBeforeCreatingDestination(): void
    {
        $root = $this->directory();
        $target = $this->directory();
        $files = new File();
        $source = $root . '/source';
        $destination = $root . '/copy';
        $files->makeDirectory($source);
        $link = $source . '/link';
        if (!@\symlink($target, $link)) {
            self::markTestSkipped('Symbolic links are unavailable.');
        }

        try {
            $files->copyDirectory($source, $destination);
            self::fail('A directory containing a symbolic link must be rejected.');
        } catch (FileException $exception) {
            self::assertStringContainsString('symbolic link', $exception->getMessage());
        }
        self::assertFalse($files->exists($destination));
    }

    public function testCopyDirectoryRejectsDestinationInsideSource(): void
    {
        $root = $this->directory();
        $files = new File();
        $source = $root . '/source';
        $files->put($source . '/data.txt', 'data');

        $this->expectException(FileException::class);
        $this->expectExceptionMessage('must not be inside source');
        $files->copyDirectory($source, $source . '/nested/copy');
    }

    public function testLoadsPhpFileWithScopedData(): void
    {
        $root = $this->directory();
        $path = $root . '/value.php';
        \file_put_contents($path, '<?php return "Hello {$name}";');

        self::assertSame('Hello Puff', (new File())->getRequire($path, ['name' => 'Puff']));
    }

    public function testThrowsUsefulExceptionsForFailedOperations(): void
    {
        $root = $this->directory();
        $files = new File();

        try {
            $files->get($root . '/missing.txt');
            self::fail('Reading a missing file must fail.');
        } catch (FileException $exception) {
            self::assertStringContainsString('missing.txt', $exception->getMessage());
        }

        $this->expectException(FileException::class);
        $files->copyDirectory($root . '/missing', $root . '/copy');
    }

    private function directory(): string
    {
        $directory = \sys_get_temp_dir() . '/puff-file-' . \bin2hex(\random_bytes(6));
        if (!\mkdir($directory)) {
            self::fail("Unable to create temporary directory [{$directory}].");
        }
        $this->roots[] = $directory;

        return $directory;
    }

    private function remove(string $path): void
    {
        if (\is_link($path) || \is_file($path)) {
            @\unlink($path);
            return;
        }
        if (!\is_dir($path)) {
            return;
        }
        foreach (new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS) as $file) {
            if ($file instanceof \SplFileInfo) {
                $this->remove($file->getPathname());
            }
        }
        @\rmdir($path);
    }
}

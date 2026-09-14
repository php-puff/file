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
use Puff\Di\Container;
use Puff\File\File;
use Puff\File\ServiceProvider;

final class ServiceProviderTest extends TestCase
{
    public function testRegistersSingletonAndAlias(): void
    {
        $container = new Container();

        (new ServiceProvider($container))->register();

        self::assertSame($container->make(File::class), $container->make(File::class));
        self::assertSame($container->make(File::class), $container->make('file'));
    }
}

<?php

/*
 * PHP Unison Fiber Framework
 * https://github.com/php-puff/file
 * https://github.com/php-puff/file/issues
 * Copyright (c) Puff
 */

declare(strict_types=1);

namespace Puff\File;

use Puff\Di\ServiceProvider as BaseServiceProvider;

final class ServiceProvider extends BaseServiceProvider
{
    public function register(): void
    {
        $this->app->alias(File::class, 'file');
        $this->app->singleton(File::class);
    }
}

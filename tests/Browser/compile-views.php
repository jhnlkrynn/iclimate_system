<?php

// Compiles every Blade view once, before the browser tests' PHP workers start (tests/Browser/serve.mjs). `artisan
// view:cache` does not help on Windows: it names the compiled file after "views\a\b.blade.php", while a page looks for
// "views/a/b.blade.php", so each worker compiled the view again and two of them collided on the rename ("Access is denied").
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$compiler = $app['blade.compiler'];
foreach (config('view.paths') as $dir) {
    foreach (Illuminate\Support\Facades\File::allFiles($dir) as $file) {
        if (str_ends_with($file->getFilename(), '.blade.php')) {
            $compiler->compile($dir.'/'.strtr($file->getRelativePathname(), DIRECTORY_SEPARATOR, '/'));
        }
    }
}

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

it('should compile every view', function (): void {
    // view:cache and view:clear wipe the compiled views folder, which other
    // processes share when the suite runs in parallel, so use a folder of our own
    $path = storage_path('framework/testing/views-'.Str::random(8));

    File::ensureDirectoryExists($path);

    config(['view.compiled' => $path]);

    (fn () => $this->cachePath = $path)->call(app('blade.compiler'));

    try {
        $this->artisan('view:cache')->assertSuccessful();

        expect(File::files($path))->not->toBeEmpty();

        $this->artisan('view:clear')->assertSuccessful();

        expect(File::files($path))->toBeEmpty();
    } finally {
        File::deleteDirectory($path);
    }
});

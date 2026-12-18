<?php

declare(strict_types=1);

it('should show the ark lighthouse banner', function (string $route) {
    $this
        ->get(route($route))
        ->assertOk()
        ->assertSeeInOrder([
            trans('general.lighthouse.title'),
            trans('general.lighthouse.subtitle'),
            'https://lighthouse.ark.io/',
            trans('general.lighthouse.action'),
        ], false);
})->with([
    'delegates',
    'delegate-monitor',
]);

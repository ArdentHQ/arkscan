<?php

declare(strict_types=1);

use App\Models\Configuration;

it('gets the round validators from the active milestones', function () {
    Configuration::factory()->roundValidators(53)->create();

    expect(Configuration::roundValidators())->toBe(53);
});

it('casts numeric round validators to an integer', function () {
    Configuration::factory()->roundValidators('53')->create();

    expect(Configuration::roundValidators())->toBe(53);
});

it('returns null round validators if there is no configuration', function () {
    expect(Configuration::roundValidators())->toBeNull();
});

it('returns null round validators if the active milestones do not have them', function () {
    Configuration::factory()->create([
        'active_milestones' => ['blockTime' => 8000],
    ]);

    expect(Configuration::roundValidators())->toBeNull();
});

it('returns null round validators if the value is invalid', function (mixed $roundValidators) {
    Configuration::factory()->roundValidators($roundValidators)->create();

    expect(Configuration::roundValidators())->toBeNull();
})->with([
    'zero'        => [0],
    'negative'    => [-1],
    'non-numeric' => ['abc'],
    'null'        => [null],
]);

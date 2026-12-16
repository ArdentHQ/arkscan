<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Configuration;
use Illuminate\Database\Eloquent\Factories\Factory;

final class ConfigurationFactory extends Factory
{
    protected $model = Configuration::class;

    public function definition()
    {
        return [
            'id'                   => 1,
            'version'              => $this->faker->semver(),
            'crypto_configuration' => [],
            'active_milestones'    => [
                'roundValidators' => 53,
            ],
        ];
    }

    public function roundValidators(mixed $count): self
    {
        return $this->state(fn () => [
            'active_milestones' => ['roundValidators' => $count],
        ]);
    }
}

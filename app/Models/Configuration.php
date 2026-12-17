<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * @property int $id
 * @property string $version
 * @property array $crypto_configuration
 * @property array $active_milestones
 */
final class Configuration extends Model
{
    use HasFactory;

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    public $timestamps = false;

    protected $connection = 'explorer';

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'crypto_configuration' => 'array',
        'active_milestones'    => 'array',
    ];

    protected $table = 'configuration';

    public static function roundValidators(): ?int
    {
        $roundValidators = Arr::get(self::query()->first()->active_milestones ?? [], 'roundValidators');

        if (! is_numeric($roundValidators) || (int) $roundValidators < 1) {
            return null;
        }

        return (int) $roundValidators;
    }
}

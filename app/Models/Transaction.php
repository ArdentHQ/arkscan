<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Casts\BigInteger;
use App\Models\Casts\CitextArray;
use App\Models\Casts\UnixSeconds;
use App\Models\Concerns\HasEmptyScope;
use App\Models\Concerns\SearchesCaseInsensitive;
use App\Models\Concerns\Transaction\CanBeSorted;
use App\Models\Concerns\Transaction\HasPayload;
use App\Models\Scopes\ContractDeploymentScope;
use App\Models\Scopes\MultiPaymentScope;
use App\Models\Scopes\OtherTransactionTypesScope;
use App\Models\Scopes\TokenTransferScope;
use App\Models\Scopes\TransferScope;
use App\Models\Scopes\UnvoteScope;
use App\Models\Scopes\UsernameRegistrationScope;
use App\Models\Scopes\UsernameResignationScope;
use App\Models\Scopes\ValidatorRegistrationScope;
use App\Models\Scopes\ValidatorResignationScope;
use App\Models\Scopes\ValidatorUpdateScope;
use App\Models\Scopes\VoteScope;
use App\Services\BigNumber;
use ArkEcosystem\Crypto\Utils\TransactionTypeIdentifier;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Laravel\Scout\Searchable;

/**
 * @property string $hash
 * @property string $block_hash
 * @property BigNumber $value
 * @property BigNumber $gas
 * @property BigNumber $gas_price
 * @property \Carbon\Carbon $timestamp
 * @property int $transaction_index
 * @property string|null $to
 * @property string $from
 * @property string $sender_public_key
 * @property int $block_number
 * @property resource|null $data
 * @property int $nonce
 * @property Wallet $sender
 * @property bool $status
 * @property BigNumber $gas_used
 * @property BigNumber $gas_refunded
 * @property string|null $deployed_contract_address
 * @property array $logs
 * @property resource|null $output
 * @property string|null $decoded_error
 * @property array $multi_payment_recipients
 * @property string|null $multi_payment_total
 * @method static \Illuminate\Database\Eloquent\Builder withScope(string $scope)
 */
final class Transaction extends Model
{
    use CanBeSorted;
    use HasFactory;
    use HasPayload;
    use SearchesCaseInsensitive;
    use HasEmptyScope;
    use Searchable;

    /**
     * A list of transaction scopes used for filtering based on type.
     *
     * Exposed through the model to keep its usage consistent across
     * all places that need to filter transactions by their type.
     */
    public const TYPE_SCOPES = [
        'validatorRegistration' => ValidatorRegistrationScope::class,
        'validatorResignation'  => ValidatorResignationScope::class,
        'transfer'              => TransferScope::class,
        'multiPayment'          => MultiPaymentScope::class,
        'vote'                  => VoteScope::class,
        'unvote'                => UnvoteScope::class,
    ];

    /**
     * The "type" of the primary key ID.
     *
     * @var string
     */
    public $keyType = 'string';

    /**
     * Indicates if the IDs are auto-incrementing.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The primary key for the model.
     *
     * @var string
     */
    protected $primaryKey = 'hash';

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'value'                    => BigInteger::class,
        'gas_price'                => BigInteger::class,
        'gas'                      => BigInteger::class,
        'timestamp'                => UnixSeconds::class,
        'transaction_index'        => 'int',
        'block_number'             => 'int',
        'status'                   => 'bool',
        'gas_used'                 => BigInteger::class,
        'gas_refunded'             => BigInteger::class,
        'logs'                     => 'array',
        'multi_payment_recipients' => CitextArray::class,
    ];

    protected $with = [];

    /**
     * Get the indexable data array for the model.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        // Notice that we only need to index the data used on to hydrate the model
        // for the search results.
        return [
            // Searchable id and used to link the transaction
            'hash' => $this->hash,
            // Used to get the recipient wallet
            'to' => $this->to,

            // Used to get the sender wallets
            'sender_public_key' => $this->sender_public_key,

            // To get the value for single payments
            // Using `__toString` since are instances of `BigNumber`
            'value'  => $this->value->__toString(),
            'fee'    => $this->gas_price->__toString(),
            // used to build the payments and sortable
            'timestamp' => $this->timestamp->unix(),
        ];
    }

    /**
     * @return Builder<self>
     */
    public static function getSearchableQuery(): Builder
    {
        $self = new static();

        return $self->newQuery()
            ->select([
                'hash',
                'sender_public_key',
                'to',
                'value',
                'gas_price',
                'timestamp',
            ])
            ->when(true, function ($query) use ($self) {
                $self->makeAllSearchableUsing($query);
            });
    }

    /**
     * Overrides `vendor/laravel/scout/src/Searchable.php@makeAllSearchable`
     * to optimize the query.
     *
     * @param  int  $chunk
     * @return void
     */
    public static function makeAllSearchable($chunk = null)
    {
        $self = new static();

        // @phpstan-ignore-next-line
        $self::getSearchableQuery()->searchable($chunk);
    }

    /**
     * A transaction belongs to a block.
     *
     * @return BelongsTo
     */
    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class, 'block_hash', 'hash');
    }

    /**
     * A transaction belongs to a sender.
     *
     * @return BelongsTo
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'sender_public_key', 'public_key');
    }

    public function getVotedForAddressAttribute(): ?string
    {
        $payload = $this->rawPayload();
        if ($payload !== null && ! TransactionTypeIdentifier::isVote($payload)) {
            return null;
        }

        $methodData = $this->getMethodData();
        if ($methodData !== null) {
            return $methodData[2][0] ?? null;
        }

        return null;
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function senderWallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'from', 'address');
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function recipientWallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'to', 'address');
    }

    /**
     * @return HasOne<Wallet, $this, Wallet|null>
     */
    public function votedFor(): HasOne
    {
        return $this->hasOne(Wallet::class, 'address', 'votedForAddress');
    }

    /**
     * @return HasMany<MultiPayment, $this>
     */
    public function multiPaymentRecipients(): HasMany
    {
        return $this->hasMany(MultiPayment::class, 'hash', 'hash');
    }

    public function scopeWithTypeFilter(Builder $query, array $filter): Builder
    {
        $hasAdjustedFilters = in_array(false, $filter, true);

        return $query
            ->when($hasAdjustedFilters, function (Builder $query) use ($filter) {
                $query->where(function (Builder $query) use ($filter) {
                    $query->where(function (Builder $query) use ($filter) {
                        $query->when($filter['transfers'] === true, function (Builder $query) {
                            $query->withScope(TransferScope::class);
                        });
                    })->orWhere(function (Builder $query) use ($filter) {
                        $query->when($filter['transfers'] === true, function (Builder $query) {
                            $query->withScope(TokenTransferScope::class);
                        });
                    })
                    ->orWhere(function (Builder $query) use ($filter) {
                        $query->when($filter['multipayments'] === true, function (Builder $query) {
                            $query->withScope(MultiPaymentScope::class);
                        });
                    })
                    ->orWhere(function (Builder $query) use ($filter) {
                        $query->when($filter['votes'] === true, function (Builder $query) {
                            $query->withScope(VoteScope::class);
                        });
                    })
                    ->orWhere(function (Builder $query) use ($filter) {
                        $query->when($filter['votes'] === true, function (Builder $query) {
                            $query->withScope(UnvoteScope::class);
                        });
                    })
                    ->orWhere(function (Builder $query) use ($filter) {
                        $query->when($filter['validator'] === true, function (Builder $query) {
                            $query->withScope(ValidatorRegistrationScope::class);
                        });
                    })
                    ->orWhere(function (Builder $query) use ($filter) {
                        $query->when($filter['validator'] === true, function (Builder $query) {
                            $query->withScope(ValidatorResignationScope::class);
                        });
                    })
                    ->orWhere(function (Builder $query) use ($filter) {
                        $query->when($filter['validator'] === true, function (Builder $query) {
                            $query->withScope(ValidatorUpdateScope::class);
                        });
                    })
                    ->orWhere(function (Builder $query) use ($filter) {
                        $query->when($filter['username'] === true, function (Builder $query) {
                            $query->withScope(UsernameRegistrationScope::class);
                        });
                    })
                    ->orWhere(function (Builder $query) use ($filter) {
                        $query->when($filter['username'] === true, function (Builder $query) {
                            $query->withScope(UsernameResignationScope::class);
                        });
                    })
                    ->orWhere(function (Builder $query) use ($filter) {
                        $query->when($filter['contract_deployment'] === true, function (Builder $query) {
                            $query->withScope(ContractDeploymentScope::class);
                        });
                    })
                    ->orWhere(function (Builder $query) use ($filter) {
                        $query->when($filter['others'] === true, function (Builder $query) {
                            $query->withScope(OtherTransactionTypesScope::class);
                        });
                    });
                });
            });
    }

    public function fee(): BigNumber
    {
        $gasPrice = clone $this->gas_price;

        return $gasPrice->multipliedBy($this->gas_used->valueOf());
    }

    public function transactionError(): ?string
    {
        if ($this->status === true) {
            return null;
        }

        $error = null;
        if ($this->decoded_error !== null && $this->decoded_error !== 'execution reverted') {
            $error = $this->decoded_error;
        } elseif ($this->decoded_error === 'execution reverted') {
            $insufficientGasThreshold = config('arkscan.transaction.insufficient_gas_threshold', 0.95);
            $gasUsed                  = BigNumber::new($this->gas_used->valueOf()->toFloat());
            if ($gasUsed->dividedBy($this->gas, 2, RoundingMode::Down)->valueOf()->toFloat() > $insufficientGasThreshold) {
                $error = 'Out of gas?';
            }
        }

        if ($error === null) {
            return null;
        }

        if (str_contains($error, ' ')) {
            return $error;
        }

        /** @var string $formatted */
        $formatted = preg_replace('/([A-Z])/', ' \1', $error);

        return trim($formatted);
    }

    public function recipientAddress(): string
    {
        if (! is_null($this->to)) {
            return $this->to;
        }

        if ($this->deployed_contract_address !== null) {
            return $this->deployed_contract_address;
        }

        return $this->from;
    }

    public function url(): string
    {
        return route('transaction', $this->hash);
    }

    /**
     * Get the current connection name for the model.
     *
     * @return string
     */
    public function getConnectionName()
    {
        return 'explorer';
    }
}

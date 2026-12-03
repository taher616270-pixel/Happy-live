<?php

namespace Modules\PaymentGateways\Entities;

use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\PaymentCoin;
use Modules\PaymentGateways\Entities\PaymentGateway;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Coin extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    /**
     * coins.usd is DECIMAL(20,4) since 2026_10_01_080000, and PDO hands a
     * DECIMAL back as a string ("0.9900"). The app's price tile reads this as
     * a number (coins_view.dart: `usd % 1`), and the shape contract pins it as
     * one. 'float' is the type the DOUBLE column produced, so the wire format
     * is byte-for-byte what the app was built against; 'decimal:4' would keep
     * the string.
     */
    protected $casts = [
        'usd' => 'float',
    ];

    protected static function booted(): void
    {
        // a gateway that has no open package left is closed (GatewayActivation): nothing is offered that cannot be bought
        $close = fn (self $coin) => \Modules\PaymentGateways\Support\GatewayActivation::closeIfEmpty($coin->payment_gateway_id === null ? null : (int) $coin->payment_gateway_id);
        static::saved(function (self $coin) use ($close) {
            $close($coin);
            // moved to another gateway: the one it left may have no open package now
            if ($coin->wasChanged('payment_gateway_id') && $coin->getOriginal('payment_gateway_id') !== null) {
                \Modules\PaymentGateways\Support\GatewayActivation::closeIfEmpty((int) $coin->getOriginal('payment_gateway_id'));
            }
        });
        static::deleted($close);
        static::forceDeleted($close);
    }

    /** one rule for "is this package on sale": a row with no status was never switched off (the list, the purchase and the gateway activation all ask this) */
    public function scopeOpen($query)
    {
        return $query->where(fn ($q) => $q->whereNull($query->qualifyColumn('status'))->orWhere($query->qualifyColumn('status'), '<>', 0));
    }

    public function isOpen(): bool
    {
        return $this->status === null || (int) $this->status !== 0;
    }

    /** the price as the DECIMAL(20,4) column holds it, a string: no float on the way to bcadd (the model cast is a float, which loses digits above 2^53 and prints 1.0E+25) */
    public function usdExact(): string
    {
        $raw = $this->getRawOriginal('usd');
        if (is_string($raw) && preg_match('/\A\d{1,16}(\.\d{1,4})?\z/', $raw) === 1) {
            return $raw;
        }

        return sprintf('%.4F', (float) $this->usd);
    }

    /**
     * The price after the admin's discount, shown (never stored): usd x (100 - discount) / 100 to the cent. No discount: the price as it is.
     * The discount is the admin's figure for an agency package; nothing here prices a coin from a dollar.
     */
    public function usdDue(): string
    {
        $usd = bcadd($this->usdExact(), '0', 4);
        $discount = $this->discount_percent === null ? '0' : (string) $this->discount_percent;

        return bcadd(bcdiv(bcmul($usd, bcsub('100', $discount, 2), 6), '100', 6), '0.005', 2);
    }

    public function paymentGateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id');
    }

    public function paymentCoin(): BelongsTo
    {
        return $this->belongsTo(PaymentCoin::class, 'payment_gateway_id');
    }
    public function logs()
    {
        return $this->hasMany(CoinLog::class, 'coin_id');
    }

}

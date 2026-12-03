<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A purchase a gateway or the bank took back after its coins were delivered, as recorded (PaymentRefunds::record). Read by the panel; nothing writes a balance from it. */
final class PaymentRefund extends Model
{
    protected $table = 'f_payment_gateways__refunds';

    protected $guarded = ['id'];

    protected $hidden = ['reference'];

    protected $casts = [
        'voided_at' => 'datetime',
        'seen_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'was_test' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

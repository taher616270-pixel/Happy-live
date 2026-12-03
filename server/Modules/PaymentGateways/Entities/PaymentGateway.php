<?php

namespace Modules\PaymentGateways\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PaymentGateway extends Model
{
    use HasFactory;

    protected $guarded = [];

    /** the tables of withdrawal requests whose payment_gateway_id is a foreign key that cascades on delete (the host's requests under their old name, then renamed, and the charging agents') */
    private const REQUEST_TABLES = ['agent_earning_withdrawal_requests', 'earning_withdrawal_requests', 'salary_requests'];

    protected static function booted(): void
    {
        // a gateway that a withdrawal request points at would take the request with it inside the database (the foreign keys cascade), past the request's own refusal
        // to be deleted, and leave the amount held on its agency or host (the panel's delete and the generic delete both come here)
        static::deleting(function (self $gateway): void {
            foreach (self::REQUEST_TABLES as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'payment_gateway_id')
                    && DB::table($table)->where('payment_gateway_id', $gateway->getKey())->exists()) {
                    throw new \Modules\PaymentGateways\Exceptions\PaymentMethodInUse(__('A payment method that withdrawal requests point at is not deleted: the requests move to the new withdrawal first.'));
                }
            }
        });
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_payment_gateways', 'user_id', 'payment_gateway_id')->withTimestamps();
    }
}

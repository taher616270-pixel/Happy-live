<?php
namespace Modules\Wallet\Entities;

use Modules\Wallet\Entities\UserWallet;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\Wallet\Concerns\EnforcesLedgerContract;


class WalletLog extends Model
{
    /**
     * Every row is checked against the ledger contract as it is written, and
     * can never be updated afterwards. See the trait for what the contract is.
     */
    use EnforcesLedgerContract;

    /** What `related_id` points at. Null on rows written before this existed. */
    public const RELATED_USER = 'user';
    public const RELATED_AGENCY = 'agency';
    public const RELATED_TARGET = 'target';

    protected $fillable = [
        'wallet_id',
        'user_id',
        'amount',
        'operation',
        'type',
        'before_amount',
        'after_amount',
        'related_id',
        'related_type',
        'operation_key',
    ];

    public function wallet()
    {
        return $this->belongsTo(UserWallet::class);
    }

    /**
     * `target` (a RELATED_TARGET row's agency target) and `relatedAgency` (a RELATED_AGENCY row's agency) are relations of the
     * agencies feature: it adds them from its provider with WalletLog::resolveRelationUsing, keyed on `related_id`. A base without
     * it has neither, and relatedFor() then has no counterpart to give for those two kinds.
     */

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'related_id');
    }
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * `related_id` is a pointer; `related_type` says which table it points at.
     *
     * Before `related_type` existed the pointer had no target, and since
     * `users` and `agencies` have independent auto-increments the same integer
     * is a valid row in both. A $10 transfer to shipping agency #5 was
     * therefore rendered as a transfer to user #5 — a stranger's name on a
     * customer's money screen (a client's wallet_logs, 2026-09-15).
     *
     * Resolve through relatedFor(), never through one of these relations
     * directly, so the discriminator cannot be forgotten at a call site.
     */
    public function relatedUser()
    {
        return $this->belongsTo(User::class, 'related_id');
    }


    /**
     * The counterpart this row points at, or null when the row carries no
     * discriminator and therefore cannot be resolved without guessing.
     */
    public function relatedFor()
    {
        return match ($this->related_type) {
            self::RELATED_USER   => $this->relatedUser,
            self::RELATED_AGENCY => $this->relatedAgency,
            self::RELATED_TARGET => $this->target,
            default              => null,
        };
    }

    /**
     * The writer half of the contract.
     *
     * Callers already know which kind of counterpart they have — they say so
     * with the array key they pass (ChargeRepoService uses `receiver_id` for a
     * user and `agency_id` for a shipping agency). That distinction is kept
     * here in `related_type`.
     *
     * @return array{0: int|null, 1: string|null} [related_id, related_type]
     */
    public static function resolveRelated($descriptionData)
    {
        if (!is_array($descriptionData)) {
            return [null, null];
        }

        foreach ([
            'receiver_id' => self::RELATED_USER,
            'agency_id'   => self::RELATED_AGENCY,
            'target_id'   => self::RELATED_TARGET,
        ] as $key => $type) {
            if (isset($descriptionData[$key])) {
                return [(int) $descriptionData[$key], $type];
            }
        }

        return [null, null];
    }
}

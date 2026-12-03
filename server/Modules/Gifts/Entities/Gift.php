<?php

namespace Modules\Gifts\Entities;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Gifts\Database\Factories\GiftFactory;
use App\Models\User;

class Gift extends Model
{
    use HasFactory;

    protected static function newFactory(): GiftFactory
    {
        return GiftFactory::new();
    }


    public $sortable = [
        'order_column_name' => 'sort', // Set this to your column name
        'sort_when_creating' => true,
    ];

    /**
     * The gift `type` each SPECIAL gift-category class owns.
     *
     * `gifts.type` and `gift_categories.type` are two spellings of one fact, and
     * GiftCategorySeeder is where the pairing was written down: it created each
     * category and then filed the existing gifts into it BY type - 6 into the
     * lucky_gift category and 1/2/3/4/5/7 into the six 'normal' ones.
     *
     * Nothing has enforced the pairing since. The admin gift form has no `type`
     * field at all, so every gift the panel creates takes the column default (1)
     * whatever category it was created in. An ordinary gift inside the lucky
     * category is then posted to the lucky endpoint by the client itself, because
     * the app picks its endpoint by CATEGORY and not by type - the door 33,676
     * draws on nine such gifts walked through on a client, 2026-08-30 to 09-04.
     *
     * 'normal' is deliberately absent: it is not one type but a class of them
     * (hot, country, moment, famous and events all sit under a 'normal'
     * category), so a gift filed there keeps whatever type it has, as long as
     * that type is not the one owned below.
     */
    public const TYPE_BY_CATEGORY_TYPE = [
        'lucky_gift' => 6,
    ];

    /** What a gift becomes when it leaves an owned category for an ordinary one. */
    public const TYPE_ORDINARY = 1;

    protected static function booted(): void
    {
        static::saving(static fn (self $gift) => $gift->syncTypeToCategory());
    }

    /**
     * Make `type` agree with the category this save leaves the gift in.
     *
     * Derivation and not refusal, on purpose: the form has no `type` field for an
     * admin to correct, so a validation error would only make creating a lucky
     * gift impossible from the panel - which is the very thing
     * a client's admin was trying to do. The category IS the admin's choice; the type
     * is the internal spelling of it, and nobody should have to know both.
     *
     * It lives on the model rather than in GiftController because three panel
     * paths write `gift_category_id`: the create/edit form, the per-row move
     * action, and the batch move. Two of them never open the form at all.
     *
     * Runs on create, and on an update only when THIS save moves the gift or sets
     * a type. An admin editing the price of a row that already carries the
     * mismatch must not have its type - and with it the receiver's cut and the
     * shape of the client's store - rewritten underneath them: those rows are the
     * owner's decision, not this hook's.
     */
    public function syncTypeToCategory(): void
    {
        if ($this->exists && ! $this->isDirty(['gift_category_id', 'type'])) {
            return;
        }

        // No category is nothing to agree with. Such a gift appears in no tab the
        // app can render, so it reaches neither endpoint by category - and one
        // exists on all five databases (id 1, 'Twin Red Hearts'), which an
        // unconditional rule would silently retype the moment anyone edited it.
        if (empty($this->gift_category_id)) {
            return;
        }

        $categoryType = GiftCategory::whereKey($this->gift_category_id)->value('type');

        if ($categoryType === null) {
            return;
        }

        if (isset(self::TYPE_BY_CATEGORY_TYPE[$categoryType])) {
            $this->type = self::TYPE_BY_CATEGORY_TYPE[$categoryType];

            return;
        }

        // The other direction, which the batch move can produce in one click: a
        // lucky gift dropped into an ordinary category. Left as it was it
        // becomes unsendable rather than wrong - GiftLogService refuses type 6 on
        // the ordinary path, and the app stops offering it on the lucky one the
        // moment it leaves the lucky tab.
        if (in_array((int) $this->type, self::TYPE_BY_CATEGORY_TYPE, true)) {
            $this->type = self::TYPE_ORDINARY;
        }
    }
    // protected $fillable=['use_count'];
    protected $guarded = [];

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_gifts')
            ->withPivot('quantity');
    }

    public function category()
    {
        return $this->belongsTo(GiftCategory::class, 'gift_category_id');
    }
}

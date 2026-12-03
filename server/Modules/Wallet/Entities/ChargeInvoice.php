<?php

namespace Modules\Wallet\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChargeInvoice extends Model
{
    use HasFactory;
    protected $guarded = [];

    /** the panel admin's note: panel screens read it by name, a model turned into JSON for the app never carries it */
    protected $hidden = ['admin_note'];
}

<?php

namespace Modules\AgencyApp\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AgencyManagerDeleted extends Model
{
    use HasFactory;

    protected $table = 'agency_manger_deleteds';

    protected $guarded = [];
}

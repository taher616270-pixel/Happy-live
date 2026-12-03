<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Concerns\TranslatableContent;
use Illuminate\Database\Eloquent\Model;

class DeleteAccount extends Model
{
    use HasFactory;
    use TranslatableContent;

    protected $guarded = [];

    /** the reason as a user reads it in the app: the column is the default language's text, the others are translated (Translated::of) */
    protected function translatableFields(): array
    {
        return ['title' => ['max_length' => 255]];
    }
}

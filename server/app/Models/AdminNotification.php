<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AdminNotification extends Model
{
    use HasFactory;

    protected $fillable = [
        'type', 'model_id', 'model_type', 'title', 'message',
        'is_read', 'admin_id', 'read_at','data'
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'read_at' => 'datetime',
        'data' => 'array',
    ];

    public function model()
    {
        return $this->morphTo();
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    /** the rows meant for everyone, and the ones addressed to this admin alone (admin_id): another staff member's row never shows */
    public function scopeAddressedTo($query, int $adminId)
    {
        return $query->where(fn ($w) => $w->whereNull($this->qualifyColumn('admin_id'))->orWhere($this->qualifyColumn('admin_id'), $adminId));
    }

    /** the rows of a type this admin has not switched off (My notification settings); a row with no type always shows */
    public function scopeVisibleTo($query, int $adminId)
    {
        $query->addressedTo($adminId);
        $locked = \App\Services\Notifications\AdminNotificationTypes::lockedKeysOf($adminId);

        return $locked === [] ? $query : $query->where(fn ($w) => $w->whereNull('type')->orWhereNotIn('type', $locked));
    }

    public function scopeUnreadNotifications($query)
    {
        return $query->whereNull('read_at');
    }
}

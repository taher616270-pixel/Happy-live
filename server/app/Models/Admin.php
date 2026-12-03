<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class Admin extends Administrator
{
    protected $table = 'admin_users';

    use \App\Models\Concerns\HasModelAttributeExtensions;

    /** the attributes a feature adds to a panel account (foreign keys, ...) are registered by it (ModelExtensions::attribute) */
    protected function extensionArea(): string
    {
        return 'admin';
    }

    protected $fillable = ['email', 'password', 'name','app_id', 'avatar', 'type'];

    protected $guarded = [];

    /** the sign-in e-mail is kept in lower case, so one address is one account whatever the case it was typed in */
    public function setEmailAttribute($value): void
    {
        $value = is_string($value) ? mb_strtolower(trim($value)) : $value;
        $this->attributes['email'] = $value === '' ? null : $value;
    }

    public function user()
    {
         return $this->belongsTo(User::class, 'app_id');
    }

    public function getImgAttribute()
    {
        return $this->attributes['avatar'];
    }

    public function getImageAttribute()
    {

        return getImagePath($this->attributes['avatar']);
    }

    /** the BD's balances recorded by PanelAccountObserver and the delete stand or fall together (Laravel does not wrap a model delete; forceDelete() runs through delete()) */
    public function delete()
    {
        return DB::transaction(fn () => parent::delete());
    }

    protected static function boot()
    {
        // Registered BEFORE parent::boot(): HasPermissions' own deleting listener detaches the roles and permissions, and by then
        // isPlatformAdmin() would see an account with none. This one must run first, so a refused delete changes nothing.
        self::deleting(function ($admin) {
            // A platform-admin account (the owner) is sacrosanct — never deletable by anyone,
            // including other platform admins. Enforced at the model layer so EVERY
            // delete path (controller destroy, the DeleteUser row action, modules)
            // is covered regardless of route or permission.
            if ($admin->isPlatformAdmin()) {
                abort(403, __('The owner account cannot be deleted.'));
            }

        });

        parent::boot();

        // Listen for the 'deleting' event of the admin model
        self::deleting(function ($admin) {
            $appId = $admin->app_id;

            // An admin with no linked app user manages nothing. where(col, null)
            // is IS NULL, so this used to hand every unmanaged entity to the
            // default manager and then fail on the log insert with those writes
            // already made.
            if ($appId === null || $appId === '' || (int) $appId === 0) {
                return;
            }

        });
    }

}

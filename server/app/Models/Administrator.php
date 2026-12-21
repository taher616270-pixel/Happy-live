<?php

namespace App\Models;

use App\Models\Relations\AdminDirectPermissions;
use App\Traits\AdminTraits\HasPermissions;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;

/**
 * Class Administrator.
 *
 * #8: this hierarchy (Admin) now
 * soft-deletes like the six other models on `admin_users`, replacing the
 * read-side-only NotDeletedAdminScope workaround (commit 5e90dc08) that used
 * to hide already-deleted rows without ever actually setting `deleted_at`
 * here. SoftDeletes' own global scope does that filtering now; the compensating
 * scope class is gone.
 *
 * @property Role[] $roles
 */
class Administrator extends Model implements AuthenticatableContract
{
    use Authenticatable, HasApiTokens, HasPermissions, SoftDeletes;

    protected $fillable = ['email', 'password', 'name', 'avatar'];

    protected $hidden = ['password', 'remember_token'];

    /**
     * Create a new Eloquent model instance.
     */
    public function __construct(array $attributes = [])
    {
        $connection = config('admin.database.connection') ?: config('database.default');

        $this->setConnection($connection);

        $this->setTable(config('admin.database.users_table'));

        parent::__construct($attributes);
    }

    /**
     * Get avatar attribute.
     *
     * @param  string  $avatar
     * @return string
     */
    public function getAvatarAttribute($avatar)
    {
        if (url()->isValidUrl($avatar)) {
            return $avatar;
        }

        $disk = config('admin.upload.disk');

        $default = config('admin.default_avatar') ?: '/vendor/laravel-admin/AdminLTE/dist/img/user2-160x160.jpg';

        return admin_asset($default);
    }

    /**
     * A user has and belongs to many roles.
     */
    public function roles(): BelongsToMany
    {
        $pivotTable = config('admin.database.role_users_table');

        $relatedModel = config('admin.database.roles_model');

        return $this->belongsToMany($relatedModel, $pivotTable, 'user_id', 'role_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    /**
     * A User has and belongs to many permissions.
     */
    public function permissions(): BelongsToMany
    {
        $pivotTable = config('admin.database.user_permissions_table');

        $relatedModel = config('admin.database.permissions_model');

        $instance = $this->newRelatedInstance($relatedModel);

        return new AdminDirectPermissions(
            $instance->newQuery(), $this, $pivotTable, 'user_id', 'permission_id',
            $this->getKeyName(), $instance->getKeyName(), 'permissions'
        );
    }
}

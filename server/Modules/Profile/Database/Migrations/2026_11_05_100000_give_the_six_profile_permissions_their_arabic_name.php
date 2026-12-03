<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The six permissions the profile declares got their Arabic name (name_ar) in 2.7.3, but a permission a server already holds is never
 * written again by the panel-slot applier, so a server that had the profile before 2.7.3 would keep showing them in English in the role
 * editor. up(): fills name_ar of those six rows, and only where it is empty (NULL or ''), so a name an admin typed is never overwritten;
 * running it again changes nothing. The text is the one in Modules/Profile/feature.json (a test keeps the two equal). down(): nothing to
 * undo, the empty names it filled were a gap, not data.
 */
return new class extends Migration
{
    private const NAMES = [
        'profile.browse-country-settings' => 'تصفح إعدادات الدولة',
        'profile.edit-country-settings' => 'تعديل إعدادات الدولة',
        'profile.browse-profile-settings' => 'تصفح إعدادات الملف الشخصي',
        'profile.edit-profile-settings' => 'تعديل إعدادات الملف الشخصي',
        'profile.browse-reports' => 'عرض بلاغات البروفايل',
        'delete-profile-switch' => 'حذف زر الملف الشخصي',
    ];

    public static function names(): array
    {
        return self::NAMES;
    }

    public function up(): void
    {
        if (! Schema::hasTable('admin_permissions') || ! Schema::hasColumn('admin_permissions', 'name_ar')) {
            return;
        }
        foreach (self::NAMES as $slug => $nameAr) {
            DB::table('admin_permissions')
                ->where('slug', $slug)
                ->where(fn ($q) => $q->whereNull('name_ar')->orWhere('name_ar', ''))
                ->update(['name_ar' => $nameAr]);
        }
    }

    public function down(): void
    {
    }
};

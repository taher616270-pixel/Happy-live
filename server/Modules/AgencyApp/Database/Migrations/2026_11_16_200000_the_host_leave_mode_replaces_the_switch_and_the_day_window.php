<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Owner 11-16: "leaving is exactly like a transfer". The switch host_can_leave_agency and the day window leave_from_day / leave_to_day are
 * gone; one setting, host_leave_mode, says who takes a host out: self (the host, whenever he likes - the default), owner (the agency owner;
 * the host cannot leave by himself) or admin (only the platform admin, from the panel).
 *
 * up(): the three old rows are kept, as they were, in one settings row (host_leave_settings_backup_20261116, JSON); then host_leave_mode is
 * written when there is none: a server whose switch said 0 (no host leaves by himself, while the owner's removal always worked) gets
 * "owner", any other "self"; then the three old rows are deleted. Through the model, so the settings cache forgets each key.
 * down(): the three rows come back from the backup and host_leave_mode is deleted (only when up() wrote it). Running up() twice changes
 * nothing the second time.
 */
return new class extends Migration {
    private const OLD = ['host_can_leave_agency', 'leave_from_day', 'leave_to_day'];

    private const MODE = 'host_leave_mode';

    private const BACKUP = 'host_leave_settings_backup_20261116';

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        $old = Setting::query()->whereIn('key', self::OLD)->pluck('value', 'key')->all();

        if (! Setting::query()->where('key', self::BACKUP)->exists()) {
            Setting::query()->create([
                'key' => self::BACKUP,
                'value' => json_encode(['rows' => $old, 'mode_written' => ! Setting::query()->where('key', self::MODE)->exists()]),
            ]);
        }

        if (! Setting::query()->where('key', self::MODE)->exists()) {
            $switch = $old['host_can_leave_agency'] ?? null;
            Setting::query()->create(['key' => self::MODE, 'value' => $switch !== null && (int) $switch === 0 ? 'owner' : 'self']);
        }

        Setting::query()->whereIn('key', self::OLD)->get()->each->delete();
    }

    public function down(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        $backup = json_decode((string) Setting::query()->where('key', self::BACKUP)->value('value'), true);
        if (! is_array($backup)) {
            return;
        }
        foreach ((array) ($backup['rows'] ?? []) as $key => $value) {
            if (in_array($key, self::OLD, true) && ! Setting::query()->where('key', $key)->exists()) {
                Setting::query()->create(['key' => $key, 'value' => $value]);
            }
        }
        if (! empty($backup['mode_written'])) {
            Setting::query()->where('key', self::MODE)->get()->each->delete();
        }
        Setting::query()->where('key', self::BACKUP)->get()->each->delete();
    }
};

<?php

namespace Modules\VoiceRooms\Admin\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\Config;
use App\Models\Setting;
use App\Services\SettingsService;
use App\Models\AppFeature;
use Modules\VoiceRooms\Entities\RoomRule;
use Modules\VoiceRooms\Services\StreamSettings;
use Modules\VoiceRooms\Services\RoomModeService;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoomSettingsController extends Controller
{
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'Room-setting';
    public $permission_name = 'room-settings';

    /**
     * The `configs` keys this screen owns: every input of the forms in
     * Modules/VoiceRooms/Resources/views/admin/room_settings.blade.php that posts to
     * room-settings.store (the mode switches post to saveModes and write
     * `settings`, not here). store() used to write whatever key the request
     * carried, so any holder of edit-room-settings could create or overwrite
     * any configs row. A key outside this list is refused with 422.
     */
    public const OWNED_KEYS = [
        'paid_room', 'paid_room_amount',
        'room_rule', 'private_comment_price',
        'special_message_coin', 'max_room_admin', 'show_room', 'new_room_days',
    ];

    public const FILE_KEYS = ['open_mic_image', 'close_mic_image', 'default_room_background'];

    /** the biggest picture each file key takes, in KB (the default background is a full-screen picture: 8 MB, as it always was) */
    private const FILE_MAX_KB = ['default_room_background' => 8192];

    /**
     * What each owned key may hold, checked before anything is uploaded or written. The values
     * are prices and limits read straight into money and room logic: a negative or non-numeric price
     * used to be saved as is, and RoomRepoService::chargeCoins() does nothing below 1 coin, so a bad
     * price meant the paid feature was silently free; a huge max_room_admin lifted the cap for good.
     * Prices that must debit start at 1.
     */
    private const VALUE_RULES = [
        'paid_room' => ['sometimes', 'required', 'boolean'],
        'paid_room_amount' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9000000000000000'],
        'room_rule' => ['sometimes', 'required', 'string', 'max:2000'],
        'private_comment_price' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:9000000000000000'],
        'special_message_coin' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9000000000000000'],
        'max_room_admin' => ['sometimes', 'required', 'integer', 'min:1', 'max:100'],
        'show_room' => ['sometimes', 'required', 'boolean'],
        'new_room_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:30'],
    ];

    /**
     * Keys that may be left blank: the reader has its own default (private comment 100, special message 50), so a blank
     * field removes the row and the default applies. Storing '' would read as a price of nothing.
     */
    private const OPTIONAL_KEYS = ['private_comment_price', 'special_message_coin', 'new_room_days'];

    /** Sent by the page itself, never stored. youtube_key: dead (see store()). */
    private const IGNORED_KEYS = ['_token', '_method', '_pjax', 'youtube_key'];

    public function index(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_name);
        }
        $settings = Config::pluck('value', 'name')->toArray();
        // the rules are one text in the default language (the other languages are written in the translations page)
        $settings['room_rule'] = RoomRule::text();
        $roomModes = [];
        // Every audio-room mode gets a name, an image AND one switch. Live
        // streams have no modes, so nothing here reaches
        // them. The default layout used to be pinned open; the owner could then
        // never close it, so the guarantee moved to a count (closesTheLastMode).
        foreach (RoomModeService::modes() as $id => $mode) {
            // array_merge, NOT `+`: the union operator keeps the LEFT side's
            // value for a key that exists on both, and MODES already has a
            // `name` (the stream name, 'topCenter'/'party'). With `+` the
            // owner's saved name was silently dropped and the box redrew the
            // stream name instead -- and because the box is what the next save
            // posts, saving any other field overwrote the name he had chosen.
            $roomModes[$id] = array_merge($mode, [
                'title'   => __($mode['label']),
                'name'    => RoomModeService::customName($id),
                'image'   => getImagePath(RoomModeService::image($id)),
                'enabled' => RoomModeService::enabled($id),
                'mic_open' => RoomModeService::micImage($id, 'open'),
                'mic_close' => RoomModeService::micImage($id, 'close'),
            ]);
        }
        // The panel locks the last open LAYOUT; the server refuses the save
        // regardless (saveModes), so the two agree without the UI being the
        // guard. Cinema runs inside a room and is never the lock:
        // closing every layout would leave the picker with nothing to offer.
        $openLayouts = array_values(array_filter(
            RoomModeService::layoutIds(),
            fn($id) => RoomModeService::enabled($id)
        ));
        $lastEnabledMode = count($openLayouts) === 1 ? $openLayouts[0] : null;

        return $content
            ->header(__('Settings'))
            ->description('')
            ->body(view('voice_rooms::admin.room_settings', [
                'settings' => $settings,
                'roomModes' => $roomModes,
                'lastEnabledMode' => $lastEnabledMode,
                'sections' => self::sections(),
                'addonSwitches' => self::addonSwitches(),
            ]));
    }

    /** the tabs of this page, by id: a section id an add-on cannot take (it would open or hide a tab of the page itself) */
    public const OWN_TAB_IDS = ['PaidRoom', 'additional_settings', 'admin_settings', 'show_room', 'microphone_settings', 'room_background', 'room_modes', 'utd_stream', 'room_addons'];

    /**
     * The sections add-ons put on this page (`room_settings.section`, PanelSlots): each is a tab after the page's own, drawn from the view the add-on
     * names (it keeps its own form and its own route, so the page knows nothing of it). Entry: label (a translation key), view, view_data?, order?, visible?.
     * An id that is not lowercase letters, digits or `_`, one the page already uses, and a section whose visible() says no, are left out.
     *
     * @return array<string,array{label:string,view:string,view_data:array<string,mixed>}>
     */
    public static function sections(): array
    {
        $found = [];
        foreach (\App\Admin\Support\PanelSlots::all('room_settings.section') as $id => $section) {
            if (! is_string($id) || preg_match('/^[a-z][a-z0-9_]*$/', $id) !== 1 || in_array($id, self::OWN_TAB_IDS, true)) {
                continue;
            }
            if (! is_string($section['label'] ?? null) || ! is_string($section['view'] ?? null)) {
                continue;
            }
            if (isset($section['visible']) && is_callable($section['visible']) && ! ($section['visible'])()) {
                continue;
            }
            $found[$id] = ['label' => $section['label'], 'view' => $section['view'], 'view_data' => (array) ($section['view_data'] ?? []), 'order' => (int) ($section['order'] ?? 100)];
        }
        uasort($found, fn ($a, $b) => $a['order'] <=> $b['order']);

        return array_map(fn ($s) => array_diff_key($s, ['order' => 1]), $found);
    }

    /**
     * The real-time engine (UTD Stream) credentials: the rooms' own settings (`voice_rooms.utd_stream.*`, see StreamSettings). A secret
     * left blank keeps the stored one (it is never sent back to the page); the url and the app id may be cleared.
     */
    public function saveStream(Request $request): RedirectResponse
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $data = $request->validate([
            'base_url' => ['nullable', 'url', 'max:255'],
            'app_id' => ['nullable', 'string', 'max:255'],
            'app_key' => ['nullable', 'string', 'max:255'],
            'server_secret' => ['nullable', 'string', 'max:255'],
            'callback_secret' => ['nullable', 'string', 'max:255'],
            'identity_attributes_send' => ['nullable', 'in:0,1'],
        ]);

        DB::transaction(function () use ($data) {
            foreach (StreamSettings::KEYS as $key) {
                $value = trim((string) ($data[$key] ?? ''));
                if ($value === '' && in_array($key, StreamSettings::SECRETS, true)) {
                    continue;
                }
                StreamSettings::set($key, $value);
            }
            // the switch that puts a person's identity into the room token (closed until it is opened here); a form that does not carry it leaves it as it is
            if (isset($data['identity_attributes_send'])) {
                (new \App\Services\SettingsService())->set(\Modules\VoiceRooms\Services\RoomIdentitySink::SWITCH_KEY, $data['identity_attributes_send']);
            }
        });

        admin_toastr(__('Engine settings saved.'), 'success');

        return back();
    }

    /**
     * The rooms' own switches of this tab, the app_features row by the label of its switch. The charisma and the special message are parts of the
     * rooms, their rows `charizma` and `special_message` legacy switches of the rooms.
     */
    public const OWN_SWITCHES = ['charizma' => 'Charisma', 'special_message' => 'Special message'];

    /**
     * The switches the tab shows, each while its row exists, with the state of that row.
     *
     * @return array<string,array{slug:string,switch:string,label:string,on:bool}>
     */
    public static function addonSwitches(): array
    {
        $out = [];
        foreach (self::OWN_SWITCHES as $switch => $label) {
            $row = AppFeature::where('slug', $switch)->first();
            if ($row !== null) {
                $out[$switch] = ['slug' => $switch, 'switch' => $switch, 'label' => $label, 'on' => (bool) $row->status];
            }
        }
        return $out;
    }

    /**
     * Turns the add-on switches on or off. Only the app switch (the app_features row) moves: the add-on stays installed and its data (for
     * Charisma, charisma_levels) is not touched. The row is saved through the model so its saved() hook flushes the cached switch.
     */
    public function saveAddons(Request $request): RedirectResponse
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $switches = self::addonSwitches();
        $request->validate(array_fill_keys(array_map(fn ($s) => 'addon_' . $s, array_keys($switches)), ['nullable', 'boolean']));

        foreach ($switches as $slug => $addon) {
            if (! $request->has('addon_' . $slug)) {
                continue;
            }
            $row = AppFeature::where('slug', $addon['switch'])->first();
            $want = $request->boolean('addon_' . $slug) ? 1 : 0;
            if ($row !== null && (int) $row->status !== $want) {
                $row->status = $want;
                $row->save();
            }
        }

        admin_toastr(__('Settings updated successfully!'), 'success');

        return redirect()->to(admin_url('room-settings?firsttab=room_addons'));
    }

    /**
     * Room-mode switches. Separate from store() on purpose: store() writes the
     * `configs` table, while the mode switches live in `settings` under the
     * room_mode_{id} keys the app config payload and RoomModeService already
     * read. Writing them through store() would create a second, silently
     * ignored copy in the wrong store.
     */
    public function saveModes(Request $request): RedirectResponse
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $request->validate(
            array_merge(
                array_fill_keys(
                    array_map(fn($id) => 'mode_name_' . $id, array_keys(RoomModeService::modes())),
                    ['nullable', 'string', 'max:60']
                ),
                array_fill_keys(
                    array_map(fn($id) => 'mode_image_' . $id, array_keys(RoomModeService::modes())),
                    ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120']
                ),
                array_fill_keys(
                    array_merge(
                        array_map(fn($id) => 'mode_mic_open_' . $id, array_keys(RoomModeService::modes())),
                        array_map(fn($id) => 'mode_mic_close_' . $id, array_keys(RoomModeService::modes()))
                    ),
                    ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120']
                )
            )
        );

        $desired = [];
        foreach (array_keys(RoomModeService::modes()) as $id) {
            $desired[$id] = $request->boolean('mode_' . $id);
        }

        // Enforced HERE and not only in the blade: the page locks
        // the last switch, but a hidden field is a client-side claim. Nothing
        // is written when the save would close the last open mode - refusing
        // the switches and still saving the names would report success for a
        // form the admin submitted as one unit.
        //
        // Check and write are ONE transaction with the switch rows locked. Two
        // admins saving at the same instant each pass the check on their own -
        // A keeps layout 0, B keeps layout 1 - and the interleaved writes land
        // with no layout open at all, which publishes an empty active_mode that
        // the app reads as "no restriction".
        $closed = DB::transaction(function () use ($desired) {
            Setting::whereIn(
                'key',
                array_map(
                    fn($id) => RoomModeService::settingKey($id),
                    array_keys(RoomModeService::modes())
                )
            )->lockForUpdate()->get();

            if (RoomModeService::closesTheLastMode($desired)) {
                return true;
            }

            foreach ($desired as $id => $on) {
                $this->putSetting(RoomModeService::settingKey($id), $on ? '1' : '0');
            }

            return false;
        });

        if ($closed) {
            admin_toastr(__('At least one seating mode must remain open — you cannot close the last one.'), 'error');

            return back();
        }

        foreach (array_keys(RoomModeService::modes()) as $id) {
            // '' is stored, not the row deleted: empty means "no name - the app
            // keeps its own translated one", which is also what a missing row
            // means, so the two states behave identically.
            $this->putSetting(RoomModeService::nameKey($id), trim((string) $request->input('mode_name_' . $id)));


            // Same uploader the mic images use (Common::upload writes to the
            // web-served disk and re-derives the extension from the bytes'
            // MIME, so a renamed file cannot land as an executable).
            $field = 'mode_image_' . $id;
            if ($request->hasFile($field)) {
                $this->putSetting(RoomModeService::imageKey($id), Common::upload('images', $request->file($field)));
            }

            // The mode's own open / closed mic picture; empty keeps what is stored.
            foreach (['open', 'close'] as $which) {
                $micField = 'mode_mic_' . $which . '_' . $id;
                if ($request->hasFile($micField)) {
                    $this->putSetting(RoomModeService::micKey($id, $which), Common::upload('images', $request->file($micField)));
                }
            }
        }

        RoomModeService::forgetMeta();

        admin_toastr(__('Room modes updated successfully!'), 'success');

        return back();
    }

    /**
     * The mode rows live in `settings`. SettingObserver::saved() (fired by
     * SettingsService::set() -> updateOrCreate() below) already forgets this
     * key's cache slot AND all_settings on every Setting save — a second, manual forget here duplicated exactly that and
     * risked drifting from it. It still runs inside the enclosing
     * DB::transaction() above like any other Eloquent write would.
     */
    private function putSetting(string $key, string $value): void
    {
        (new SettingsService())->set($key, $value);
    }

    /**
     * The per-key rules, plus the one rule that spans two keys: a paid room needs a price of at least 1,
     * from this request or, when the request does not carry it, from what is stored.
     */
    private function validateValues(Request $request): void
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), self::VALUE_RULES);

        $validator->after(function ($validator) use ($request) {
            if ($validator->errors()->hasAny(['paid_room', 'paid_room_amount'])) {
                return;
            }
            if (! $request->has('paid_room') && ! $request->has('paid_room_amount')) {
                return;
            }

            $stored = fn (string $name) => Config::where('name', $name)->value('value');
            $paid = $request->has('paid_room') ? $request->input('paid_room') : $stored('paid_room');
            $amount = $request->has('paid_room_amount') ? $request->input('paid_room_amount') : $stored('paid_room_amount');

            if (in_array($paid, [1, '1', true], true) && (int) $amount < 1) {
                $validator->errors()->add('paid_room_amount', __('A paid room needs a price of at least 1 coin.'));
            }
        });

        $validator->validate();
    }

    /**
     * The app's own pictures for the two mic seats, copied from the app's assets/icons (seat.png, lock_seat.png).
     * The app draws these when the config payload carries no mic image (empty `mic_images.open/close` ->
     * the client keeps Image.asset(AssetsManager.seat / lockSeat)); the panel shows them next to the custom one.
     */
    public const MIC_DEFAULTS = [
        'open_mic_image' => 'images/mic-defaults/seat.png',
        'close_mic_image' => 'images/mic-defaults/lock_seat.png',
    ];

    /**
     * "Back to default" for one mic picture: forgets the custom picture so the config payload
     * (VersionController `mic_images`) goes back to '' and the app falls back to its bundled picture, and deletes the
     * uploaded file - but only when it is a file this screen's upload put under images/ and nothing else
     * (another config row, a setting such as a room-mode picture) still points at it.
     */
    public function resetMicImage(Request $request): RedirectResponse
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $request->validate(['field' => ['required', 'string', 'in:' . implode(',', self::FILE_KEYS)]]);
        $field = (string) $request->input('field');

        $path = trim((string) Config::where('name', $field)->value('value'));

        DB::transaction(function () use ($field, $path) {
            Config::where('name', $field)->delete();
            $this->deleteUploadIfUnshared($path);
        });
        if ($field === \Modules\VoiceRooms\Support\DefaultRoomBackground::CONFIG_NAME) {
            // a builder delete fires no model event: the configs cache and the rooms' cache of the default are dropped here
            \Illuminate\Support\Facades\Cache::forget('all_configs');
            \Modules\VoiceRooms\Support\DefaultRoomBackground::forget();
        }
        admin_toastr(__('The picture is back to the default.'), 'success');

        return back();
    }

    /**
     * "Back to default" for one mode's own mic picture: forgets only that mode's setting row, so the mode
     * falls back to the global picture (RoomModeService::micImageWithFallback). The global picture is never touched.
     */
    public function resetModeMicImage(Request $request): RedirectResponse
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }

        $request->validate([
            'mode' => ['required', 'string', 'in:' . implode(',', array_keys(RoomModeService::modes()))],
            'which' => ['required', 'string', 'in:open,close'],
        ]);
        $key = RoomModeService::micKey((string) $request->input('mode'), (string) $request->input('which'));

        DB::transaction(function () use ($key) {
            $row = Setting::where('key', $key)->first();
            $path = trim((string) $row?->value);
            $row?->delete();
            $this->deleteUploadIfUnshared($path);
        });
        RoomModeService::forgetMeta();

        admin_toastr(__('The picture is back to the default.'), 'success');

        return back();
    }

    /**
     * Deletes an uploaded picture only when this screen's upload put it under images/ and no config or setting row
     * still points at it (the row being reset must already be gone).
     */
    private function deleteUploadIfUnshared(string $path): void
    {
        $normalized = str_replace(chr(92), '/', $path);
        if ($path === '' || !str_starts_with($normalized, 'images/') || str_contains($normalized, '..')) {
            return;
        }
        if (DB::table('configs')->whereIn('value', [$path, $normalized])->exists()
            || DB::table('settings')->whereIn('value', [$path, $normalized])->exists()) {
            return;
        }

        \App\Services\Media\MediaFileService::deleteImage($path);
    }

    public function store(Request $request): RedirectResponse
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-' . $this->permission_name);
        }
        // Handle file uploads for mic images
        $fileFields = self::FILE_KEYS;

        // Before anything is uploaded or written: a protected money key is refused even if it is ever added to
        // OWNED_KEYS, and so is any key this screen does not own, or a non-scalar value for one that it does.
        $allowed = array_diff(array_merge(self::OWNED_KEYS, self::FILE_KEYS), \App\Services\Settings\SensitiveKeyGuard::protectedKeys());
        $refused = [];
        foreach ($request->all() as $key => $value) {
            if (in_array($key, self::IGNORED_KEYS, true)) {
                continue;
            }
            if (! in_array($key, $allowed, true) || (is_array($value) && ! $request->hasFile($key))) {
                $refused[(string) $key] = __('This setting is not managed by this screen.');
            }
        }
        if ($refused !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($refused);
        }

        $this->validateValues($request);

        $request->validate(
            collect($fileFields)->mapWithKeys(fn (string $field) => [
                $field => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:' . (self::FILE_MAX_KB[$field] ?? 5120)],
            ])->all()
        );

        foreach ($fileFields as $field) {
            if ($request->hasFile($field)) {
                $file = $request->file($field);

                $image = Common::upload('images', $file);

                Config::updateOrCreate(['name' => $field], ['value' =>  $image]);
            }
        }

        // youtube_key (configs) is dead: the ONLY key source is settings.youtube_api_key
        // (third-party page) read server-side by YoutubeService. Dropped here so an
        // old cached form can never resurrect the legacy config row.
        $data = $request->except(array_merge(self::IGNORED_KEYS, $fileFields));

        if (array_key_exists('room_rule', $data)) {
            RoomRule::write((string) $data['room_rule']);
            unset($data['room_rule']);
        }

        foreach ($data as $key => $value) {
            if (in_array($key, self::OPTIONAL_KEYS, true) && trim((string) $value) === '') {
                Config::where('name', $key)->get()->each->delete();
                continue;
            }
            // A blank optional field arrives as null (ConvertEmptyStringsToNull) and configs.value is NOT NULL:
            // it is stored as the empty string the form shows for it, not a 500.
            Config::updateOrCreate(['name' => $key], ['value' => $value ?? '']);
        }

        admin_toastr(__('Settings updated successfully!'), 'success');

        return back();
    }
}

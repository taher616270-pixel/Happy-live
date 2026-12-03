<?php

namespace Modules\Chat\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use App\Models\Config;
use App\Services\Media\MediaFileService;
use App\Services\SettingsService;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Modules\Chat\Support\ChatMediaLimits;

class ChatSettingController extends MainController
{
    public $permission_name = 'updates_group_chat';

    public const CONTACT_NAME = 'chat_admin_contact_name';

    public const CONTACT_IMAGE = 'chat_admin_contact_image';

    public const CONTACT_IMAGE_PATH = 'chat_admin_contact_image_path';

    public const CONTACT_FOLDER = 'chat-admin-contact';

    public static function contactAvailable(): bool
    {
        return \Nwidart\Modules\Facades\Module::has('CustomerService') && \Nwidart\Modules\Facades\Module::isEnabled('CustomerService');
    }

    public function index(Content $content)
    {
        $showContact = self::contactAvailable();
        $maxMessage = Config::where('name', 'max_message')->value('value') ?? 3;
        $unlimited = Config::where('name', 'max_message_unlimited')->value('value') === '1';
        $contactName = (string) Config::where('name', self::CONTACT_NAME)->value('value');
        $contactImage = (string) Config::where('name', self::CONTACT_IMAGE)->value('value');

        return parent::index(
            $content->title(__('Chat Settings'))->view('chat::chat_settings', [
                'maxMessage' => $maxMessage, 'unlimited' => $unlimited, 'contactName' => $contactName, 'contactImage' => $contactImage, 'showContact' => $showContact, 'pinLimit' => \Modules\Chat\Support\PinLimit::base(),
                'allowedKinds' => ChatMediaLimits::allowedKinds(), 'fileMb' => ChatMediaLimits::fileMb(), 'videoMb' => ChatMediaLimits::videoMb(), 'maxMb' => ChatMediaLimits::MAX_MB, 'forwardPerMinute' => \Modules\Chat\Support\ForwardLimit::perMinute(), 'editWindow' => \Modules\Chat\Support\MessageEdit::windowMinutes(), 'linkPreview' => \Modules\Chat\Support\LinkPreview\LinkPreviewSettings::enabled(),
            ])
        );
    }

    public function saveMedia(Request $request)
    {
        if (! Admin::user()->can('*')) {
            \Encore\Admin\Auth\Permission::check('edit-' . $this->permission_name);
        }

        $max = ChatMediaLimits::MAX_MB;
        $data = $request->validate([
            'kinds' => ['nullable', 'array'],
            'kinds.*' => ['string', 'in:' . implode(',', array_keys(ChatMediaLimits::KINDS))],
            'max_file_mb' => ['required', 'integer', 'min:1', 'max:' . $max],
            'max_video_mb' => ['required', 'integer', 'min:1', 'max:' . $max],
            'forward_per_minute' => ['nullable', 'integer', 'min:1', 'max:' . \Modules\Chat\Support\ForwardLimit::MAX],
            'edit_window_minutes' => ['nullable', 'integer', 'min:0', 'max:' . \Modules\Chat\Support\MessageEdit::CEILING_MINUTES],
            'link_preview' => ['nullable', 'boolean'],
        ]);

        $settings = new SettingsService();
        $settings->set(ChatMediaLimits::TYPES_KEY, implode(',', array_values(array_unique($data['kinds'] ?? []))));
        $settings->set(ChatMediaLimits::FILE_MB_KEY, (string) $data['max_file_mb']);
        $settings->set(ChatMediaLimits::VIDEO_MB_KEY, (string) $data['max_video_mb']);
        if (isset($data['forward_per_minute'])) {
            $settings->set(\Modules\Chat\Support\ForwardLimit::KEY, (string) $data['forward_per_minute']);
        }
        if (isset($data['edit_window_minutes'])) {
            $settings->set(\Modules\Chat\Support\MessageEdit::KEY, (string) $data['edit_window_minutes']);
        }
        if (array_key_exists('link_preview', $data)) {
            $settings->set(\Modules\Chat\Support\LinkPreview\LinkPreviewSettings::KEY, $data['link_preview'] ? '1' : '0');
        }
        admin_success(__('Saved Successfully'));

        return back();
    }

    public function saveAdminContact(Request $request)
    {
        abort_unless(self::contactAvailable(), 404);

        if (! Admin::user()->can('*')) {
            \Encore\Admin\Auth\Permission::check('edit-' . $this->permission_name);
        }

        $validator = Validator::make($request->all(), [
            'contact_name' => ['nullable', 'string', 'max:60'],
            'contact_image' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],
            'remove_image' => ['nullable', 'boolean'],
        ], [
            'contact_name.*' => 'The contact name is longer than 60 characters',
            'contact_image.*' => 'The picture must be a PNG, JPG or WebP file up to 2 MB',
        ]);
        if ($validator->fails()) {
            admin_toastr(__($validator->errors()->first()), 'error');

            return back();
        }

        $this->put(self::CONTACT_NAME, trim((string) $request->input('contact_name')));

        $oldPath = (string) Config::where('name', self::CONTACT_IMAGE_PATH)->value('value');
        $file = $request->file('contact_image');
        if ($file !== null) {
            $path = MediaFileService::upload(self::CONTACT_FOLDER, $file, null, ['image/jpeg', 'image/png', 'image/webp'], 2);
            $path = str_replace(chr(92), '/', $path);
            $url = (string) getImagePath($path);
            $this->put(self::CONTACT_IMAGE_PATH, $path);
            $this->put(self::CONTACT_IMAGE, preg_match('#^https?://#i', $url) ? $url : url($url));
            $this->dropFile($oldPath, $path);
        } elseif ($request->boolean('remove_image')) {
            $this->put(self::CONTACT_IMAGE_PATH, '');
            $this->put(self::CONTACT_IMAGE, '');
            $this->dropFile($oldPath, '');
        }

        Cache::forget('all_configs');
        \App\Helpers\CacheHelper::cacheConfig();
        admin_success(__('Saved Successfully'));

        return back();
    }

    private function put(string $key, string $value): void
    {
        Config::updateOrCreate(['name' => $key], ['value' => $value]);
        Cache::forget($key);
        Cache::forever($key, $value);
    }

    private function dropFile(string $old, string $new): void
    {
        $old = str_replace(chr(92), '/', $old);
        if ($old === '' || $old === $new || ! str_starts_with($old, self::CONTACT_FOLDER . '/') || str_contains($old, '..')) {
            return;
        }
        MediaFileService::deleteImage($old);
    }
}

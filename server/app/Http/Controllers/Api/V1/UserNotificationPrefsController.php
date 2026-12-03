<?php

namespace App\Http\Controllers\Api\V1;

use App\Features\FeatureRegistry;
use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Services\Mail\RuntimeMailer;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\TemplateFeatureGroups;
use App\Support\PanelLabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The "Notifications" screen in Settings. Every type has two switches, `in_app` (the inbox, and the phone alert that rides on it) and `email`; only
 * the OFF rows are stored. A mandatory type cannot be switched off in_app (422); email can always be switched off.
 *
 * GET lists every type (registered and whose feature is on - none is hidden), grouped by feature, with the caller's state, and says whether email
 * can reach this account at all: `email_configured` (the server has a mail server), `email` (the account's confirmed address, masked, or null) and
 * `email_available` (both). PUT sets one channel of one type and answers with the same body as GET. A type nobody registered is ignored (nothing is
 * written) - a client older or newer than the server must never get a 500 here.
 */
class UserNotificationPrefsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return Common::apiResponse(true, '', $this->body($request));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|string|max:64',
            'channel' => 'required|string|max:16',
            'enabled' => 'required|boolean',
        ]);

        if (! in_array($data['channel'], NotificationTemplates::USER_CHANNELS, true)) {
            return Common::apiResponse(false, __('This notification channel does not exist.'), null, 422);
        }
        if (NotificationTypes::has($data['type'])) {
            if (! $data['enabled'] && ! NotificationTypes::canSwitch($data['type'], $data['channel'])) {
                return Common::apiResponse(false, __('This notification is mandatory and cannot be switched off in the app.'), null, 422);
            }
            NotificationTypes::set((int) $request->user()->id, $data['type'], $data['channel'], (bool) $data['enabled']);
        }

        return Common::apiResponse(true, '', $this->body($request));
    }

    private function body(Request $request): array
    {
        $user = $request->user();
        $id = (int) $user->id;
        $state = NotificationTypes::stateOf($id);

        $groups = [];
        // one scan of the installed manifests for the whole screen: a registry built per group re-reads every module (~250 ms each)
        $manifests = null;
        foreach (NotificationTypes::switchableByGroup() as $group => $types) {
            $manifests ??= $group === NotificationTypes::BASE_GROUP ? null : FeatureRegistry::make()->all();
            $groups[] = [
                'key' => $group,
                'label' => $group === NotificationTypes::BASE_GROUP ? __('App notifications') : self::groupName($group, $manifests),
                'types' => array_map(function ($t) use ($state) {
                    $mandatory = $state[$t['key']]['mandatory'];
                    $description = __($t['description']);

                    return [
                        'key' => $t['key'],
                        'label' => __($t['label']),
                        'description' => $description === $t['description'] ? null : $description,
                        'mandatory' => $mandatory,
                        'in_app' => $state[$t['key']]['in_app'],
                        'email' => $state[$t['key']]['email'],
                    ];
                }, $types),
            ];
        }

        $address = $user->confirmedEmail();
        $configured = app(RuntimeMailer::class)->configured();

        return [
            'email_configured' => $configured,
            'email' => $address === null ? null : self::mask($address),
            'email_available' => $configured && $address !== null,
            'groups' => $groups,
        ];
    }

    /** the feature's own translated name (its manifest name key), else the slug made readable */
    private static function groupName(string $group, ?array $manifests): string
    {
        $manifest = $manifests[$group] ?? null;

        return $manifest !== null ? TemplateFeatureGroups::nameOf($group, $manifest) : PanelLabel::text(ucwords(str_replace(['-', '_'], ' ', $group)));
    }

    /** a***@gmail.com: the first letter and the domain, nothing else of the local part */
    public static function mask(string $address): string
    {
        [$local, $domain] = explode('@', $address, 2) + [1 => ''];

        return mb_substr($local, 0, 1) . '***@' . $domain;
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A friend request answered before 2.11.0 left its row in the bell with Accept and Decline (nothing told the row). up(): such a row says they are
 * friends now (accepted) or becomes a plain line "no longer available" (declined, taken back, request gone); a request still waiting keeps its
 * buttons. Only content/kind/data of the rows of kind profile.friend_request are updated, nothing is deleted; a settled row has no request id any
 * more, so running it again changes nothing. The texts are written here (a migration does not read application code); they are the ones of
 * lang/{ar,en}/notices.php. down(): nothing to undo, the text it replaced was a button for a request that no longer exists.
 */
return new class extends Migration
{
    private const TEXTS = [
        'ar' => ['friends_now' => 'أصبحتما أنت و:name صديقين', 'request_gone' => 'لم يعد طلب الصداقة من :name متاحًا'],
        'en' => ['friends_now' => 'You and :name are now friends', 'request_gone' => 'The friend request from :name is no longer available'],
    ];

    public static function texts(): array
    {
        return self::TEXTS;
    }

    public function up(): void
    {
        if (! Schema::hasTable('official_messages') || ! Schema::hasColumn('official_messages', 'kind') || ! Schema::hasColumn('official_messages', 'data')
            || ! Schema::hasTable('f_profile__friend_requests')) {
            return;
        }

        DB::table('official_messages')->where('kind', 'profile.friend_request')->whereNotNull('data')->orderBy('id')->chunkById(200, function ($rows) {
            $decoded = [];
            foreach ($rows as $row) {
                $data = json_decode((string) $row->data, true);
                if (is_array($data) && isset($data['request_id'])) {
                    $decoded[$row->id] = $data;
                }
            }
            if ($decoded === []) {
                return;
            }
            $requests = DB::table('f_profile__friend_requests')->whereIn('id', array_map(fn ($d) => (int) $d['request_id'], $decoded))->get(['id', 'status', 'sender_id'])->keyBy('id');
            $langs = DB::table('users')->whereIn('id', $rows->pluck('user_id')->unique()->all())->pluck('lan', 'id');

            foreach ($rows as $row) {
                if (! isset($decoded[$row->id])) {
                    continue;
                }
                $data = $decoded[$row->id];
                $request = $requests->get((int) $data['request_id']);
                $status = $request === null ? null : (int) $request->status;
                if ($status === 0) {
                    continue;
                }
                $texts = self::TEXTS[($langs[$row->user_id] ?? 'ar') === 'ar' ? 'ar' : 'en'];
                unset($data['request_id']);
                if ($status === 1) {
                    $name = (string) DB::table('users')->where('id', $request->sender_id)->value('name');
                    $change = ['kind' => 'profile.friend_request_accepted', 'content' => strtr($texts['friends_now'], [':name' => $name])];
                } else {
                    $name = $row->from_user_id === null ? '' : (string) DB::table('users')->where('id', $row->from_user_id)->value('name');
                    $change = ['kind' => null, 'content' => strtr($texts['request_gone'], [':name' => $name])];
                }
                DB::table('official_messages')->where('id', $row->id)->update($change + ['data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
        });
    }

    public function down(): void
    {
    }
};

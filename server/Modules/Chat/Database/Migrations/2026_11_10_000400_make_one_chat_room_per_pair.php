<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const BACKUP_ROOMS = 'chat_rooms_pair_merge_backup';
    private const BACKUP_MESSAGES = 'chat_messages_pair_merge_backup';
    private const BACKUP_AUX = 'chat_pair_merge_aux_backup';

    private const MOVED_TABLES = ['reacts', 'message_albums', 'message_replays'];

    public function up(): void
    {
        if (! Schema::hasTable('chat_rooms')) {
            return;
        }

        if (! Schema::hasColumn('chat_rooms', 'pair_key')) {
            Schema::table('chat_rooms', function (Blueprint $table) {
                $table->string('pair_key', 40)->nullable()->after('user_id2');
            });
        }

        $this->mergeDuplicatePairs();

        DB::table('chat_rooms')
            ->whereNotNull('user_id')->whereNotNull('user_id2')->whereNull('pair_key')
            ->orderBy('id')
            ->each(function ($room) {
                DB::table('chat_rooms')->where('id', $room->id)->update([
                    'pair_key' => min($room->user_id, $room->user_id2) . '-' . max($room->user_id, $room->user_id2),
                ]);
            });

        if (! $this->hasUniqueIndex()) {
            Schema::table('chat_rooms', function (Blueprint $table) {
                $table->unique('pair_key', 'uq_chat_rooms_pair');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('chat_rooms') || ! Schema::hasColumn('chat_rooms', 'pair_key')) {
            return;
        }

        if ($this->hasUniqueIndex()) {
            Schema::table('chat_rooms', function (Blueprint $table) {
                $table->dropUnique('uq_chat_rooms_pair');
            });
        }

        if (Schema::hasTable(self::BACKUP_ROOMS)) {
            foreach (DB::table(self::BACKUP_ROOMS)->get() as $room) {
                $row = (array) $room;
                unset($row['pair_key']);
                DB::table('chat_rooms')->insertOrIgnore($row);
            }
        }

        if (Schema::hasTable(self::BACKUP_MESSAGES)) {
            DB::statement(
                'UPDATE chat_messages m JOIN ' . self::BACKUP_MESSAGES . ' b ON b.message_id = m.id SET m.chat_room_id = b.old_room_id, m.server_seq = b.old_server_seq'
            );
        }

        if (Schema::hasTable(self::BACKUP_AUX)) {
            $this->giveBackWhatWasAround();
        }

        Schema::table('chat_rooms', function (Blueprint $table) {
            $table->dropColumn('pair_key');
        });
    }

    private function giveBackWhatWasAround(): void
    {
        foreach (DB::table(self::BACKUP_AUX)->where('kind', 'like', 'moved:%')->get() as $moved) {
            $table = substr($moved->kind, 6);
            if (Schema::hasTable($table)) {
                DB::table($table)->where('id', $moved->ref_id)->update(['chat_room_id' => $moved->old_room_id]);
            }
        }

        foreach (DB::table(self::BACKUP_AUX)->whereIn('kind', ['extra_member', 'pin'])->get() as $row) {
            $table = $row->kind === 'pin' ? 'pin_to_tops' : 'chat_room_members';
            if (Schema::hasTable($table)) {
                DB::table($table)->insertOrIgnore(json_decode($row->payload, true));
            }
        }

        foreach (DB::table(self::BACKUP_AUX)->where('kind', 'survivor_member_added')->pluck('ref_id') as $memberId) {
            DB::table('chat_room_members')->where('id', $memberId)->delete();
        }
        foreach (DB::table(self::BACKUP_AUX)->where('kind', 'survivor_read')->get() as $read) {
            DB::table('chat_room_members')->where('id', $read->ref_id)->update(['last_read_seq' => $read->old_value]);
        }

        if (Schema::hasColumn('users', 'current_room_chat')) {
            foreach (DB::table(self::BACKUP_AUX)->where('kind', 'current_room')->get() as $current) {
                DB::table('users')->where('id', $current->ref_id)->update(['current_room_chat' => $current->old_room_id]);
            }
        }

        foreach (DB::table(self::BACKUP_AUX)->where('kind', 'survivor_counters')->get() as $survivor) {
            $own = json_decode($survivor->payload, true);
            $last = DB::table('chat_messages')->where('chat_room_id', $survivor->ref_id)->whereNotNull('server_seq')
                ->orderByDesc('server_seq')->orderByDesc('id')->first(['id', 'server_seq', 'created_at']);
            $seq = (int) ($last->server_seq ?? 0);
            $keepsOwn = $seq <= (int) $own['last_seq'];
            DB::table('chat_rooms')->where('id', $survivor->ref_id)->update([
                'last_seq' => max((int) $own['last_seq'], $seq),
                'last_message_id' => $keepsOwn ? $own['last_message_id'] : $last?->id,
                'last_message_at' => $keepsOwn ? $own['last_message_at'] : $last?->created_at,
            ]);
        }
    }

    private function mergeDuplicatePairs(): void
    {
        $pairs = DB::table('chat_rooms')
            ->whereNotNull('user_id')->whereNotNull('user_id2')
            ->selectRaw('LEAST(user_id, user_id2) AS a, GREATEST(user_id, user_id2) AS b, COUNT(*) AS n')
            ->groupByRaw('LEAST(user_id, user_id2), GREATEST(user_id, user_id2)')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($pairs->isEmpty()) {
            return;
        }

        $this->makeBackupTables();

        foreach ($pairs as $pair) {
            $rooms = DB::table('chat_rooms')
                ->whereRaw('LEAST(user_id, user_id2) = ? AND GREATEST(user_id, user_id2) = ?', [$pair->a, $pair->b])
                ->orderBy('id')
                ->get();

            $survivor = $rooms->shift();
            foreach ($rooms as $extra) {
                DB::transaction(fn () => $this->mergeInto($survivor, $extra));
            }
        }
    }

    private function remember(string $kind, int $ref, ?int $oldRoom = null, ?int $oldValue = null, ?array $payload = null): void
    {
        DB::table(self::BACKUP_AUX)->insertOrIgnore([
            'kind' => $kind, 'ref_id' => $ref, 'old_room_id' => $oldRoom, 'old_value' => $oldValue,
            'payload' => $payload === null ? null : json_encode($payload),
        ]);
    }

    private function mergeInto(object $survivor, object $extra): void
    {
        $copy = (array) $extra;
        unset($copy['pair_key']);
        DB::table(self::BACKUP_ROOMS)->insertOrIgnore($copy);

        $own = DB::table('chat_rooms')->where('id', $survivor->id)->first();
        $this->remember('survivor_counters', (int) $survivor->id, null, null, [
            'last_seq' => (int) $own->last_seq, 'last_message_id' => $own->last_message_id, 'last_message_at' => $own->last_message_at,
        ]);

        DB::statement(
            'INSERT IGNORE INTO ' . self::BACKUP_MESSAGES . ' (message_id, old_room_id, old_server_seq, new_room_id) '
            . 'SELECT id, chat_room_id, server_seq, ? FROM chat_messages WHERE chat_room_id = ?',
            [$survivor->id, $extra->id]
        );

        DB::statement(
            'UPDATE chat_messages m JOIN (SELECT id, ROW_NUMBER() OVER (ORDER BY created_at, id) + ? AS new_seq FROM chat_messages WHERE chat_room_id = ?) r '
            . 'ON r.id = m.id SET m.chat_room_id = ?, m.server_seq = r.new_seq',
            [(int) $own->last_seq, $extra->id, $survivor->id]
        );

        $next = (int) DB::table('chat_messages')->where('chat_room_id', $survivor->id)->max('server_seq');
        $last = DB::table('chat_messages')->where('chat_room_id', $survivor->id)->orderByDesc('server_seq')->orderByDesc('id')->first(['id', 'created_at']);

        $update = ['last_seq' => max($next, (int) $own->last_seq)];
        if ($last !== null) {
            $update['last_message_id'] = $last->id;
            if ($last->created_at !== null) {
                $update['last_message_at'] = $last->created_at;
            }
        }
        DB::table('chat_rooms')->where('id', $survivor->id)->update($update);

        foreach (self::MOVED_TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'chat_room_id')) {
                foreach (DB::table($table)->where('chat_room_id', $extra->id)->pluck('id') as $rowId) {
                    $this->remember('moved:' . $table, (int) $rowId, (int) $extra->id);
                }
                DB::table($table)->where('chat_room_id', $extra->id)->update(['chat_room_id' => $survivor->id]);
            }
        }

        if (Schema::hasTable('pin_to_tops')) {
            foreach (DB::table('pin_to_tops')->where('chat_room_id', $extra->id)->get() as $pin) {
                $this->remember('pin', (int) $pin->id, (int) $extra->id, null, (array) $pin);
            }
            DB::table('pin_to_tops')->where('chat_room_id', $extra->id)->delete();
        }

        if (Schema::hasTable('chat_room_members')) {
            foreach (DB::table('chat_room_members')->where('chat_room_id', $extra->id)->get() as $member) {
                $this->remember('extra_member', (int) $member->id, (int) $extra->id, null, (array) $member);
                $readUpTo = (int) DB::table(self::BACKUP_MESSAGES . ' as b')
                    ->join('chat_messages as m', 'm.id', '=', 'b.message_id')
                    ->where('b.old_room_id', $extra->id)->where('b.old_server_seq', '<=', (int) $member->last_read_seq)
                    ->max('m.server_seq');

                $mine = DB::table('chat_room_members')->where('chat_room_id', $survivor->id)->where('user_id', $member->user_id)->first();
                if ($mine === null) {
                    $id = DB::table('chat_room_members')->insertGetId([
                        'chat_room_id' => $survivor->id,
                        'user_id' => $member->user_id,
                        'status' => $member->status,
                        'last_read_seq' => $readUpTo,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $this->remember('survivor_member_added', (int) $id);
                } elseif ($readUpTo > (int) $mine->last_read_seq) {
                    $this->remember('survivor_read', (int) $mine->id, null, (int) $mine->last_read_seq);
                    DB::table('chat_room_members')->where('id', $mine->id)->update(['last_read_seq' => $readUpTo]);
                }
            }
        }

        if (Schema::hasColumn('users', 'current_room_chat')) {
            foreach (DB::table('users')->where('current_room_chat', $extra->id)->pluck('id') as $userId) {
                $this->remember('current_room', (int) $userId, (int) $extra->id);
            }
            DB::table('users')->where('current_room_chat', $extra->id)->update(['current_room_chat' => $survivor->id]);
        }

        DB::table('chat_rooms')->where('id', $extra->id)->delete();

        if (config('chat.seq.driver', 'db') === 'redis') {
            try {
                \Illuminate\Support\Facades\Redis::connection(config('chat.seq.redis_connection', 'default'))
                    ->set(config('chat.seq.redis_key_prefix', 'chat:room:') . $survivor->id . ':seq', $update['last_seq']);
            } catch (\Throwable) {
            }
        }
    }

    private function makeBackupTables(): void
    {
        if (! Schema::hasTable(self::BACKUP_ROOMS)) {
            DB::statement('CREATE TABLE ' . self::BACKUP_ROOMS . ' LIKE chat_rooms');
            if (Schema::hasColumn(self::BACKUP_ROOMS, 'pair_key')) {
                Schema::table(self::BACKUP_ROOMS, function (Blueprint $table) {
                    $table->dropColumn('pair_key');
                });
            }
        }

        if (! Schema::hasTable(self::BACKUP_MESSAGES)) {
            Schema::create(self::BACKUP_MESSAGES, function (Blueprint $table) {
                $table->unsignedBigInteger('message_id')->primary();
                $table->unsignedBigInteger('old_room_id');
                $table->unsignedBigInteger('old_server_seq')->nullable();
                $table->unsignedBigInteger('new_room_id');
            });
        }

        if (! Schema::hasTable(self::BACKUP_AUX)) {
            Schema::create(self::BACKUP_AUX, function (Blueprint $table) {
                $table->id();
                $table->string('kind', 40);
                $table->unsignedBigInteger('ref_id');
                $table->unsignedBigInteger('old_room_id')->nullable();
                $table->unsignedBigInteger('old_value')->nullable();
                $table->longText('payload')->nullable();
                $table->unique(['kind', 'ref_id'], 'uq_pair_merge_aux');
            });
        }
    }

    private function hasUniqueIndex(): bool
    {
        return collect(Schema::getIndexes('chat_rooms'))->contains(fn ($i) => $i['name'] === 'uq_chat_rooms_pair');
    }
};

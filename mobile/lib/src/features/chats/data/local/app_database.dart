import 'dart:io';

import 'package:meta/meta.dart';
import 'package:drift/drift.dart';
import 'package:drift/native.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';
import 'package:sqlite3/sqlite3.dart';
import 'package:sqlite3_flutter_libs/sqlite3_flutter_libs.dart';

import 'tables/chat_tables.dart';
import 'daos/rooms_dao.dart';
import 'daos/messages_dao.dart';
import 'daos/outbox_dao.dart';
import 'daos/media_uploads_dao.dart';
import 'daos/sync_state_dao.dart';

part 'app_database.g.dart';

@DriftDatabase(
  tables: [
    Rooms,
    Messages,
    Outbox,
    MediaUploads,
    SyncState,
  ],
  daos: [
    RoomsDao,
    MessagesDao,
    OutboxDao,
    MediaUploadsDao,
    SyncStateDao,
  ],
)
class AppDatabase extends _$AppDatabase {
  AppDatabase() : super(_openConnection());

  AppDatabase.forTesting(super.executor);

  @override
  int get schemaVersion => 18;

  @override
  MigrationStrategy get migration => MigrationStrategy(
        onCreate: (m) async {
          await m.createAll();
          await _createIndexes();
        },
        onUpgrade: (m, from, to) async {
          await _renameClientKeyColumns();
          if (from < 2) {
            await _addColumnIfMissing(m, messages, messages.serverStatus);
            await _addColumnIfMissing(m, messages, messages.reactsJson);
            await _addColumnIfMissing(m, messages, messages.attachmentJson);
            await _addColumnIfMissing(m, messages, messages.replyPreviewJson);
          }
          if (from < 3) {
            await _addColumnIfMissing(m, rooms, rooms.peerUserId);
            await _addColumnIfMissing(m, rooms, rooms.groupId);
          }
          if (from < 4) {
            await _addColumnIfMissing(m, rooms, rooms.memberCount);
          }
          if (from < 5) {
            await _addColumnIfMissing(m, messages, messages.deleteState);
          }
          if (from < 6) {
            await _addColumnIfMissing(m, rooms, rooms.lastPreviewText);
            await _addColumnIfMissing(m, rooms, rooms.lastPreviewType);
            await _addColumnIfMissing(m, rooms, rooms.lastPreviewSenderId);
            await _addColumnIfMissing(m, rooms, rooms.lastPreviewServerMessageId);
            await _addColumnIfMissing(m, rooms, rooms.lastPreviewStatus);
            await _addColumnIfMissing(m, rooms, rooms.lastPreviewState);
            await _addColumnIfMissing(m, rooms, rooms.lastPreviewDeleteState);
            await _backfillLastPreview();
          }
          if (from < 7) {
            await _recoverOrphanDmMessages();
          }
          if (from < 9) {
            // ignore: experimental_member_use
            await m.alterTable(TableMigration(syncState));
          }
          if (from < 10) {
            await _addColumnIfMissing(m, rooms, rooms.pinnedAt);
          }
          if (from < 11) {
            await customStatement('DROP INDEX IF EXISTS idx_rooms_archived_updated');
            await _addColumnIfMissing(m, rooms, rooms.lastPreviewSenderName);
            await _addColumnIfMissing(m, rooms, rooms.hideMembersCount);
            await _addColumnIfMissing(m, rooms, rooms.editsSyncedAt);
            // ignore: experimental_member_use
            await m.alterTable(TableMigration(rooms));
          }
          if (from < 12) {
            await _addColumnIfMissing(m, rooms, rooms.lastPreviewSenderName);
          }
          if (from < 13) {
            await _addForwardedAndHideMembersCount(m);
          }
          if (from < 14) {
            await _addForwardedAndHideMembersCount(m);
          }
          if (from < 15) {
            await _addColumnIfMissing(m, messages, messages.editedAt);
            await _addColumnIfMissing(m, rooms, rooms.editsSyncedAt);
            await _addColumnIfMissing(m, messages, messages.linkPreviewJson);
          }
          if (from < 16) {
            await customStatement('DROP TABLE IF EXISTS conversation_members');
          }
          if (from < 17) {
            for (final column in const ['mime', 'width', 'height', 'duration_ms', 'size_bytes']) {
              await _dropColumnIfPresent('media_uploads', column);
            }
            await _dropColumnIfPresent('sync_state', 'last_synced_at');
          }
          if (from < 18) {
            await _addColumnIfMissing(m, messages, messages.systemMetaJson);
          }
          await _createIndexes();
        },
        beforeOpen: (details) async {
          await customStatement('PRAGMA foreign_keys = ON');
        },
      );

  Future<void> _addForwardedAndHideMembersCount(Migrator m) async {
    await _addColumnIfMissing(m, messages, messages.forwarded);
    await _addColumnIfMissing(m, rooms, rooms.hideMembersCount);
  }

  Future<void> _renameClientKeyColumns() async {
    const renames = {
      'messages': {'client_uuid': 'client_key', 'reply_to_client_uuid': 'reply_to_client_key'},
      'outbox': {'client_uuid': 'client_key'},
      'media_uploads': {'client_uuid': 'client_key'},
    };
    for (final table in renames.entries) {
      final info = await customSelect('PRAGMA table_info(${table.key})').get();
      final columns = {for (final row in info) row.data['name'] as String};
      for (final rename in table.value.entries) {
        if (columns.contains(rename.key) && !columns.contains(rename.value)) {
          await customStatement('ALTER TABLE ${table.key} RENAME COLUMN ${rename.key} TO ${rename.value}');
        }
      }
    }
    await customStatement('DROP INDEX IF EXISTS idx_outbox_client_uuid');
    final outbox = await customSelect('PRAGMA table_info(outbox)').get();
    if (outbox.any((row) => row.data['name'] == 'client_key')) {
      await customStatement('CREATE INDEX IF NOT EXISTS idx_outbox_client_key ON outbox (client_key)');
    }
  }

  Future<void> _addColumnIfMissing(
      Migrator m, TableInfo table, GeneratedColumn column) async {
    final info =
        await customSelect('PRAGMA table_info(${table.actualTableName})').get();
    final exists = info.any((row) => row.data['name'] == column.name);
    if (!exists) {
      await m.addColumn(table, column);
    }
  }

  Future<void> _dropColumnIfPresent(String table, String column) async {
    final info = await customSelect('PRAGMA table_info($table)').get();
    if (info.any((row) => row.data['name'] == column)) {
      await customStatement('ALTER TABLE $table DROP COLUMN $column');
    }
  }

  Future<void> wipeChatData() async {
    await transaction(() async {
      await delete(messages).go();
      await delete(outbox).go();
      await delete(mediaUploads).go();
      await delete(syncState).go();
      await delete(rooms).go();
    });
  }

  Future<void> _createIndexes() async {
    await customStatement(
      'CREATE INDEX IF NOT EXISTS idx_messages_room_seq '
      'ON messages (room_id, server_seq DESC)',
    );
    await customStatement(
      'CREATE INDEX IF NOT EXISTS idx_messages_room_created '
      'ON messages (room_id, created_at_client DESC)',
    );
    await customStatement(
      'CREATE INDEX IF NOT EXISTS idx_rooms_updated '
      'ON rooms (updated_at DESC)',
    );
    await customStatement(
      'CREATE INDEX IF NOT EXISTS idx_rooms_peer '
      'ON rooms (peer_user_id)',
    );
    await customStatement(
      'CREATE INDEX IF NOT EXISTS idx_outbox_room_created '
      'ON outbox (room_id, created_at, local_id)',
    );
    await customStatement(
      'CREATE INDEX IF NOT EXISTS idx_outbox_client_key '
      'ON outbox (client_key)',
    );
    await customStatement(
      'CREATE INDEX IF NOT EXISTS idx_messages_body '
      'ON messages (body)',
    );
  }

  Future<void> _backfillLastPreview() async {
    await customStatement('''
      UPDATE rooms SET
        last_preview_text = (
          SELECT m.body FROM messages m
          WHERE m.local_id = rooms.last_message_local_id),
        last_preview_type = (
          SELECT m.type FROM messages m
          WHERE m.local_id = rooms.last_message_local_id),
        last_preview_sender_id = (
          SELECT m.sender_id FROM messages m
          WHERE m.local_id = rooms.last_message_local_id),
        last_preview_server_message_id = (
          SELECT m.server_message_id FROM messages m
          WHERE m.local_id = rooms.last_message_local_id),
        last_preview_status = (
          SELECT m.server_status FROM messages m
          WHERE m.local_id = rooms.last_message_local_id),
        last_preview_state = (
          SELECT m.state FROM messages m
          WHERE m.local_id = rooms.last_message_local_id),
        last_preview_delete_state = (
          SELECT m.delete_state FROM messages m
          WHERE m.local_id = rooms.last_message_local_id)
      WHERE rooms.last_message_local_id IS NOT NULL
    ''');
  }

  Future<void> _recoverOrphanDmMessages() async {
    await transaction(() async {
      await customStatement('''
        UPDATE OR IGNORE messages
        SET room_id = (
          SELECT real.local_id
          FROM rooms orphan
          JOIN rooms real
            ON real.peer_user_id = orphan.peer_user_id
           AND real.type = orphan.type
           AND COALESCE(real.server_room_id, 0) > 0
          WHERE orphan.local_id = messages.room_id
          ORDER BY real.server_room_id DESC
          LIMIT 1
        )
        WHERE messages.room_id IN (
          SELECT orphan.local_id
          FROM rooms orphan
          WHERE orphan.type = ${RoomType.dm.index}
            AND orphan.peer_user_id IS NOT NULL
            AND COALESCE(orphan.server_room_id, 0) <= 0
            AND EXISTS (
              SELECT 1 FROM rooms real
              WHERE real.peer_user_id = orphan.peer_user_id
                AND real.type = orphan.type
                AND COALESCE(real.server_room_id, 0) > 0
            )
        )
      ''');
      await customStatement('''
        DELETE FROM rooms
        WHERE type = ${RoomType.dm.index}
          AND peer_user_id IS NOT NULL
          AND COALESCE(server_room_id, 0) <= 0
          AND EXISTS (
            SELECT 1 FROM rooms real
            WHERE real.peer_user_id = rooms.peer_user_id
              AND real.type = rooms.type
              AND COALESCE(real.server_room_id, 0) > 0
          )
      ''');
    });
  }

  @visibleForTesting
  Future<void> runOrphanRecoveryForTest() => _recoverOrphanDmMessages();

  static QueryExecutor _openConnection() {
    return LazyDatabase(() async {
      final dir = await getApplicationDocumentsDirectory();
      final file = File(p.join(dir.path, '[REMOVED]_chat.sqlite'));

      if (Platform.isAndroid) {
        await applyWorkaroundToOpenSqlite3OnOldAndroidVersions();
        final cachebase = (await getTemporaryDirectory()).path;
        sqlite3.tempDirectory = cachebase;
      }

      return NativeDatabase.createInBackground(
        file,
        setup: (db) {
          db.execute('PRAGMA busy_timeout = 30000');
          db.execute('PRAGMA journal_mode = WAL');
          db.execute('PRAGMA foreign_keys = ON');
        },
      );
    });
  }
}

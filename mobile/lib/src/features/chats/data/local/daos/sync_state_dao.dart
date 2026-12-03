import 'package:drift/drift.dart';

import '../app_database.dart';
import '../tables/chat_tables.dart';

part 'sync_state_dao.g.dart';

@DriftAccessor(tables: [SyncState])
class SyncStateDao extends DatabaseAccessor<AppDatabase>
    with _$SyncStateDaoMixin {
  SyncStateDao(super.db);

  Future<SyncStateData?> forRoom(int roomId) {
    return (select(syncState)..where((s) => s.roomId.equals(roomId)))
        .getSingleOrNull();
  }

  Future<void> upsert(SyncStateCompanion entry) {
    return into(syncState).insertOnConflictUpdate(entry);
  }

  Future<void> setCursor({
    required int roomId,
    required int lastKnownSeq,
  }) async {
    await transaction(() async {
      final current = await forRoom(roomId);
      final newSeq = (current != null && current.lastKnownSeq > lastKnownSeq)
          ? current.lastKnownSeq
          : lastKnownSeq;
      await into(syncState).insertOnConflictUpdate(SyncStateCompanion(
        roomId: Value(roomId),
        lastKnownSeq: Value(newSeq),
      ));
    });
  }

  Future<int> remove(int roomId) {
    return (delete(syncState)..where((s) => s.roomId.equals(roomId))).go();
  }
}

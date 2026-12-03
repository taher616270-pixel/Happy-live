import 'package:drift/drift.dart';

import '../app_database.dart';
import '../tables/chat_tables.dart';

part 'outbox_dao.g.dart';

@DriftAccessor(tables: [Outbox])
class OutboxDao extends DatabaseAccessor<AppDatabase> with _$OutboxDaoMixin {
  OutboxDao(super.db);

  Future<int> enqueue(OutboxCompanion entry) => into(outbox).insert(entry);

  Future<List<OutboxData>> dueOps({
    required int nowMs,
    int limit = 50,
  }) {
    return (select(outbox)
          ..where((o) =>
              o.nextRetryAt.isNull() |
              o.nextRetryAt.isSmallerOrEqualValue(nowMs))
          ..orderBy([
            (o) => OrderingTerm(expression: o.createdAt),
            (o) => OrderingTerm(expression: o.localId),
          ])
          ..limit(limit))
        .get();
  }

  Future<List<OutboxData>> waitingOfType(OutboxOpType type) =>
      (select(outbox)..where((o) => o.opType.equalsValue(type))).get();

  Future<List<OutboxData>> dueOpsForRoom({
    required int roomId,
    required int nowMs,
    int limit = 50,
  }) {
    return (select(outbox)
          ..where((o) =>
              o.roomId.equals(roomId) &
              (o.nextRetryAt.isNull() |
                  o.nextRetryAt.isSmallerOrEqualValue(nowMs)))
          ..orderBy([
            (o) => OrderingTerm(expression: o.createdAt),
            (o) => OrderingTerm(expression: o.localId),
          ])
          ..limit(limit))
        .get();
  }

  Future<bool> hasAnyOps() async {
    final row = await (select(outbox)..limit(1)).getSingleOrNull();
    return row != null;
  }

  Future<OutboxData?> findByClientKey(String clientKey) {
    return (select(outbox)..where((o) => o.clientKey.equals(clientKey)))
        .getSingleOrNull();
  }

  Future<void> recordFailure({
    required int localId,
    required int nextRetryAt,
    required String error,
  }) async {
    await transaction(() async {
      final row = await (select(outbox)
            ..where((o) => o.localId.equals(localId)))
          .getSingleOrNull();
      if (row == null) return;
      await (update(outbox)..where((o) => o.localId.equals(localId))).write(
        OutboxCompanion(
          attempts: Value(row.attempts + 1),
          nextRetryAt: Value(nextRetryAt),
          lastError: Value(error),
        ),
      );
    });
  }

  Future<int> remove(int localId) {
    return (delete(outbox)..where((o) => o.localId.equals(localId))).go();
  }

  Future<int> removeByClientKey(String clientKey) {
    return (delete(outbox)..where((o) => o.clientKey.equals(clientKey))).go();
  }
}

import 'package:drift/drift.dart';

import '../app_database.dart';
import '../tables/chat_tables.dart';

part 'media_uploads_dao.g.dart';

@DriftAccessor(tables: [MediaUploads])
class MediaUploadsDao extends DatabaseAccessor<AppDatabase>
    with _$MediaUploadsDaoMixin {
  MediaUploadsDao(super.db);

  Future<void> upsert(MediaUploadsCompanion entry) {
    return into(mediaUploads).insertOnConflictUpdate(entry);
  }

  Future<MediaUpload?> findByClientKey(String clientKey) {
    return (select(mediaUploads)
          ..where((m) => m.clientKey.equals(clientKey)))
        .getSingleOrNull();
  }

  Future<List<MediaUpload>> pendingUploads({int limit = 20}) {
    return (select(mediaUploads)
          ..where((m) =>
              m.uploadState.equalsValue(MediaUploadState.queued) |
              m.uploadState.equalsValue(MediaUploadState.uploading))
          ..limit(limit))
        .get();
  }

  Future<void> updateProgress({
    required String clientKey,
    required int bytesSent,
    MediaUploadState? state,
  }) {
    return (update(mediaUploads)
          ..where((m) => m.clientKey.equals(clientKey)))
        .write(MediaUploadsCompanion(
      bytesSent: Value(bytesSent),
      uploadState: state == null ? const Value.absent() : Value(state),
    ));
  }

  Future<void> markDone({
    required String clientKey,
    required String remoteUrl,
    String? thumbRemoteUrl,
  }) {
    return (update(mediaUploads)
          ..where((m) => m.clientKey.equals(clientKey)))
        .write(MediaUploadsCompanion(
      remoteUrl: Value(remoteUrl),
      thumbRemoteUrl:
          thumbRemoteUrl == null ? const Value.absent() : Value(thumbRemoteUrl),
      uploadState: const Value(MediaUploadState.done),
    ));
  }

  Future<void> markFailed(String clientKey) {
    return (update(mediaUploads)
          ..where((m) => m.clientKey.equals(clientKey)))
        .write(const MediaUploadsCompanion(
      uploadState: Value(MediaUploadState.failed),
    ));
  }

  Future<void> requeue(String clientKey) {
    return (update(mediaUploads)..where((m) => m.clientKey.equals(clientKey)))
        .write(const MediaUploadsCompanion(
      uploadState: Value(MediaUploadState.queued),
    ));
  }

  Future<int> remove(String clientKey) {
    return (delete(mediaUploads)..where((m) => m.clientKey.equals(clientKey)))
        .go();
  }
}

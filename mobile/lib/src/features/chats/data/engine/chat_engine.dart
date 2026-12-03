import 'package:general/src/features/chats/data/engine/sent_media_cache.dart';
import 'package:general/src/features/chats/chats_end_points.dart';
import 'package:general/src/features/chats/data/engine/chat_http.dart';
import 'package:general/src/features/chats/data/engine/dio_chat_http.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/chats/data/engine/media_storage_uploader.dart';
import 'package:general/src/core/model/my_data_model.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:general/src/features/chats/data/engine/chat_history_sync.dart';
import 'package:general/src/features/chats/data/engine/chat_repository.dart';
import 'package:general/src/features/chats/data/engine/media_upload_worker.dart';
import 'package:general/src/features/chats/data/engine/message_editor.dart';
import 'package:general/src/features/chats/data/engine/outbox_worker.dart';
import 'package:general/src/features/chats/data/engine/realtime_bootstrap.dart';
import 'package:general/src/features/chats/data/engine/realtime_client.dart';
import 'package:general/src/features/chats/data/engine/sync_engine.dart';
import 'package:general/src/features/chats/data/local/app_database.dart';
import 'package:general/src/features/chats/data/local/daos/media_uploads_dao.dart';
import 'package:general/src/features/chats/data/local/daos/messages_dao.dart';
import 'package:general/src/features/chats/data/local/daos/outbox_dao.dart';
import 'package:general/src/features/chats/data/local/daos/rooms_dao.dart';
import 'package:general/src/features/chats/data/local/daos/sync_state_dao.dart';
import 'package:get_it/get_it.dart';

void registerChatEngine(GetIt di) {
  registerChatRealtimeFollowers();

  di.registerLazySingleton<AppDatabase>(
    () => AppDatabase(),
    dispose: (db) => db.close(),
  );
  di.registerLazySingleton<RoomsDao>(() => di<AppDatabase>().roomsDao);
  di.registerLazySingleton<MessagesDao>(() => di<AppDatabase>().messagesDao);
  di.registerLazySingleton<OutboxDao>(() => di<AppDatabase>().outboxDao);
  di.registerLazySingleton<MediaUploadsDao>(
      () => di<AppDatabase>().mediaUploadsDao);
  di.registerLazySingleton<SyncStateDao>(
      () => di<AppDatabase>().syncStateDao);

  di.registerLazySingleton<RealtimeHttp>(
    () => DioRealtimeHttp(di<DioFactory>()),
  );

  di.registerLazySingleton<OutboxWorker>(
    () => OutboxWorker(
      http: di<RealtimeHttp>(),
      outboxDao: di<OutboxDao>(),
      messagesDao: di<MessagesDao>(),
      roomsDao: di<RoomsDao>(),
      mediaUploadsDao: di<MediaUploadsDao>(),
      sendMessagePath: ChatsEndPoints.sendMessage,
      onEditAnswered: MessageEditor.answeredBy(() => di<ChatRepository>()),
      onRecoverableDbError: (e, s, context) =>
          Methods.recordNonFatal(e, s, reason: context),
    ),
  );
  di.registerLazySingleton<MediaUploadWorker>(
    () => MediaUploadWorker(
      mediaUploadsDao: di<MediaUploadsDao>(),
      remote: di<MediaStorageUploader>(),
      onUploadDone: () => di<OutboxWorker>().drainOnce(),
      onUploaded: SentMediaCache.keep,
    ),
  );
  di.registerLazySingleton<SyncEngine>(
    () => SyncEngine(
      http: di<RealtimeHttp>(),
      messagesDao: di<MessagesDao>(),
      roomsDao: di<RoomsDao>(),
      syncStateDao: di<SyncStateDao>(),
      sinceSeqUrl: ChatsEndPoints.roomMessagesSince,
      beforeSeqUrl: ChatsEndPoints.roomMessagesBefore,
      roomsListUrl: ChatsEndPoints.syncRooms,
      onRecoverableDbError: (e, s, context) =>
          Methods.recordNonFatal(e, s, reason: context),
    ),
  );
  di.registerLazySingleton<ChatHistorySync>(
    () => ChatHistorySync(
      engine: di<SyncEngine>(),
      roomsDao: di<RoomsDao>(),
      store: PrefsHistorySyncStore(MyDataModel.getInstance().id ?? 0),
      onlineChanges: Connectivity().onConnectivityChanged.map(
        (results) => results.any((r) => r != ConnectivityResult.none),
      ),
      hasPendingSends: () => di<OutboxDao>().hasAnyOps(),
    ),
    dispose: (h) => h.dispose(),
  );
  di.registerLazySingleton<RealtimeClient>(
    () => RealtimeClient(
      messagesDao: di<MessagesDao>(),
      roomsDao: di<RoomsDao>(),
      syncStateDao: di<SyncStateDao>(),
      syncEngine: di<SyncEngine>(),
    ),
  );

  di.registerLazySingleton<ChatRepository>(
    () => ChatRepository(
      roomsDao: di<RoomsDao>(),
      messagesDao: di<MessagesDao>(),
      outboxDao: di<OutboxDao>(),
      mediaUploadsDao: di<MediaUploadsDao>(),
      syncEngine: di<SyncEngine>(),
      currentUserId: () => MyDataModel.getInstance().id ?? 0,
      http: di<RealtimeHttp>(),
      ensureRoomUrl: ChatsEndPoints.ensureChatRoom,
      onEnqueued: () {
        di<OutboxWorker>().drainOnce();
        di<MediaUploadWorker>().drainOnce();
      },
    ),
  );
}

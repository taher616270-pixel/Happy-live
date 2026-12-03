import 'dart:async';

import 'package:general/src/core/realtime/realtime_link.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/data/engine/chat_history_sync.dart';
import 'package:general/src/features/chats/data/engine/in_app_chat_notifier.dart';
import 'package:general/src/features/chats/data/local/app_database.dart';
import 'package:general/src/features/chats/data/local/daos/outbox_dao.dart';
import 'package:general/src/features/chats/data/engine/message_editor.dart';
import 'package:general/src/features/chats/data/engine/media_upload_worker.dart';
import 'package:general/src/features/chats/data/engine/outbox_worker.dart';
import 'package:general/src/features/chats/data/engine/realtime_client.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';

bool _workersLifecycleBound = false;

void registerChatRealtimeFollowers() {
  RealtimeLinks.onPrepare(_takeThePlaceOnTheSocket);
  RealtimeLinks.onStart(_startWorkers);
  RealtimeLinks.onShutdown(_stopWorkers);
}

void _takeThePlaceOnTheSocket() {
  di<RealtimeClient>();
}

/// The edits that waited in the outbox when the app was closed are known to the menu before the outbox sends anything.
Future<void> _startOutbox() async {
  try {
    try {
      await MessageEditor.restoreFrom(di<OutboxDao>());
    } catch (e) {
      Methods.printLog('[Realtime] the waiting edits could not be restored: $e');
    }
    di<OutboxWorker>().start();
  } catch (e) {
    Methods.printLog('[Realtime] outbox start threw: $e');
  }
}

@visibleForTesting
void startChatWorkersForTest() => _startWorkers();

void _startWorkers() {
  try {
    Methods.printLog('[Realtime] bootstrap fired');
    unawaited(_startOutbox());
    di<MediaUploadWorker>().start();
    unawaited(di<ChatHistorySync>().start());
    if (!_workersLifecycleBound) {
      _workersLifecycleBound = true;
      AppLifecycleSignal.isForeground.addListener(() {
        try {
          final foreground = AppLifecycleSignal.isForeground.value;
          if (di.isRegistered<OutboxWorker>()) {
            foreground ? di<OutboxWorker>().resume() : di<OutboxWorker>().pause();
          }
          if (di.isRegistered<MediaUploadWorker>()) {
            foreground
                ? di<MediaUploadWorker>().resume()
                : di<MediaUploadWorker>().pause();
          }
        } catch (_) {}
      });
    }
  } catch (e) {
    Methods.printLog('[Realtime] bootstrap threw: $e');
  }
}

Future<void> _stopWorkers() async {
  if (di.isRegistered<RealtimeClient>()) await di<RealtimeClient>().dispose();
  if (di.isRegistered<ChatHistorySync>()) await di<ChatHistorySync>().reset();
  if (di.isRegistered<OutboxWorker>()) di<OutboxWorker>().stop();
  if (di.isRegistered<MediaUploadWorker>()) di<MediaUploadWorker>().stop();
  InAppChatNotifier.instance.reset();
  try {
    if (di.isRegistered<AppDatabase>()) {
      await di<AppDatabase>().wipeChatData();
    }
  } catch (_) {}
}

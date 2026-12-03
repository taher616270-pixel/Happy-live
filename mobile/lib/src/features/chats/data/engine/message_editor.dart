import 'dart:async';
import 'dart:convert';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chats_end_points.dart';
import 'package:general/src/features/chats/data/engine/chat_repository.dart';
import 'package:general/src/features/chats/data/local/daos/outbox_dao.dart';
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart';

/// An edit that is on its way. [verdict] is null when the server took it, otherwise the reason; by then the row is confirmed or put back.
class EditInFlight {
  const EditInFlight(this.verdict);

  final Future<String?> verdict;
}

/// Changes the words of a message the way WhatsApp does, for the one-to-one chat (`PUT Chat-Message/{id}`) and for a channel post ([run] with its own
/// route): the row shows the new words and "Edited" at once and the edit waits in the outbox like a deletion or a reaction, so it is asked again
/// after a restart if the answer never came. A refusal puts the old words, time and card back and tells why. The other side gets the same edit
/// live (`message-edited`) or, if it was away, in the sync.
class MessageEditor {
  const MessageEditor._();

  static final Set<int> _inFlight = <int>{};
  static final Map<String, Completer<String?>> _waiting = <String, Completer<String?>>{};

  @visibleForTesting
  static void resetForTest() {
    _inFlight.clear();
    _waiting.clear();
  }

  /// The edits that waited in the outbox when the app was closed are still on their way: "Edit" is not offered again for those messages
  /// until the server has answered, as it is not for an edit started in this run. Read once at the start of the app, before the outbox sends.
  static Future<void> restoreFrom(OutboxDao outbox) async {
    for (final op in await outbox.waitingOfType(OutboxOpType.edit)) {
      try {
        final shown = (jsonDecode(op.payloadJson) as Map)['__shown'];
        if (shown is Map && shown['id'] is int) _inFlight.add(shown['id'] as int);
      } catch (e) {
        Methods.printLog('[Realtime] a waiting edit of the outbox could not be read: $e');
      }
    }
  }

  /// An edit of this message is on its way, so "Edit" is not offered again until the server has answered.
  static bool isSaving(int serverMessageId) => _inFlight.contains(serverMessageId);

  static Future<EditInFlight?> save({required int serverMessageId, required String text, ChatRepository? repository}) => run(
        serverMessageId: serverMessageId,
        text: text,
        path: ChatsEndPoints.editMessage(serverMessageId),
        body: {'message_id': serverMessageId, 'message': text},
        repository: repository,
      );

  /// Null when nothing was started: the words hold a banned word (the same check as sending, before the row changes), the phone holds
  /// no such message, or an edit of it is already on its way.
  static Future<EditInFlight?> run({
    required int serverMessageId,
    required String text,
    required String path,
    required Map<String, dynamic> body,
    ChatRepository? repository,
  }) async {
    if (!_inFlight.add(serverMessageId)) return null;
    final repo = repository ?? di<ChatRepository>();
    ShownEdit? shown;
    try {
      shown = await repo.queueEdit(serverMessageId: serverMessageId, text: text, path: path, body: body);
    } finally {
      if (shown == null) _inFlight.remove(serverMessageId);
    }
    if (shown == null) return null;
    final waiting = Completer<String?>();
    _waiting[shown.clientKey] = waiting;
    return EditInFlight(waiting.future);
  }

  /// What the outbox does when the server has answered a queued edit: the message is free for another edit first, so the row that changes
  /// next already offers "Edit" again; the row is confirmed with the server's words, time and card or the old ones are put back, then the
  /// refusal is told in a toast and whoever waits for the verdict is released. The phone that was closed in
  /// between has nobody waiting, and still confirms, puts back and tells.
  static Future<void> Function(ShownEdit shown, String? refusal, Map<dynamic, dynamic> answer) answeredBy(ChatRepository Function() repository) =>
      (shown, refusal, answer) async {
        _inFlight.remove(shown.serverMessageId);
        try {
          if (refusal == null) {
            await repository().confirmEdit(shown, text: answer['message']?.toString() ?? shown.shownText, editedAt: answer['edited_at'], answer: answer);
          } else {
            await repository().putEditBack(shown);
          }
        } finally {
          if (refusal != null) AppToast.error(navKey.currentContext, refusal);
          _waiting.remove(shown.clientKey)?.complete(refusal);
        }
      };
}

import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/chat_strings.dart';
import 'package:general/src/features/chats/chats_end_points.dart';

/// The answer to a block of the person after a report: [message] on success, [error] on failure.
class ChatBlockResult {
  const ChatBlockResult.done(this.message) : error = null;

  const ChatBlockResult.failed(String this.error) : message = '';

  final String message;
  final String? error;
}

/// The block lives with the profile: the chat offers it only while that place is filled, and asks it through the place.
const String userBlockPlace = 'user.block';

/// What the server said to a report.
class ChatReportAnswer {
  const ChatReportAnswer.ok() : this._(ok: true);
  const ChatReportAnswer.alreadyReported() : this._(conflict: true);
  const ChatReportAnswer.failed(String this.error) : ok = false, conflict = false;
  const ChatReportAnswer._({this.ok = false, this.conflict = false}) : error = null;

  final bool ok;

  /// 409: this person was reported before (from anywhere).
  final bool conflict;
  final String? error;
}

enum ChatReportResult { sent, sentAndBlocked, alreadyReported, reportFailed, sentButBlockFailed }

/// The outcome and the sentence to show: the sentence names which of the two steps failed.
class ChatReportOutcome {
  const ChatReportOutcome(this.result, this.message);

  final ChatReportResult result;
  final String message;

  bool get isError => result == ChatReportResult.reportFailed || result == ChatReportResult.sentButBlockFailed;
}

/// "Report" from a conversation, like WhatsApp: one report, then (only when the person ticked it) a block.
class ChatReportFlow {
  const ChatReportFlow({this.sendReport = _sendReport, this.blockPeer = blockPeerAfterReport});

  final Future<ChatReportAnswer> Function(int chatRoomId, int userId) sendReport;
  final Future<ChatBlockResult> Function(String userId) blockPeer;

  /// The block lives with the profile: with no profile installed the box and the button are not offered.
  static bool get canOfferBlock => PlaceActions.available(userBlockPlace);

  Future<ChatReportOutcome> run({required int chatRoomId, required int userId, required bool alsoBlock}) async {
    final answer = await sendReport(chatRoomId, userId);
    if (answer.conflict) return ChatReportOutcome(ChatReportResult.alreadyReported, ChatStrings.reportAlreadyDone.tr());
    if (!answer.ok) {
      final why = answer.error ?? '';
      return ChatReportOutcome(
        ChatReportResult.reportFailed,
        why.isEmpty ? ChatStrings.reportFailed.tr() : '${ChatStrings.reportFailed.tr()}: $why',
      );
    }
    if (!alsoBlock || !canOfferBlock) return ChatReportOutcome(ChatReportResult.sent, ChatStrings.reportSent.tr());
    final blocked = await blockPeer('$userId');
    final error = blocked.error;
    if (error != null) {
      return ChatReportOutcome(ChatReportResult.sentButBlockFailed, '${ChatStrings.reportSentBlockFailed.tr()}: $error');
    }
    return ChatReportOutcome(ChatReportResult.sentAndBlocked, ChatStrings.reportSentAndBlocked.tr());
  }
}

/// The ONE place the chat blocks a person after a report: the call to the block of the profile (`user.block`, op `block`).
Future<ChatBlockResult> blockPeerAfterReport(String userId) async {
  final answer = await Places.call(userBlockPlace, {'op': 'block', 'userId': userId});
  if (answer == null) return ChatBlockResult.failed(ChatStrings.reportFailed.tr());
  if (answer['ok'] == true) return ChatBlockResult.done('${answer['message'] ?? ''}');
  return ChatBlockResult.failed('${answer['error'] ?? ChatStrings.reportFailed.tr()}');
}

/// The block question of a conversation, asked by the profile (it asks, blocks, toasts and closes the screen unless [leaveScreen] is false).
/// Nothing happens when the profile is not installed; the menus do not offer the item then.
Future<void> askToBlockPeer(BuildContext context, String userId, {bool leaveScreen = true}) async {
  await Places.call(userBlockPlace, {'op': 'confirm', 'context': context, 'userId': userId, 'leaveScreen': leaveScreen});
}

bool get canBlockPeer => PlaceActions.available(userBlockPlace);

/// The report window of a conversation: what is sent, the box "Block <name>" only while the profile is installed, then the report
/// and, when the box was ticked, the block. [flow] is a seam for tests.
Future<ChatReportOutcome?> showChatReportDialog(
  BuildContext context, {
  required int chatRoomId,
  required int userId,
  required String name,
  ChatReportFlow flow = const ChatReportFlow(),
}) async {
  final offerBlock = ChatReportFlow.canOfferBlock;
  var confirmed = false;
  var alsoBlock = false;
  if (offerBlock) {
    final choice = await AppCheckedConfirmDialog.show(
      context,
      title: ChatStrings.reportTitle.tr(),
      body: '${ChatStrings.reportExplain.tr()}\n${ChatStrings.reportAlsoBlockHint.tr()}',
      checkboxLabel: ChatStrings.reportAlsoBlock.tr(namedArgs: {'name': name}),
      confirmLabel: ChatStrings.reportTitle.tr(),
      danger: true,
    );
    confirmed = choice.confirmed;
    alsoBlock = choice.checked;
  } else {
    confirmed = await AppConfirmDialog.show(
      context,
      title: ChatStrings.reportTitle.tr(),
      body: ChatStrings.reportExplain.tr(),
      confirmLabel: ChatStrings.reportTitle.tr(),
      danger: true,
    );
  }
  if (!confirmed || !context.mounted) return null;
  final outcome = await flow.run(chatRoomId: chatRoomId, userId: userId, alsoBlock: alsoBlock);
  if (!context.mounted) return outcome;
  if (outcome.isError) {
    AppToast.error(context, outcome.message);
  } else {
    AppToast.success(context, outcome.message);
  }
  return outcome;
}

Future<ChatReportAnswer> _sendReport(int chatRoomId, int userId) async {
  final result = await execute<void>(() async {
    await di<DioFactory>().post(
      ChatsEndPoints.reportChat,
      data: {'target_type': 'user', 'target_id': userId, 'chat_room_id': chatRoomId},
    );
  });
  return result.fold(
    (e) => e is Conflict ? const ChatReportAnswer.alreadyReported() : ChatReportAnswer.failed(NetworkExceptions.getErrorMessage(e)),
    (_) => const ChatReportAnswer.ok(),
  );
}

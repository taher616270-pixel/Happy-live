import 'package:general/src/core/utils/methods.dart';

/// What the conversation screen offers for the person on the other side: a chat with myself has no friendship bar, no block and no report.
class ChatScreenRules {
  const ChatScreenRules._(this.withMyself);

  factory ChatScreenRules.forPeer(String peerUserId) => ChatScreenRules._(Methods.isMe(peerUserId));

  final bool withMyself;

  bool get showFriendshipBar => !withMyself;
  bool get showBlock => !withMyself;
  bool showReport({required bool reportAvailable}) => reportAvailable && !withMyself;
}

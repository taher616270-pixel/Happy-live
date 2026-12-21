/// Who may send a data frame whose `type` starts with `_`.
///
/// The `_` types (`_role_change`, `_chat_lock`, `_mode_change`, `_seat_update`, `_banned`, `_kicked`, `_force_mute`,
/// `_speaker_*`, ...) are the ENGINE's own messages: they change the role badges, lock the comments, resize the seats,
/// throw a user out of the room, mute him. Every participant holds `canPublishData`, so any of them can publish a frame with
/// one of these types on the room's data channel, and the kit used to act on it as if the server had sent it.
///
/// A frame is the server's when nobody can be named as its sender:
///  * the transport names no sender (the engine injected it, or it came through the REST `send-data` with the project's secret), and
///  * it carries no `_sender` stamp (the engine stamps `_sender` on a frame an END USER injects through the REST `send-data`
///    with his bearer: that frame is his, not the server's).
///
/// The one exception is `_cosmetic_update`: the participant who changed his avatar or frame publishes it himself. It counts only
/// as being about its sender (`identity` equals the sender), never about somebody else.
///
/// [allow] lets a kit accept one more reserved type from a participant it can name, judging the frame itself (the live kit: `_live_ended` from the host
/// it was given; the SDK: its room commands, when they name their own sender).
String? reservedFrameRefusal(
  Map<String, dynamic> data,
  String? transportSender, {
  bool Function(String type, String sender, Map<String, dynamic> data)? allow,
}) {
  final type = data['type'];
  if (type is! String || !type.startsWith('_')) return null;
  final stamp = data['_sender'];
  final sender = (transportSender != null && transportSender.isNotEmpty)
      ? transportSender
      : (stamp is String && stamp.isNotEmpty ? stamp : null);
  if (sender == null) return null;
  if (allow != null && allow(type, sender, data)) return null;
  if (type == '_cosmetic_update') {
    return data['identity'] == sender ? null : 'a cosmetic update of somebody else, sent by $sender';
  }
  return 'a $type frame sent by the participant $sender, not by the server';
}

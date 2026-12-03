import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/chats/common/share_wire.dart';
import 'package:general/src/features/chats/data/engine/message_editor.dart' show EditInFlight;
import 'package:general/src/features/chats/data/local/app_database.dart' show Message;
import 'package:general/src/features/chats/data/local/tables/chat_tables.dart';

/// The minutes an edit may wait, as the server says them: the panel sets one number for each kind of room and the sync of a room brings it
/// (`paginates.edit_window_minutes`; 0 means editing is off there). Until a room of that kind has been read the longest the panel allows
/// (a day) stands, and the server still refuses what is late.
abstract final class EditWindows {
  static final Map<RoomType, Duration> _byKind = <RoomType, Duration>{};

  static void learn(RoomType? kind, Object? minutes) {
    final value = minutes is num ? minutes.toInt() : int.tryParse('$minutes');
    if (kind != null && value != null && value >= 0) _byKind[kind] = Duration(minutes: value);
  }

  static Duration of(RoomType kind) => _byKind[kind] ?? MessageEditRule.longestWindow;

  static void resetForTest() => _byKind.clear();
}

/// Who is offered "Edit" on a message, the same for the one-to-one chat, the group and the channel: the writer, on a text message the server
/// has taken and nobody removed, inside the minutes the panel allows ([EditWindows]). A body that begins as a card of a registered kind is a card even when its shape is
/// broken: the server judges by that beginning (`ShareWire::looksLikeShare`) and refuses it as words, so the app does not offer "Edit" on it either.
abstract final class MessageEditRule {
  static const Duration longestWindow = Duration(hours: 24);

  static bool allowed(Message message, {required bool isMe, bool canPost = true, DateTime? now, RoomType kind = RoomType.dm}) {
    if (!isMe || !canPost) return false;
    if (message.kind != MessageKind.user || message.type != MessageContentType.text) return false;
    if (message.state == MessageState.pending || message.state == MessageState.failed) return false;
    if (message.deleteState != MessageDeleteState.none) return false;
    if (ShareWire.looksLikeShare(message.body)) return false;
    final sentAt = message.serverCreatedAt;
    if (sentAt == null) return false;
    return _young(DateTime.fromMillisecondsSinceEpoch(sentAt), now, kind);
  }

  /// The same question for a message of the one-to-one chat as the screen holds it (the wire type, the text, the ISO time the server gave).
  static bool allowedOnScreen({
    required bool isMine,
    required String? type,
    required String? body,
    required String? sentAtIso,
    DateTime? now,
    RoomType kind = RoomType.dm,
  }) {
    if (!isMine || type != 'text' || body == null || body.trim().isEmpty) return false;
    if (ShareWire.looksLikeShare(body)) return false;
    final sentAt = DateTime.tryParse(sentAtIso ?? '');
    return sentAt != null && _young(sentAt, now, kind);
  }

  static bool _young(DateTime sentAt, DateTime? now, RoomType kind) => (now ?? DateTime.now()).difference(sentAt) <= EditWindows.of(kind);
}

/// The sheet that changes the words of a message. [onSave] shows the change on the row and starts asking the server; the sheet closes at
/// once, and the row itself says it was done. [accepts] is asked first: when it says no (a banned word) the sheet stays open with the words.
/// When the server refuses, the sheet comes up again with the words the writer typed, next to the toast that tells why ([showAndRetry]).
class MessageEditSheet extends StatefulWidget {
  const MessageEditSheet({
    super.key,
    required this.text,
    required this.hint,
    required this.saveLabel,
    required this.onSave,
    this.accepts,
  });

  final String text;
  final String hint;
  final String saveLabel;
  final Future<void> Function(String text) onSave;
  final bool Function(String text)? accepts;

  static Future<void> show(
    BuildContext context, {
    required String title,
    required String hint,
    required String saveLabel,
    required String text,
    required Future<void> Function(String text) onSave,
    bool Function(String text)? accepts,
  }) {
    return showAppBottomSheet<void>(
      context,
      title: title,
      child: MessageEditSheet(text: text, hint: hint, saveLabel: saveLabel, onSave: onSave, accepts: accepts),
    );
  }

  /// [show] for an edit that [start]s an [EditInFlight]: the words are not lost when the server says no, the sheet opens again with them.
  static Future<void> showAndRetry(
    BuildContext context, {
    required String title,
    required String hint,
    required String saveLabel,
    required String text,
    required Future<EditInFlight?> Function(String text) start,
  }) {
    return show(
      context,
      title: title,
      hint: hint,
      saveLabel: saveLabel,
      text: text,
      onSave: (typed) async {
        final flight = await start(typed);
        if (flight == null) return;
        unawaited(flight.verdict.then((refusal) {
          if (refusal == null || !context.mounted) return;
          unawaited(showAndRetry(context, title: title, hint: hint, saveLabel: saveLabel, text: typed, start: start));
        }));
      },
    );
  }

  @override
  State<MessageEditSheet> createState() => _MessageEditSheetState();
}

class _MessageEditSheetState extends State<MessageEditSheet> {
  late final TextEditingController _controller = TextEditingController(text: widget.text);
  bool _saving = false;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final text = _controller.text.trim();
    if (text.isEmpty || _saving) return;
    if (text == widget.text.trim()) {
      Navigator.of(context).pop();
      return;
    }
    if (widget.accepts != null && !widget.accepts!(text)) return;
    setState(() => _saving = true);
    await widget.onSave(text);
    if (!mounted) return;
    Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(left: AppSpace.lg.w, right: AppSpace.lg.w, bottom: AppSpace.lg.h),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            decoration: BoxDecoration(
              color: AppRole.surface,
              borderRadius: BorderRadius.circular(AppRadius.lg.r),
              border: Border.all(color: AppRole.border),
            ),
            child: AppTextField.styled(
              widget.hint,
              key: const ValueKey('message_edit_field'),
              controller: _controller,
              minLines: 3,
              maxLines: 8,
              keyboardType: TextInputType.multiline,
              autofocus: true,
              border: InputBorder.none,
              enabledBorder: InputBorder.none,
              focusedBorder: InputBorder.none,
              textColor: AppRole.textPrimary,
              hintStyle: context.bodyMedium.colorExt(AppRole.textSecondary),
            ),
          ),
          AppSpace.md.hBox,
          AppButton(
            key: const ValueKey('message_edit_save'),
            label: widget.saveLabel,
            isLoading: _saving,
            onPressed: _save,
          ),
        ],
      ),
    );
  }
}

import 'package:flutter/material.dart';

import '../controller/chat_controller.dart';
import '../theme/utd_room_scope.dart';
import '../theme/utd_room_strings.dart';
import '../theme/utd_room_theme.dart';
import 'sheets/utd_sheet.dart';

/// The message composer (4.1.0): a themed sheet with a 44 dp field and a round send button. It stays open after a send (clear, keep typing);
/// it closes by dragging it down or tapping outside. The hint is `strings.messageHint`, the colors come from the room theme.
class UTDMessageInputSheet extends StatefulWidget {
  final UTDChatController controller;

  const UTDMessageInputSheet({super.key, required this.controller});

  static Future<void> show(BuildContext context, UTDChatController controller) {
    return showUTDRoomSheet<void>(
      context,
      // A Builder: the scope is re-established above the sheet body, so it is read from a context inside it.
      builder: (_) => Builder(builder: (inner) => UTDMessageInputSheet(controller: controller)),
    );
  }

  @override
  State<UTDMessageInputSheet> createState() => _UTDMessageInputSheetState();
}

class _UTDMessageInputSheetState extends State<UTDMessageInputSheet> {
  final _textController = TextEditingController();
  final _focusNode = FocusNode();

  @override
  void initState() {
    super.initState();
    _focusNode.requestFocus();
  }

  @override
  void dispose() {
    _textController.dispose();
    _focusNode.dispose();
    super.dispose();
  }

  void _send() {
    final text = _textController.text.trim();
    if (text.isEmpty) return;
    widget.controller.sendMessage(text);
    _textController.clear();
    // The sheet stays open and keeps the focus: the next line can be typed at once.
    _focusNode.requestFocus();
  }

  @override
  Widget build(BuildContext context) {
    final scope = UTDRoomScope.maybeOf(context);
    final t = scope?.theme ?? const UTDRoomTheme();
    final strings = scope?.strings ?? UTDRoomStrings.en();
    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 4, 12, 10),
        child: Row(
          children: [
            Expanded(
              child: SizedBox(
                height: 44,
                child: TextField(
                  key: const ValueKey('composer-field'),
                  controller: _textController,
                  focusNode: _focusNode,
                  style: TextStyle(color: t.onSurface, fontSize: 15),
                  cursorColor: t.primary,
                  decoration: InputDecoration(
                    hintText: strings.messageHint,
                    hintStyle: TextStyle(color: t.onSurfaceMuted),
                    filled: true,
                    fillColor: t.iconButtonBackground,
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16),
                    border: OutlineInputBorder(borderRadius: BorderRadius.circular(22), borderSide: BorderSide.none),
                  ),
                  textInputAction: TextInputAction.send,
                  onSubmitted: (_) => _send(),
                ),
              ),
            ),
            const SizedBox(width: 8),
            Semantics(
              button: true,
              label: strings.sendLabel,
              child: Tooltip(
                message: strings.sendLabel,
                child: InkResponse(
                  key: const ValueKey('composer-send'),
                  onTap: _send,
                  radius: 28,
                  child: Container(
                    width: 44,
                    height: 44,
                    decoration: BoxDecoration(shape: BoxShape.circle, color: t.primary),
                    child: Icon(Icons.send_rounded, color: t.onPrimary, size: 20),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

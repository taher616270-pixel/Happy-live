import 'package:flutter/material.dart';

import '../controller/pk_controller.dart';
import '../controller/utd_room_controller.dart';
import '../models/pk_battle_model.dart';
import '../models/room_config.dart';
import '../theme/utd_room_strings.dart';
import '../theme/utd_room_theme.dart';

/// Invisible widget that watches [UTDPkController.incomingInvite] and pops the
/// prebuilt accept/decline dialog for the invited host. Renders nothing itself.
///
/// Kept separate from the battle overlay so it can own a [BuildContext] for
/// `showDialog` and de-dupe (one dialog per invite id) without entangling the
/// overlay's paint path.
class UTDPkInviteListener extends StatefulWidget {
  final UTDRoomController controller;
  final UTDPkConfig config;
  final UTDRoomTheme theme;
  final UTDRoomStrings strings;

  const UTDPkInviteListener({
    super.key,
    required this.controller,
    required this.config,
    required this.theme,
    required this.strings,
  });

  @override
  State<UTDPkInviteListener> createState() => _UTDPkInviteListenerState();
}

class _UTDPkInviteListenerState extends State<UTDPkInviteListener> {
  /// Battle id of the invite whose dialog is currently open, so a re-emit of the
  /// same invite (e.g. duplicate data message) doesn't stack dialogs.
  String? _dialogFor;

  /// The open dialog's OWN route context. Withdrawing an invite must pop the
  /// dialog specifically — Navigator.of(context).pop() would pop whatever is
  /// topmost (a member-list sheet, the effects sheet…), closing the wrong UI.
  BuildContext? _dialogContext;

  UTDPkController? get _pk => widget.controller.pkController;

  @override
  void initState() {
    super.initState();
    _pk?.incomingInvite.addListener(_onInvite);
  }

  @override
  void dispose() {
    _pk?.incomingInvite.removeListener(_onInvite);
    super.dispose();
  }

  void _onInvite() {
    if (!widget.config.showIncomingInviteDialog) return;
    final inv = _pk?.incomingInvite.value;
    if (inv == null) {
      // Invite withdrawn/expired while the dialog was up — dismiss THE DIALOG
      // (by its own route context), never blind-pop the top route.
      final dialogCtx = _dialogContext;
      if (dialogCtx != null && dialogCtx.mounted) {
        Navigator.of(dialogCtx).pop();
      }
      _dialogFor = null;
      return;
    }
    if (inv.battleId == _dialogFor) return;
    _dialogFor = inv.battleId;
    WidgetsBinding.instance.addPostFrameCallback((_) => _showDialog(inv));
  }

  Future<void> _showDialog(UTDPkBattle inv) async {
    if (!mounted) return;
    final accepted = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (ctx) {
        _dialogContext = ctx;
        return _InviteDialog(
          inviterName: inv.hostAName,
          theme: widget.theme,
          strings: widget.strings,
        );
      },
    );
    _dialogContext = null;
    _dialogFor = null;
    // The invite may have been withdrawn/answered elsewhere while open.
    if (_pk?.incomingInvite.value?.battleId != inv.battleId) return;
    if (accepted == true) {
      try {
        await _pk?.acceptInvite();
      } catch (e) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text(widget.strings.actionFailed)),
          );
        }
      }
    } else {
      await _pk?.rejectInvite();
    }
  }

  @override
  Widget build(BuildContext context) => const SizedBox.shrink();
}

class _InviteDialog extends StatelessWidget {
  final String inviterName;
  final UTDRoomTheme theme;
  final UTDRoomStrings strings;

  const _InviteDialog({
    required this.inviterName,
    required this.theme,
    required this.strings,
  });

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      backgroundColor: theme.sheetBackground,
      title: Row(
        children: [
          Icon(Icons.sports_kabaddi, color: theme.primary, size: 22),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              strings.pkInviteTitle,
              style: TextStyle(color: theme.onSurface, fontSize: 17),
            ),
          ),
        ],
      ),
      content: Text(
        // Without a name the line is just the sentence — never a bare
        // identity. It used to read "48 invited you to a PK battle".
        inviterName.trim().isEmpty
            ? strings.pkInvitedYou
            : '$inviterName ${strings.pkInvitedYou}',
        style: TextStyle(color: theme.onSurface.withValues(alpha: 0.85)),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(false),
          child: Text(
            strings.pkDecline,
            style: TextStyle(color: theme.danger),
          ),
        ),
        ElevatedButton(
          onPressed: () => Navigator.of(context).pop(true),
          style: ElevatedButton.styleFrom(
            backgroundColor: theme.primary,
            foregroundColor: Colors.white,
          ),
          child: Text(strings.pkAccept),
        ),
      ],
    );
  }
}

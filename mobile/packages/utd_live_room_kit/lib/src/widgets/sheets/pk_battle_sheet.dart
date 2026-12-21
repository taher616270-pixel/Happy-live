import 'dart:async';

import 'package:flutter/material.dart';

import '../../controller/pk_controller.dart';
import '../../controller/utd_room_controller.dart';
import '../../models/pk_battle_model.dart';
import '../../theme/utd_room_scope.dart';
import '../../theme/utd_room_strings.dart';
import '../../theme/utd_room_theme.dart';
import 'utd_sheet.dart';

/// The running battle, and the way out of it: both hosts, the time left, and
/// — for the two hosts only — an End button.
///
/// It exists because the End control cannot live on a controls bar the kit does
/// not own. An app that supplies its own bar (most of them do) got no End
/// control at all when it moved there, and the host was left inside a battle
/// with no way to finish it. This is what their own PK button opens:
///
/// ```dart
/// UTDPkBattleSheet.show(context, controller: controller);
/// ```
///
/// Safe to open at any time: with no battle running it shows nothing and
/// closes itself, so the same button can be wired unconditionally.
class UTDPkBattleSheet {
  static Future<void> show(
    BuildContext context, {
    required UTDRoomController controller,
  }) {
    return showUTDRoomSheet<void>(
      context,
      builder: (_) => _PkBattleSheet(controller: controller),
    );
  }
}

class _PkBattleSheet extends StatefulWidget {
  final UTDRoomController controller;

  const _PkBattleSheet({required this.controller});

  @override
  State<_PkBattleSheet> createState() => _PkBattleSheetState();
}

class _PkBattleSheetState extends State<_PkBattleSheet> {
  Timer? _ticker;
  bool _ending = false;

  UTDPkController? get _pk => widget.controller.pkController;

  @override
  void initState() {
    super.initState();
    _pk?.battle.addListener(_onChanged);
    // The remaining time is the reason a host opens this; it has to move.
    _ticker = Timer.periodic(const Duration(seconds: 1), (_) {
      if (mounted) setState(() {});
    });
  }

  @override
  void dispose() {
    _pk?.battle.removeListener(_onChanged);
    _ticker?.cancel();
    super.dispose();
  }

  void _onChanged() {
    if (!mounted) return;
    // The battle can end from the other side, or on its own clock, while this
    // is open. Close rather than leave a dead End button on screen.
    final b = _pk?.battle.value;
    if (b == null || b.status != UTDPkStatus.active) {
      Navigator.of(context).maybePop();
      return;
    }
    setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final scope = UTDRoomScope.maybeOf(context);
    final theme = scope?.theme ?? const UTDRoomTheme();
    final strings = scope?.strings ?? UTDRoomStrings.en();
    final b = _pk?.battle.value;

    if (b == null || b.status != UTDPkStatus.active) {
      return const SizedBox(height: 1);
    }

    final local = widget.controller.localIdentity ?? '';
    final amHost = b.isHost(local);
    final remaining = b.remainingSeconds() ?? 0;

    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              strings.pkInvite,
              style: TextStyle(
                color: theme.onSurface,
                fontSize: 15,
                fontWeight: FontWeight.w600,
              ),
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(
                  child: _host(theme, b.hostAName, b.hostAAvatar, b.scoreA,
                      const Color(0xFF4C6FFF)),
                ),
                // The clock, between the two of them.
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.timer_outlined,
                          size: 16, color: theme.onSurface.withValues(alpha: 0.7)),
                      const SizedBox(height: 2),
                      Text(
                        _fmt(remaining),
                        style: TextStyle(
                          color: theme.onSurface,
                          fontSize: 16,
                          fontWeight: FontWeight.bold,
                          fontFeatures: const [FontFeature.tabularFigures()],
                        ),
                      ),
                    ],
                  ),
                ),
                Expanded(
                  child: _host(theme, b.hostBName, b.hostBAvatar, b.scoreB,
                      const Color(0xFFFF4C6F)),
                ),
              ],
            ),
            if (amHost) ...[
              const SizedBox(height: 18),
              SizedBox(
                width: double.infinity,
                child: ElevatedButton.icon(
                  onPressed: _ending ? null : _end,
                  icon: const Icon(Icons.flag, size: 18),
                  label: Text(strings.pkEnd),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: theme.danger,
                    foregroundColor: Colors.white,
                    padding: const EdgeInsets.symmetric(vertical: 12),
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Future<void> _end() async {
    // One tap only: a second End on a battle the first one already finished
    // comes back as an error the host did nothing to deserve.
    setState(() => _ending = true);
    final navigator = Navigator.of(context);
    try {
      await _pk?.endBattle();
    } finally {
      if (mounted) navigator.maybePop();
    }
  }

  Widget _host(
    UTDRoomTheme theme,
    String name,
    String? avatar,
    int score,
    Color accent,
  ) {
    return Column(
      children: [
        CircleAvatar(
          radius: 28,
          backgroundColor: theme.surface,
          backgroundImage: (avatar != null && avatar.isNotEmpty)
              ? NetworkImage(avatar)
              : null,
          // A dead avatar URL must not throw out of an image stream mid-battle.
          onBackgroundImageError:
              (avatar != null && avatar.isNotEmpty) ? (_, __) {} : null,
          child: (avatar == null || avatar.isEmpty)
              // Never a letter taken from an identity: an unknown name is
              // empty, and a digit here reads as a score.
              ? (name.trim().isEmpty
                  ? Icon(Icons.person, color: theme.onSurface, size: 24)
                  : Text(
                      name.trim().characters.first.toUpperCase(),
                      style: TextStyle(
                        color: theme.onSurface,
                        fontSize: 20,
                        fontWeight: FontWeight.bold,
                      ),
                    ))
              : null,
        ),
        const SizedBox(height: 6),
        Text(
          name,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          textAlign: TextAlign.center,
          style: TextStyle(color: theme.onSurface, fontSize: 12),
        ),
        const SizedBox(height: 2),
        Text(
          '$score',
          style: TextStyle(
            color: accent,
            fontSize: 16,
            fontWeight: FontWeight.bold,
          ),
        ),
      ],
    );
  }

  static String _fmt(int seconds) {
    final m = (seconds ~/ 60).toString().padLeft(2, '0');
    final s = (seconds % 60).toString().padLeft(2, '0');
    return '$m:$s';
  }
}

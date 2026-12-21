import 'dart:async';

import 'package:flutter/material.dart';

import '../theme/utd_room_theme.dart';

/// The default speaker-invitation dialog (used when the app sets no `onInvitationUI`): returns `true` if the user
/// accepted, `false` if they declined or the engine's deadline in `expires_at` passed first.
/// [theme] is the room theme the colors come from (the room passes its own; without one the default dark theme is used).
Future<bool> showUTDSpeakerInvitationDialog(BuildContext ctx, Map<String, dynamic> data, {UTDRoomTheme? theme}) async {
  final t = theme ?? const UTDRoomTheme();
  final inviterIdentity = data['inviter_identity'] as String?;
  final seatIndex = (data['seat_index'] as num?)?.toInt();
  final seatDisplay = seatIndex != null ? '${seatIndex + 1}' : '?';

  final completer = Completer<bool>();

  // The engine stamps the deadline it will enforce. Close the dialog when it
  // passes: an expired invitation cannot be accepted (410), so leaving the
  // buttons up only invites a tap that fails. Treated as a decline so the
  // caller takes the same "not seated" path as an explicit refusal.
  Timer? expiryTimer;
  final expiresAt = DateTime.tryParse(data['expires_at'] as String? ?? '');
  void closeOnExpiry(BuildContext dialogCtx) {
    if (expiresAt == null) return;
    final remaining = expiresAt.difference(DateTime.now().toUtc());
    if (remaining <= Duration.zero) return;
    expiryTimer = Timer(remaining, () {
      if (completer.isCompleted) return;
      if (Navigator.of(dialogCtx).canPop()) Navigator.of(dialogCtx).pop();
      if (!completer.isCompleted) completer.complete(false);
    });
  }

  showDialog(
    context: ctx,
    barrierDismissible: false,
    builder: (dialogCtx) {
      closeOnExpiry(dialogCtx);
      return AlertDialog(
        backgroundColor: t.sheetBackground,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
        title: Row(
          children: [
            Icon(Icons.mic, color: t.primary, size: 24),
            const SizedBox(width: 8),
            Text('Speaker Invitation', style: TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: t.onSurface)),
          ],
        ),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              'Admin ${inviterIdentity ?? ''} invited you to sit on seat #$seatDisplay',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 15, color: t.onSurface),
            ),
            const SizedBox(height: 8),
            Text(
              'المشرف ${inviterIdentity ?? ''} دعاك للجلوس على الكرسي رقم $seatDisplay',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 14, color: t.onSurfaceMuted),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () {
              Navigator.of(dialogCtx).pop();
              if (!completer.isCompleted) completer.complete(false);
            },
            child: Text('Decline', style: TextStyle(color: t.dangerOnSurface)),
          ),
          ElevatedButton(
            onPressed: () {
              Navigator.of(dialogCtx).pop();
              if (!completer.isCompleted) completer.complete(true);
            },
            style: ElevatedButton.styleFrom(backgroundColor: t.primary, foregroundColor: t.onPrimary),
            child: const Text('Accept'),
          ),
        ],
      );
    },
  ).then((_) {
    expiryTimer?.cancel();
    if (!completer.isCompleted) completer.complete(false);
  });

  return completer.future;
}

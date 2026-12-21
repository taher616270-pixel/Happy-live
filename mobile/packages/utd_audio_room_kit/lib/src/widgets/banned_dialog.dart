import 'package:flutter/material.dart';

import '../models/ban_model.dart';
import '../theme/utd_room_theme.dart';

/// Shows the package's built-in "you have been banned" dialog.
///
/// Self-contained (hardcoded EN + AR text) so the package has no dependency on
/// the host app's localization. Resolves when the user dismisses it.
/// [theme] is the room theme the colors come from (the room passes its own; without one the default dark theme is used).
Future<void> showUTDBannedDialog(BuildContext context, UTDBanNotice notice, {UTDRoomTheme? theme}) {
  // A single-active-session takeover is NOT a ban — show a distinct title, icon
  // and accent so the user understands their account moved to another device.
  final isKick = notice.source == UTDBanSource.signedInElsewhere;
  // A kick by the host is not a ban either: it says so, with the neutral accent.
  final isRemoved = notice.isRemovedByHost;
  // The service of the project is suspended: nobody is to blame, and the cause is never shown.
  final isSuspended = notice.isServiceSuspended;
  final t = theme ?? const UTDRoomTheme();
  final neutral = isKick || isRemoved || isSuspended;
  final accent = neutral ? t.primary : t.danger;
  final accentInk = neutral ? t.onPrimary : t.onDanger;
  final titleEn = isSuspended
      ? 'Service temporarily suspended'
      : isKick
          ? 'Signed in on another device'
          : isRemoved
              ? 'Removed from the room'
              : 'You have been banned';
  final titleAr = isSuspended
      ? 'الخدمة متوقفة مؤقتًا'
      : isKick
          ? 'تم تسجيل الدخول من جهاز آخر'
          : isRemoved
              ? 'تمت إزالتك من الغرفة'
              : 'لقد تم حظرك';
  final icon = isSuspended
      ? Icons.pause_circle_outline
      : isKick
          ? Icons.devices_other
          : isRemoved
              ? Icons.exit_to_app
              : Icons.block;

  return showDialog<void>(
    context: context,
    barrierDismissible: true,
    builder: (dialogCtx) {
      return AlertDialog(
        backgroundColor: t.sheetBackground,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
        ),
        title: Row(
          children: [
            Icon(icon, color: accent, size: 24),
            const SizedBox(width: 8),
            Expanded(
              child: Text(
                titleEn,
                style: TextStyle(
                    fontSize: 18, fontWeight: FontWeight.bold, color: t.onSurface),
              ),
            ),
          ],
        ),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              titleAr,
              style:
                  TextStyle(fontSize: 15, fontWeight: FontWeight.bold, color: t.onSurface),
            ),
            const SizedBox(height: 12),
            ..._buildBody(notice, t),
          ],
        ),
        actions: [
          ElevatedButton(
            onPressed: () => Navigator.of(dialogCtx).pop(),
            style: ElevatedButton.styleFrom(
              backgroundColor: accent,
              foregroundColor: accentInk,
            ),
            child: const Text('OK'),
          ),
        ],
      );
    },
  );
}

List<Widget> _buildBody(UTDBanNotice notice, UTDRoomTheme t) {
  // The service is suspended: one neutral line, no cause.
  if (notice.isServiceSuspended) {
    return [
      Text('The service is suspended for now. Please try again later.', style: TextStyle(fontSize: 14)),
      SizedBox(height: 4),
      Text(
        'الخدمة متوقفة حاليًا. حاول مرة أخرى لاحقًا.',
        style: TextStyle(fontSize: 13, color: t.onSurfaceMuted),
      ),
    ];
  }

  // Single-active-session takeover — the account is now active on another device.
  if (notice.source == UTDBanSource.signedInElsewhere) {
    return [
      Text(
        'Your account is now active on another device.',
        style: TextStyle(fontSize: 14),
      ),
      SizedBox(height: 4),
      Text(
        'تم تسجيل دخول حسابك من جهاز آخر.',
        style: TextStyle(fontSize: 13, color: t.onSurfaceMuted),
      ),
    ];
  }

  // Disconnect fallback — reason/expiry unknown.
  if (notice.source == UTDBanSource.disconnect) {
    return [
      Text('You have been removed by the host.', style: TextStyle(fontSize: 14)),
      SizedBox(height: 4),
      Text(
        'تمت إزالتك بواسطة المضيف.',
        style: TextStyle(fontSize: 13, color: t.onSurfaceMuted),
      ),
    ];
  }

  // Re-entry blocked by a 403 — the token error carries no reason or expiry, so
  // show a neutral message rather than incorrectly claiming the ban is permanent.
  if (notice.source == UTDBanSource.tokenForbidden) {
    return [
      Text('You are banned from this room.', style: TextStyle(fontSize: 14)),
      SizedBox(height: 4),
      Text(
        'أنت محظور من هذه الغرفة.',
        style: TextStyle(fontSize: 13, color: t.onSurfaceMuted),
      ),
    ];
  }

  final widgets = <Widget>[];

  final reason = notice.reason;
  if (reason != null && reason.trim().isNotEmpty) {
    widgets.add(Text('Reason: $reason', style: TextStyle(fontSize: 14, color: t.onSurface)));
    widgets.add(const SizedBox(height: 2));
    widgets.add(Text(
      'السبب: $reason',
      style: TextStyle(fontSize: 13, color: t.onSurfaceMuted),
    ));
    widgets.add(const SizedBox(height: 8));
  }

  if (notice.isPermanent) {
    widgets.add(const Text('This ban is permanent.',
        style: TextStyle(fontSize: 14)));
    widgets.add(const SizedBox(height: 2));
    widgets.add(Text(
      'هذا الحظر دائم.',
      style: TextStyle(fontSize: 13, color: t.onSurfaceMuted),
    ));
  } else {
    final until = _formatDateTime(notice.expiresAt!.toLocal());
    widgets.add(Text('Banned until $until.', style: TextStyle(fontSize: 14, color: t.onSurface)));
    widgets.add(const SizedBox(height: 2));
    widgets.add(Text(
      'محظور حتى $until.',
      style: TextStyle(fontSize: 13, color: t.onSurfaceMuted),
    ));
  }

  return widgets;
}

String _formatDateTime(DateTime dt) {
  String two(int v) => v.toString().padLeft(2, '0');
  return '${dt.year}-${two(dt.month)}-${two(dt.day)} ${two(dt.hour)}:${two(dt.minute)}';
}

import 'package:flutter/material.dart';

import '../controller/utd_room_controller.dart';
import '../models/participant_model.dart';
import '../theme/utd_room_scope.dart';
import '../theme/utd_room_theme.dart';
import 'default_avatar.dart';
import 'sheets/member_list_sheet.dart';
import 'sheets/utd_sheet.dart';

/// The header of the default room page, shown when the host app does not supply its own `config.headerWidget` (4.1.0).
///
/// Start: a capsule with the room picture (or its initial), the room name and `ID: <roomId>`. End: a capsule with the number of people (it
/// opens the member list: read-only for a listener, with the moderation actions for a host or admin), the minimize button and the exit
/// button, which opens a sheet with "Minimize the room" and "Leave the room". Every button is 48 x 48 to touch, has a tooltip and a label
/// for screen readers; all ink comes from the room theme, and the whole row mirrors in right-to-left.
class UTDDefaultRoomHeader extends StatelessWidget {
  final UTDRoomController controller;

  /// When false the minimize button (and the sheet row) is hidden. Mirrors `UTDAudioRoomConfig.enableMinimize`.
  final bool enableMinimize;

  /// The room key, shown as `ID: <roomId>` and used as the name when [roomTitle] is empty.
  final String roomId;

  /// The name shown in the capsule.
  final String? roomTitle;

  /// The room picture; without it the capsule shows the first letter of the name.
  final String? roomAvatarUrl;

  const UTDDefaultRoomHeader({
    super.key,
    required this.controller,
    this.enableMinimize = true,
    this.roomId = '',
    this.roomTitle,
    this.roomAvatarUrl,
  });

  static void _minimize(BuildContext context, UTDRoomController controller) {
    // No-ops internally until the room is connected.
    controller.minimize.startMinimize(context);
  }

  /// Leaves the room and hands control back to the host app: leave, pop to the first route, then the host's `onClose` (which only tears
  /// down state and does not navigate, so the route is popped here).
  static Future<void> exitRoom(BuildContext context, UTDRoomController controller) async {
    final onClose = controller.minimize.config?.onClose;
    final popUntil = UTDRoomScope.maybeOf(context)?.exitPopUntil ?? (Route<dynamic> route) => route.isFirst;
    await controller.leave();
    if (!context.mounted) return;
    Navigator.of(context).popUntil(popUntil);
    onClose?.call();
  }

  /// The exit sheet: "Minimize the room" and "Leave the room", in the room theme. Also what the system back button opens.
  static Future<void> showExitSheet(BuildContext context, UTDRoomController controller, {required bool enableMinimize}) {
    return showUTDRoomSheet<void>(
      context,
      // A Builder: the scope is re-established ABOVE the sheet body, so it is read from a context inside it.
      builder: (outer) => Builder(builder: (sheetContext) {
        final scope = UTDRoomScope.of(sheetContext);
        final t = scope.theme;
        final strings = scope.strings;
        Widget row(Key key, IconData icon, Color ink, String label, VoidCallback onTap) => InkWell(
              key: key,
              onTap: onTap,
              child: SizedBox(
                height: 56,
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 20),
                  child: Row(
                    children: [
                      Icon(icon, color: ink, size: 24),
                      const SizedBox(width: 16),
                      Expanded(child: Text(label, style: TextStyle(color: ink, fontSize: 16, fontWeight: FontWeight.w500))),
                    ],
                  ),
                ),
              ),
            );
        return Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 4, 20, 8),
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: Text(strings.leaveRoomTitle, style: TextStyle(color: t.onSurfaceMuted, fontSize: 13, fontWeight: FontWeight.w600)),
              ),
            ),
            if (enableMinimize)
              row(const ValueKey('exit-sheet-minimize'), Icons.picture_in_picture_alt_rounded, t.onSurface, strings.minimizeRoom, () {
                Navigator.of(sheetContext).pop();
                // The room-level context, not the sheet one, so startMinimize pops the room route rather than the sheet.
                _minimize(context, controller);
              }),
            row(const ValueKey('exit-sheet-leave'), Icons.power_settings_new_rounded, t.dangerOnSurface, strings.exitRoom, () {
              Navigator.of(sheetContext).pop();
              exitRoom(context, controller);
            }),
            const SizedBox(height: 8),
          ],
        );
      }),
    );
  }

  @override
  Widget build(BuildContext context) {
    final scope = UTDRoomScope.of(context);
    final t = scope.theme;
    final strings = scope.strings;
    final title = (roomTitle != null && roomTitle!.trim().isNotEmpty) ? roomTitle!.trim() : roomId;

    BoxDecoration capsule(double radius) => BoxDecoration(
          color: t.scrim,
          borderRadius: BorderRadius.circular(radius),
          border: t.brightness == Brightness.light ? Border.all(color: t.outline, width: 1) : null,
        );

    final circle = BoxDecoration(
      color: t.scrim,
      shape: BoxShape.circle,
      border: t.brightness == Brightness.light ? Border.all(color: t.outline, width: 1) : null,
    );

    return SafeArea(
      bottom: false,
      child: SizedBox(
        height: 56,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12),
          child: Row(
            children: [
              // Takes ALL the room the buttons leave (a Flexible next to a Spacer got half of it, and the name was cut with room to spare); the
              // capsule sits at the start and is as wide as its text, at most 190.
              Expanded(
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Semantics(
                  container: true,
                  label: '$title, ${strings.roomIdLabel}: $roomId',
                  child: ExcludeSemantics(
                    child: Container(
                      key: const ValueKey('room-capsule'),
                      height: 40,
                      constraints: const BoxConstraints(maxWidth: 190),
                      padding: const EdgeInsetsDirectional.only(start: 4, end: 12),
                      decoration: capsule(20),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          UTDDefaultAvatar(url: roomAvatarUrl, name: title, fallbackId: roomId, size: 32, theme: t),
                          const SizedBox(width: 8),
                          Flexible(
                            child: Column(
                              mainAxisAlignment: MainAxisAlignment.center,
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: t.onSurface, fontSize: 14, fontWeight: FontWeight.w600, height: 1.15)),
                                // The ID is a key, not prose: always left to right.
                                Directionality(
                                  textDirection: TextDirection.ltr,
                                  child: Text('${strings.roomIdLabel}: $roomId', maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: t.onSurfaceMuted, fontSize: 11, height: 1.1)),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
                ),
              ),
              const SizedBox(width: 8),
              _MembersCapsule(controller: controller, decoration: capsule(16)),
              const SizedBox(width: 8),
              if (enableMinimize) ...[
                _RoundButton(
                  key: const ValueKey('header-minimize'),
                  icon: Icons.picture_in_picture_alt_rounded,
                  tooltip: strings.minimizeRoom,
                  decoration: circle,
                  onTap: () => _minimize(context, controller),
                ),
                const SizedBox(width: 8),
              ],
              _RoundButton(
                key: const ValueKey('header-exit'),
                icon: Icons.power_settings_new_rounded,
                tooltip: strings.exitRoom,
                decoration: circle,
                onTap: () => showExitSheet(context, controller, enableMinimize: enableMinimize),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// How many people are in the room; tapping it opens the member list.
class _MembersCapsule extends StatelessWidget {
  final UTDRoomController controller;
  final BoxDecoration decoration;

  const _MembersCapsule({required this.controller, required this.decoration});

  @override
  Widget build(BuildContext context) {
    final scope = UTDRoomScope.of(context);
    final t = scope.theme;
    return StreamBuilder<List<UTDParticipant>>(
      stream: controller.participantsStream,
      initialData: controller.participants,
      builder: (context, snap) {
        final n = (snap.data ?? const <UTDParticipant>[]).length;
        return Semantics(
          button: true,
          label: scope.strings.membersCount(n),
          child: Tooltip(
            message: scope.strings.memberList,
            child: InkResponse(
              key: const ValueKey('header-members'),
              onTap: () => UTDMemberListSheet.show(context, controller: controller),
              radius: 28,
              child: ConstrainedBox(
                constraints: const BoxConstraints(minHeight: 48, minWidth: 48),
                child: Center(
                  child: Container(
                    height: 32,
                    padding: const EdgeInsets.symmetric(horizontal: 10),
                    decoration: decoration,
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Icon(Icons.people_alt_rounded, size: 16, color: t.onSurface),
                        const SizedBox(width: 4),
                        Text('$n', style: TextStyle(color: t.onSurface, fontSize: 13, fontWeight: FontWeight.w600)),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}

/// A 36 dp round button inside a 48 dp touch area.
class _RoundButton extends StatelessWidget {
  final IconData icon;
  final String tooltip;
  final BoxDecoration decoration;
  final VoidCallback onTap;

  const _RoundButton({super.key, required this.icon, required this.tooltip, required this.decoration, required this.onTap});

  @override
  Widget build(BuildContext context) {
    final t = UTDRoomScope.of(context).theme;
    return Semantics(
      button: true,
      label: tooltip,
      child: Tooltip(
        message: tooltip,
        child: InkResponse(
          onTap: onTap,
          radius: 28,
          child: SizedBox(
            width: 48,
            height: 48,
            child: Center(
              child: Container(
                width: 36,
                height: 36,
                decoration: decoration,
                child: Icon(icon, color: t.onSurface, size: 20),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

// Kept for API compatibility with apps that referenced the theme type through this library.
typedef UTDDefaultRoomHeaderTheme = UTDRoomTheme;

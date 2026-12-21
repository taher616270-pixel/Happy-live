import 'package:flutter/widgets.dart';

import '../controller/music_controller.dart';
import '../controller/utd_room_controller.dart';
import '../models/room_action.dart';
import '../models/slots.dart';
import 'utd_room_strings.dart';
import 'utd_room_theme.dart';

/// Carries the room's [theme], [strings], [controller] and a few config flags
/// down to the package's built-in default widgets via the element tree.
///
/// NOTE: modal bottom sheets / dialogs are pushed as **separate routes** that do
/// not inherit this scope. Each `.show()` helper for a default sheet captures
/// `UTDRoomScope.of(context)` BEFORE showing and re-wraps the sheet body in a
/// fresh [UTDRoomScope] so nested default UI can still read theme/strings.
class UTDRoomScope extends InheritedWidget {
  final UTDRoomTheme theme;
  final UTDRoomStrings strings;
  final UTDRoomController controller;

  /// Whether occupant names are rendered under default seats.
  final bool showSeatNames;

  /// Seat index reserved for the host (used for "step down" wording and the
  /// host auto-seat fallback).
  final int hostSeatIndex;

  /// The room owner's identity (owner-only actions like promote/demote gate on
  /// this).
  final String roomOwnerId;

  /// The app's slot builders (member rows read them).
  final UTDRoomSlots slots;

  /// Whether the default controls bar shows the music-mode button.
  final bool showMusicModeButton;

  /// The app's entries of the member menu (`UTDAudioRoomConfig.memberMenuItems`).
  final List<UTDRoomAction> Function(UTDMemberData member)? memberMenuItems;

  /// Where leaving goes back to (`UTDAudioRoomConfig.exitPopUntil`); null: the first route.
  final bool Function(Route<dynamic> route)? exitPopUntil;
  /// The app's music file chooser (`UTDAudioRoomConfig.musicFilePicker`); null: no music player.
  final Future<String?> Function()? musicFilePicker;

  /// The app's own music sheet (`UTDAudioRoomConfig.musicSheetBuilder`); null: the kit's sheet.
  final Widget Function(BuildContext context, UTDMusicController music)? musicSheetBuilder;

  const UTDRoomScope({
    super.key,
    required this.theme,
    required this.strings,
    required this.controller,
    required this.showSeatNames,
    required this.hostSeatIndex,
    required this.roomOwnerId,
    this.slots = const UTDRoomSlots(),
    this.showMusicModeButton = false,
    this.memberMenuItems,
    this.exitPopUntil,
    this.musicFilePicker,
    this.musicSheetBuilder,
    required super.child,
  });

  static UTDRoomScope? maybeOf(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<UTDRoomScope>();

  static UTDRoomScope of(BuildContext context) {
    final scope = maybeOf(context);
    assert(scope != null, 'No UTDRoomScope found in context');
    return scope!;
  }

  @override
  bool updateShouldNotify(UTDRoomScope oldWidget) =>
      theme != oldWidget.theme ||
      strings != oldWidget.strings ||
      controller != oldWidget.controller ||
      showSeatNames != oldWidget.showSeatNames ||
      hostSeatIndex != oldWidget.hostSeatIndex ||
      roomOwnerId != oldWidget.roomOwnerId ||
      slots != oldWidget.slots ||
      showMusicModeButton != oldWidget.showMusicModeButton ||
      memberMenuItems != oldWidget.memberMenuItems ||
      exitPopUntil != oldWidget.exitPopUntil ||
      musicFilePicker != oldWidget.musicFilePicker ||
      musicSheetBuilder != oldWidget.musicSheetBuilder;
}

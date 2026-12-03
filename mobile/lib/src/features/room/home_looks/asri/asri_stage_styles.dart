import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';
import 'package:general/src/features/room/room_stage_looks.dart';

/// The Asri room (ROOMS.md item 2: the shape of the reference SoulChill, the colours of the Asri palette): icons with no backgrounds and big bubbles for the comments.
///
/// The top bar: the picture, name and ID of the room in a capsule of the stronger see-through fill with a 1 dp line in the palette's accent, and the share and exit buttons as white line icons with NO circle behind them.
const RoomTopBarStyle asriTopBarStyle = RoomTopBarStyle(capsuleFill: _sceneFillStrong, capsuleBorder: _accent, circleFill: null, circleSize: 44);

/// The comments: each line in a bubble of the see-through fill with 12 dp corners, at most 75% of the screen wide, the name of the sender and a system line in the accent of the palette.
const RoomCommentsStyle asriCommentsStyle = RoomCommentsStyle(tabsFill: _sceneFill, tabUnderline: _accent, lineFill: _sceneFill, lineRadius: 12, systemInk: _accent, nameInk: _accent, maxWidthFactor: 0.75);

/// The bottom bar: the writing field a capsule of 156 by 36 dp with a line of white at half strength and no fill, its hint in the muted white; the bar 52 dp tall.
const RoomBottomBarStyle asriBottomBarStyle = RoomBottomBarStyle(fieldBorder: _fieldLine, fieldInk: _inkMuted);

/// A see-through layer over the background of the room (the cover scrim of the roles, the same the other looks use).
Color _sceneFill() => AppRole.shadow(0.28);

Color _sceneFillStrong() => AppRole.shadow(0.45);

/// The accent of the Asri palette in the look in force, held readable on the see-through bubbles by the palette's own test.
Color _accent() => paletteHomeColors().accent;

Color _fieldLine() => AppRole.onCover.withValues(alpha: 0.5);

Color _inkMuted() => AppRole.onCover.withValues(alpha: 0.7);

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';
import 'package:general/src/features/room/room_stage_looks.dart';

/// The Naqi room (ROOMS.md item 3: the shape of the reference Yalla, the colours of the Naqi palette): no capsule on top, a gift button that stands out, boxes for the comments.
///
/// The top bar: no capsule (the picture, name and ID straight on the room) and the share and exit buttons as white line icons with NO circle behind them.
const RoomTopBarStyle naqiTopBarStyle = RoomTopBarStyle(capsuleFill: null, circleFill: null, circleSize: 44);

/// The comments: each line in a box of the stronger see-through fill with 8 dp corners, at most 260 dp wide (the screen's 67% on a phone of 390), a system line and the name in the accent of the palette.
const RoomCommentsStyle naqiCommentsStyle = RoomCommentsStyle(tabsFill: _sceneFillStrong, tabUnderline: _accent, lineFill: _sceneFillStrong, lineRadius: 8, systemInk: _accent, maxWidthFactor: 0.67);

/// The bottom bar: 56 dp tall, the writing field short (124 by 36 dp) on the stronger see-through fill with no line, and the gift button on a circle of 48 dp in the accent of the palette that rises 6 dp over the top of the bar.
const RoomBottomBarStyle naqiBottomBarStyle = RoomBottomBarStyle(fieldFill: _sceneFillStrong, fieldInk: _inkMuted, barHeight: 56, fieldWidth: 124, giftFill: _accent);

Color _sceneFillStrong() => AppRole.shadow(0.45);

/// The accent of the Naqi palette in the look in force, held readable on the see-through boxes by the palette's own test.
Color _accent() => paletteHomeColors().accent;

Color _inkMuted() => AppRole.onCover.withValues(alpha: 0.7);

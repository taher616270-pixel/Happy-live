import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';
import 'package:general/src/features/room/room_stage_looks.dart';

/// The Zujaji room (ROOMS.md item 3b: glass surfaces of our own, no reference app, the colours of the Zujaji palette): everything is a floating capsule of glass.
///
/// The glass (smoked, so the white writing on it reads on any room background, 4.5:1 or more, with or without the blur): the scrim at 70%, a 1 dp line of white at 28% and a blur of 14 of what is behind it (the blur goes off on a phone that cannot keep up, see RoomGlassBlur; the fill and the line stay).
const RoomGlass zujajiGlass = RoomGlass(fill: _glassFill, border: _glassLine);

/// The top bar: the picture, name and ID of the room in a capsule of glass, and the share and exit buttons as white line icons with no circle.
const RoomTopBarStyle zujajiTopBarStyle = RoomTopBarStyle(capsuleFill: null, capsuleGlass: zujajiGlass, circleFill: null, circleSize: 44);

/// The comments: each line a bubble of glass with 16 dp corners, at most 250 dp on a phone of 390 (64% of the screen); the sender's name and a system line in white (the accent is for the actions).
const RoomCommentsStyle zujajiCommentsStyle = RoomCommentsStyle(tabsFill: _glassFill, tabUnderline: _accent, lineFill: _glassFill, lineBorder: _glassLine, lineRadius: 16, systemInk: _ink, maxWidthFactor: 0.64);

/// The bottom bar: one floating capsule of glass 56 dp tall with 12 dp round it, the writing field a capsule of 40 dp on black at 25%, and the gift button on a plate of 44 dp in the accent of the palette.
const RoomBottomBarStyle zujajiBottomBarStyle = RoomBottomBarStyle(barGlass: zujajiGlass, barHeight: 56, fieldFill: _fieldFill, fieldInk: _inkMuted, fieldHeight: 40, giftFill: _accent, giftSize: 44, giftLift: 0);

Color _glassFill() => AppRole.shadow(roomTextScrim);

Color _glassLine() => AppRole.onCover.withValues(alpha: 0.28);

Color _fieldFill() => AppRole.shadow(0.25);

Color _ink() => AppRole.onCover;

Color _inkMuted() => AppRole.onCover.withValues(alpha: 0.7);

/// The accent of the Zujaji palette in the look in force (its blue, or the lighter one in the dark look).
Color _accent() => paletteHomeColors().accent;

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';
import 'package:general/src/features/room/room_stage_looks.dart';

/// The Mico room (mico-kit SPEC 1.4: what is measured in the real MICO's room; the colours of the Mico palette): every surface over the scene is dark and see-through (35%, as measured) and its ink white. White on 35% over a light room is not readable by itself,
/// so the writing and the icons carry a dark halo ([micoInkHalo]); the surface stays see-through.
///
/// The top bar: the picture, name and ID of the room in a dark see-through capsule, and the share and exit buttons on dark see-through circles of 44 dp (the close button always shows).
const RoomTopBarStyle micoTopBarStyle = RoomTopBarStyle(capsuleFill: _scrim, circleFill: _scrim, circleSize: 44, inkHalo: micoInkHalo, compact: true, exitsDirectly: true, ink: _white);

/// The comments: each line in a dark see-through box with 14 dp corners; a system line in white.
const RoomCommentsStyle micoCommentsStyle = RoomCommentsStyle(tabsFill: _scrim, tabUnderline: _ink, lineFill: _scrim, lineRadius: 14, systemInk: _ink, inkHalo: micoInkHalo);

/// The bottom bar: 56 dp tall, and the gift button on a plate of 41 dp in the accent of the Mico palette (its violet; the real one runs blue to violet to pink), sitting in the bar.
const RoomBottomBarStyle micoBottomBarStyle = RoomBottomBarStyle(compact: true, fieldFill: _scrim, fieldInk: _inkMuted, barHeight: 56, giftFill: _accent, giftSize: 41, giftLift: 0);

/// What the real MICO measures: black at 35% over the scene.
const double micoScrimShare = 0.35;

/// The halo of the writing and the icons: a tight dark shadow at 90% and a wide one at 60% (the scrim role), so the ink stays at 4.5:1 or more against what is right behind each glyph on the whitest room.
List<Shadow> micoInkHalo() => [Shadow(blurRadius: 2, color: AppRole.shadow(0.9)), Shadow(blurRadius: 6, color: AppRole.shadow(0.6))];

Color _scrim() => AppRole.shadow(micoScrimShare);

Color _white() => AppRole.onCover;

Color _ink() => AppRole.onCover;

Color _inkMuted() => AppRole.onCover.withValues(alpha: 0.7);

Color _accent() => paletteHomeColors().accent;

import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';
import 'package:general/src/features/room/room_stage_looks.dart';

/// The Naddy Star theme's top bar: the room's picture, name and ID in a dark see-through capsule, and the share and exit buttons on dark see-through circles (the cover scrim of the roles over the room's background, the same
/// the other cards use, so the white ink holds on any background).
const RoomTopBarStyle nuoTopBarStyle = RoomTopBarStyle(capsuleFill: _scrim, circleFill: _scrim);

/// The Naddy Star comments: the tabs on a dark see-through strip with the gold bar of the palette under the lit one, the lines in dark see-through boxes of 8 dp corners, and the ink of a system line the gold of the palette (the
/// accent the Naddy Star palette holds at 4.5:1 on its dark surfaces).
const RoomCommentsStyle nuoCommentsStyle = RoomCommentsStyle(tabsFill: _scrim, tabUnderline: _gold, lineFill: _scrim, lineRadius: 8, systemInk: _gold);

Color _scrim() => AppRole.shadow(0.35);

Color _gold() => paletteHomeColors().accent;

import 'package:flutter/widgets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/ui/app_quiet_disc.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The empty state of a rooms list: the microphone-in-a-house of the design on the kit's quiet disc (108), a title that names what is empty,
/// and a quiet line. An empty list is not an error, so nothing here says "try again".
class RoomsEmptyState extends StatelessWidget {
  const RoomsEmptyState({super.key, required this.title, required this.message, this.iconSize});

  final String title;
  final String message;

  /// null: the proportion the kit gives its own disc icon (46 on 96).
  final double? iconSize;

  static const double diameter = 108;

  @override
  Widget build(BuildContext context) {
    final double glyph = iconSize ?? diameter * AppQuietDisc.iconSize / AppQuietDisc.defaultDiameter;
    return AppEmptyState(
      art: AppQuietDisc.child(
        SvgPicture.asset(
          RoomAssets.emptyRooms,
          width: glyph,
          height: glyph,
          colorFilter: ColorFilter.mode(AppRole.textSecondary, BlendMode.srcIn),
        ),
        diameter: diameter,
      ),
      title: title,
      message: message,
    );
  }
}

import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/theme_images.dart';
import 'package:general/src/core/index.dart';

/// The point the theme says what the rooms home does with the picture that comes with it (`voice_rooms.header_image`): `none` (the default: its colours and gradient), `header` (the picture over the
/// header) or `background` (behind the whole page). The slot of the picture in the theme answer is [roomsHeaderImageSlot], one for the light look and one for the dark.
const String roomsHeaderImagePoint = 'voice_rooms.header_image';
const String roomsHeaderImageSlot = 'header_image';
const String roomsHeaderImageHeader = 'header';
const String roomsHeaderImageBackground = 'background';

/// The two looks the theme can pick besides `none` (the default); the layer reads them by their id.
void registerRoomHeaderImageLooks() {
  lookRegistry
    ..register(const LookRegistration<bool>(point: roomsHeaderImagePoint, look: roomsHeaderImageHeader, value: true))
    ..register(const LookRegistration<bool>(point: roomsHeaderImagePoint, look: roomsHeaderImageBackground, value: true));
}

/// Whether the theme brings a picture that [ThemeImageLayer] draws now (the look asks for one and the theme has it for the look in force): a look with a picture of its own as a stand-in shows it only
/// when this is false.
bool themeImageDrawn() {
  final mode = Look.idOf(roomsHeaderImagePoint);
  return (mode == roomsHeaderImageHeader || mode == roomsHeaderImageBackground) &&
      ThemeImages.urlFor(roomsHeaderImageSlot, ColorManager.palette.isDark ? Brightness.dark : Brightness.light) != null;
}

/// Draws the picture of the theme under what the home draws (it sits between the backdrop of the look and the page, so the header and the tabs are over it). With the mode `none`, a theme with no picture
/// for the look in force, or no theme, it draws nothing: the home keeps its colours and gradient exactly as they are.
class ThemeImageLayer extends StatelessWidget {
  const ThemeImageLayer({super.key, required this.child});

  final Widget child;

  /// The picture over the header is this many screen widths tall (plus the status bar), the same height the named looks give their header wash.
  static const double headerInWidths = 0.62;

  @override
  Widget build(BuildContext context) => ListenableBuilder(
        listenable: Listenable.merge([Look.changes, ThemeImages.changes, ConstantsManager.colorsNotifier]),
        builder: (context, _) {
          final mode = Look.idOf(roomsHeaderImagePoint);
          final url = ThemeImages.urlFor(roomsHeaderImageSlot, ColorManager.palette.isDark ? Brightness.dark : Brightness.light);
          if (!themeImageDrawn() || url == null) return child;
          final picture = ImageViewWidget(url: url, boxFit: BoxFit.cover);
          return Stack(
            fit: StackFit.expand,
            children: [
              if (mode == roomsHeaderImageBackground)
                Positioned.fill(key: const ValueKey('theme_image_background'), child: picture)
              else
                PositionedDirectional(
                  key: const ValueKey('theme_image_header'),
                  top: 0,
                  start: 0,
                  end: 0,
                  height: MediaQuery.sizeOf(context).width * headerInWidths + MediaQuery.paddingOf(context).top,
                  child: picture,
                ),
              child,
            ],
          );
        },
      );
}

import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/ui/theme_header.dart';
import 'package:general/src/features/room/home_looks/mico/mico_band.dart';
import 'package:general/src/features/room/home_looks/mico/mico_palette.dart';

/// The mico page backdrop: the app's [ThemeHeader] behind the top of the page (the file of the panel, else the theme's, else its colours), melting into the page
/// colour, over a page of that colour. The header is the app's one: this folder paints no band of its own.
class MicoBackdrop extends StatelessWidget {
  const MicoBackdrop({super.key, required this.child, this.solidUntil});

  final Widget child;

  /// How far down (logical pixels) the header file shows whole before it fades into the page, for a page whose header is taller than the home's strip;
  /// null is the home's own header. The fade after it is [MicoBand.pageFadeInWidths] of the screen width.
  final double? solidUntil;

  @override
  Widget build(BuildContext context) {
    final page = ColorManager.background;
    return ColoredBox(
      key: const ValueKey('mico_page'),
      color: page,
      child: Stack(
        children: [
          PositionedDirectional(
            top: 0,
            start: 0,
            end: 0,
            child: solidUntil == null
                ? const ThemeHeader()
                : ThemeHeader(height: solidUntil! + MediaQuery.sizeOf(context).width * MicoBand.pageFadeInWidths, solidUntil: solidUntil!),
          ),
          child,
        ],
      ),
    );
  }
}

/// The place the "me" page of the mico look reads the header from: `builder` draws it (args `height`, `page`), `ink` and `halo` are what a word or an icon
/// laid on it wears. Registered by the rooms with the mico look of the home; a client without them draws no header there.
const String micoBandPlace = 'mico.band';

void registerMicoBandPlace() {
  Places.register(
    micoBandPlace,
    PlaceEntry(
      id: 'mico',
      feature: 'voice_rooms',
      data: {
        'builder': (BuildContext context, Map<String, Object?> args) => ThemeHeader(height: (args['height'] as num).toDouble(), fadeTo: args['page'] as Color),
        'ink': MicoPalette.onBand,
        'heightInWidths': MicoBand.heightInWidths,
        'halo': MicoBand.shadows,
      },
    ),
  );
}

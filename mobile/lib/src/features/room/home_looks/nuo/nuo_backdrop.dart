import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/theme_images.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/shared/theme_image_layer.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';
import 'package:general/src/features/room/room_assets.dart';

/// What the Nuo home (Naddy Star) sits on: the page colour of the palette, and over its top the header: in the light look Naddy Star's own picture (the arch, ornament and lanterns of their
/// sign-in background, a crop until they send the home's own), melting into the page along the palette's wash; in the dark look only the wash. The scaffold above paints nothing.
class NuoBackdrop extends StatelessWidget {
  const NuoBackdrop({super.key, required this.child});

  final Widget child;

  /// The header is this many screen widths tall (the crop is 750 by 440), plus the status bar.
  static const double washInWidths = 0.62;

  @override
  Widget build(BuildContext context) => ListenableBuilder(
        listenable: Listenable.merge([Look.changes, ThemeImages.changes, ConstantsManager.colorsNotifier]),
        builder: (context, _) => _page(context),
      );

  Widget _page(BuildContext context) {
    final c = paletteHomeColors();
    final wash = MediaQuery.sizeOf(context).width * washInWidths + MediaQuery.paddingOf(context).top;
    final light = !ColorManager.palette.isDark;
    return ColoredBox(
      color: c.page,
      child: Stack(
        children: [
          PositionedDirectional(
            key: const ValueKey('nuo_header'),
            top: 0,
            start: 0,
            end: 0,
            height: wash,
            child: Stack(
              fit: StackFit.expand,
              children: [
                DecoratedBox(decoration: BoxDecoration(color: c.headerTop)),
                // the crop of Naddy Star's background is the stand-in: it shows only while the theme has no picture of its own for this look (two pictures on top of each other otherwise)
                if (light && !themeImageDrawn())
                  Image.asset(RoomAssets.naddyHeaderCrop, key: const ValueKey('nuo_header_image'), fit: BoxFit.cover, alignment: Alignment.topCenter, errorBuilder: (_, __, ___) => const SizedBox.shrink()),
                DecoratedBox(
                  key: const ValueKey('nuo_wash'),
                  decoration: BoxDecoration(
                    gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [c.headerTop.withValues(alpha: 0), c.headerEnd.withValues(alpha: 0.55), c.page], stops: const [0.3, 0.72, 1]),
                  ),
                ),
              ],
            ),
          ),
          child,
        ],
      ),
    );
  }
}

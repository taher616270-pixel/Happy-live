import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/theme_images.dart';
import 'package:general/src/core/base/theme_navbar_arts.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/ui/theme_header.dart' show ThemeHeaderSource;

/// The file a bottom bar is drawn on, `cover`: the one the panel uploaded for the theme ("Bottom bar file"), else the one the theme brought, else nothing (the bar keeps its colour).
/// Any motion is inside the file; it holds on its first frame while the tab is not shown or the device asks for less motion.
abstract final class ThemeNavbarFile {
  const ThemeNavbarFile._();

  /// The slot of the panel's bottom bar file in [ThemeImages].
  static const String slot = 'navbar_image';

  /// Where the file comes from right now; [ThemeHeaderSource.gradient] says there is none.
  static ThemeHeaderSource sourceNow(Brightness brightness) {
    final url = ThemeImages.urlFor(slot, brightness);
    if (url != null) return ThemeHeaderSource.uploaded(url);
    final art = ThemeNavbarArts.of(Look.idOf(themesPalettePoint));
    if (art != null) return ThemeHeaderSource.bundled(art.asset);
    return const ThemeHeaderSource.gradient();
  }

  /// The file filling its parent (put it in a `Positioned.fill`).
  static Widget layer(BuildContext context, ThemeHeaderSource source) {
    final moving = TickerMode.valuesOf(context).enabled && !MediaQuery.disableAnimationsOf(context);
    return IgnorePointer(
      child: RepaintBoundary(
        child: LayoutBuilder(
          builder: (context, box) => TickerMode(
            enabled: moving,
            // laid out left to right whatever the language: its motion is a picture, not text
            child: Directionality(
              textDirection: TextDirection.ltr,
              child: AnimatedAsset.auto(
                key: ValueKey('theme_navbar_file_${source.value}'),
                url: source.isUploaded ? source.value : null,
                assetPath: source.isUploaded ? null : source.value,
                width: box.maxWidth,
                height: box.maxHeight,
                fit: BoxFit.cover,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

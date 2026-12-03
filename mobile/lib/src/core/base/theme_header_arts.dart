import 'dart:ui' show Color;

/// The header file a theme brings with it: the path of an app asset (Lottie, animated WebP or a picture; the kind is read from the extension, and a page that holds
/// still shows its first frame).
///
/// An SVG is NOT a supported asset here: nothing in the base draws one without a player registered for it (the file is read as a picture and an `.svg` draws nothing), so a theme
/// brings Lottie, an animated WebP or a still picture (png, jpg, webp).
class ThemeHeaderArt {
  const ThemeHeaderArt(this.asset, {this.ink, this.idle});

  final String asset;

  /// The ink that reads on THIS picture (a title, an icon, a tab that is lit) and the quieter one (a tab that is not): null leaves them to the palette of the theme.
  /// A picture much darker or lighter than the palette's own header colours says them here.
  final Color? ink;
  final Color? idle;
}

/// The header file each theme look brings, by look id (the value chosen at `themes.palette`). The base only keeps them: the theme that owns the file registers it,
/// and `ThemeHeader` draws it when the panel uploaded none. Nothing here names a theme.
abstract final class ThemeHeaderArts {
  const ThemeHeaderArts._();

  static final Map<String, ThemeHeaderArt> _byLook = {};

  static void register(String look, ThemeHeaderArt art) => _byLook[look] = art;

  static ThemeHeaderArt? of(String? look) => look == null ? null : _byLook[look];

  static void clear() => _byLook.clear();
}

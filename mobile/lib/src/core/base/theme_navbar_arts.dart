/// The bottom bar file a theme brings with it: the path of an app asset (Lottie, animated WebP or a picture; the kind is read from the extension). Drawn behind the bottom bar, `cover`,
/// to the bottom edge of the screen, when the panel uploaded none for the theme.
class ThemeNavbarArt {
  const ThemeNavbarArt(this.asset);

  final String asset;
}

/// The bottom bar file each theme look brings, by look id (the value chosen at `themes.palette`), the same way [ThemeHeaderArts] keeps the header files. The base only keeps them:
/// the theme that owns the file registers it. Nothing here names a theme.
abstract final class ThemeNavbarArts {
  const ThemeNavbarArts._();

  static final Map<String, ThemeNavbarArt> _byLook = {};

  static void register(String look, ThemeNavbarArt art) => _byLook[look] = art;

  static ThemeNavbarArt? of(String? look) => look == null ? null : _byLook[look];

  static void clear() => _byLook.clear();
}

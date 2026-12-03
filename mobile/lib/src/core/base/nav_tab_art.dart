/// The pictures of a tab that a theme brings (the lit one, and the idle one when the theme has it: without it the idle tab draws the icon every bar draws), by the id of the tab.
class NavTabArt {
  const NavTabArt({required this.active, this.inactive});

  final String active;
  final String? inactive;
}

/// The tab pictures each theme look brings, by look id and tab id. The base only keeps them: the theme that owns the pictures registers them, and the bar of that look
/// draws them for the tabs they name (a tab with none draws the icon every bar draws). Nothing here names a tab or a theme.
abstract final class NavTabArts {
  const NavTabArts._();

  static final Map<String, Map<String, NavTabArt>> _byLook = {};

  static void register(String look, Map<String, NavTabArt> art) => _byLook[look] = art;

  static Map<String, NavTabArt> of(String look) => _byLook[look] ?? const {};

  static void clear() => _byLook.clear();
}

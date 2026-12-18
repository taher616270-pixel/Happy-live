/// What the viewer switched off for the screens they watch: the full-screen effects and the announcement banner. The feature that
/// keeps those settings registers how to read them; with none registered both are on, which is what a viewer with no settings gets.
abstract final class ViewerEffects {
  const ViewerEffects._();

  static bool Function()? _showEffects;
  static bool Function()? _showAnnouncement;

  /// Registering again (a container rebuild runs the modules again) replaces it.
  static void provide({required bool Function() showEffects, required bool Function() showAnnouncement}) {
    _showEffects = showEffects;
    _showAnnouncement = showAnnouncement;
  }

  static void clear() {
    _showEffects = null;
    _showAnnouncement = null;
  }

  static bool showEffects() => _showEffects?.call() ?? true;

  static bool showAnnouncement() => _showAnnouncement?.call() ?? true;
}

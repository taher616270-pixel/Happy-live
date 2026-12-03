/// Which tabs the bottom bar DRAWS right now, after the shell look has hidden and added its own (the registry `navTabs` knows only what features registered, not what a look
/// hides). For a feature whose page is also reached by a tab of the bar, so it can leave its duplicate out of the home's strip while the bar really has it. The shell
/// that draws the bar provides the answer ([provide]) and takes it back when it is gone ([clear]); with nobody providing, no tab is shown, so nothing is ever taken out of the
/// strip on a guess (a duplicate is the worst that can happen, never a page lost from both places).
abstract final class NavBarNow {
  const NavBarNow._();

  static Set<String> Function() _ids = () => const {};

  /// The shell gives the ids of the tabs its bar draws now (read each time, so a look that hides or adds a tab is followed).
  static void provide(Set<String> Function() ids) => _ids = ids;

  /// The shell is gone (a logout, a test): back to nothing shown. With [only] (the function the shell gave) it takes back its own answer and no other: a shell that goes after another
  /// came up leaves the new one's answer alone.
  static void clear([Set<String> Function()? only]) {
    if (only != null && !identical(_ids, only)) return;
    _ids = () => const {};
  }

  /// Whether the bar draws the tab [id] now.
  static bool shows(String id) => _ids().contains(id);
}

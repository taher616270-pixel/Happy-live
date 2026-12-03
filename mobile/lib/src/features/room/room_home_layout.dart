/// How the room lists are laid out on the home tabs.
abstract final class RoomHomeLayout {
  /// How many rooms the middle banner sits after, on every home tab.
  ///
  /// It used to follow a "top rooms" block that differed per theme — four in
  /// the default shell, all of them in zujaji, and in asri the banner was
  /// simply placed above both grids. On top of that the grid before it rendered
  /// only once the rooms request had LOADED while the banner did not, so during
  /// every load the banner led the page. One number, one rule, all themes.
  static const int middleAfter = 6;
}

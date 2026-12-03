import 'package:general/src/core/base/slots.dart';

/// What the home screens ask instead of reading the panel flags: a tab is there when its
/// feature registered it, the server left the feature open and the panel switch is on.
abstract final class HomeTabs {
  /// No tab at all: the home is the search entry and an empty state.
  static bool get none => !homeTabs.visible().any((e) => homeTabShown(e.id));
}

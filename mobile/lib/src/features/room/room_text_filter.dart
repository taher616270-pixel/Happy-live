import 'package:general/src/core/base/typed_text_check.dart';

/// The room's name, its announcement and what is typed for a room go through the word filter before they are sent. The filter is a place
/// (`word_filter.check`, data `allows`: it tells the user which word stopped the text), so the room asks it by key: with no filter filling the
/// place every text is allowed.
abstract final class RoomTextFilter {
  const RoomTextFilter._();

  static const String place = TypedTextCheck.place;

  /// False as soon as one of [texts] is refused (the filter has told the user why, in words that fit [field]); an empty text is not asked.
  /// The room's name and its announcement are `name`. The question itself is [TypedTextCheck.allows] (one way to ask it for every feature).
  static bool allowsAll(Iterable<String?> texts, {String field = 'name'}) {
    for (final text in texts) {
      if (text == null || text.trim().isEmpty) continue;
      if (!TypedTextCheck.allows(text, field: field)) return false;
    }
    return true;
  }
}

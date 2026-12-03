import 'package:general/src/core/base/places.dart';

/// The one question a feature asks before it sends what a person typed for others to read (a reel, a moment, a comment, a name):
/// may this text go? The word filter answers through this place, and tells the person which word stopped it; without it installed
/// every text may go. The server checks the same fields and has the last word.
abstract final class TypedTextCheck {
  const TypedTextCheck._();

  /// The place the word filter fills: data `allowsIn` is a `bool Function(String text, {String field})` (the refusal wording fits the field),
  /// data `allows` is the same question for the general text, `bool Function(String text)`.
  static const String place = 'word_filter.check';

  /// [field] says what the text is for: `message`, `name`, `comment`, `reel`, `moment`, or `text` (general, the default). A filter that only
  /// answers `allows` is asked that; with no filter installed the text may go.
  static bool allows(String text, {String field = 'text'}) {
    final withField = Places.read<bool Function(String, {String field})>(place, 'allowsIn');
    if (withField != null) return withField(text, field: field);
    return Places.read<bool Function(String)>(place, 'allows')?.call(text) ?? true;
  }
}

import 'package:general/src/components/word_filter/word_filter_strings.dart';
import 'package:general/src/core/index.dart';

/// The word filter of the base: the list of forbidden words the server gives
/// (every language at once), matched as whole words, and the one check every
/// screen that sends typed text asks before it sends.
///
/// A text with a forbidden word is never sent: [allows] answers false and tells
/// the user why. The server runs the same check, so a client that has not
/// loaded the list yet (or an old one) is still refused there with code
/// [serverRejectionCode].
class WordFilter {
  WordFilter._();

  /// What the server answers with (HTTP 422) when a text holds a forbidden word.
  static const String serverRejectionCode = 'word_filter.banned_word';

  static RegExp? _pattern;

  /// True while a list is loaded.
  static bool get isLoaded => _pattern != null;

  /// Replaces the list. Entries are literal words (never patterns); an empty
  /// list means nothing is forbidden. Longer entries are tried first so a
  /// phrase wins over a word inside it. A word is matched whole, except one
  /// written in Chinese or Japanese characters: those scripts put no space
  /// between words, so it is found anywhere in the text (as the server does).
  static void load(Iterable<String> words) {
    final entries = words
        .map((w) => _fold(w).trim())
        .where((w) => w.isNotEmpty)
        .toSet()
        .toList()
      ..sort((a, b) => b.length.compareTo(a.length));
    final whole = [for (final e in entries) if (!_unspaced.hasMatch(e)) RegExp.escape(e)];
    final inside = [for (final e in entries) if (_unspaced.hasMatch(e)) RegExp.escape(e)];
    final parts = [
      if (whole.isNotEmpty) r'(?<![\p{L}\p{N}])(?:' + whole.join('|') + r')(?![\p{L}\p{N}])',
      if (inside.isNotEmpty) '(?:${inside.join('|')})',
    ];
    _pattern = parts.isEmpty ? null : RegExp(parts.join('|'), caseSensitive: false, unicode: true);
  }

  /// A word in a script that puts no space between words.
  static final RegExp _unspaced = RegExp(r'[\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}]', unicode: true);

  static void clear() => _pattern = null;

  /// What the match reads instead of what was typed: fullwidth forms
  /// (U+FF01..U+FF5E) turned into their ASCII letters, the zero-width
  /// characters (ZWSP, ZWNJ, ZWJ, BOM) taken out, and lowercase. Spaces,
  /// dots and repeated letters stay as they are: the match is the whole word.
  /// The server folds the full NFKC and has the last word (422).
  static String _fold(String text) {
    final out = StringBuffer();
    for (final unit in text.codeUnits) {
      if (unit == 0x200B || unit == 0x200C || unit == 0x200D || unit == 0xFEFF) continue;
      out.writeCharCode(unit >= 0xFF01 && unit <= 0xFF5E ? unit - 0xFEE0 : unit);
    }
    return out.toString().toLowerCase();
  }

  /// The first forbidden word in [text], folded as [_fold] does, or null.
  static String? firstBanned(String text) =>
      _pattern?.firstMatch(_fold(text))?.group(0);

  /// True when [text] may be sent. When it may not, the user is told which word
  /// stopped it, in words that fit [field]: `message` (a typed message), `name`,
  /// `comment`, `reel`, `moment`, or anything else for the general text.
  static bool allows(String text, {String field = 'text'}) {
    final word = firstBanned(text);
    if (word == null) return true;
    AppToast.error(navKey.currentContext, refusalFor(field).tr(namedArgs: {'word': word}));
    return false;
  }

  /// The refusal text (a translation key) for [field].
  static String refusalFor(String field) => switch (field) {
        'message' => WordFilterStrings.messageHasForbiddenWord,
        'name' => WordFilterStrings.nameHasForbiddenWord,
        'comment' => WordFilterStrings.commentHasForbiddenWord,
        'reel' => WordFilterStrings.reelHasForbiddenWord,
        'moment' => WordFilterStrings.momentHasForbiddenWord,
        _ => WordFilterStrings.textHasForbiddenWord,
      };

  /// True when [failure] is the server refusing a text for a forbidden word
  /// (its own message already says so, in the user's language).
  static bool isServerRejection(NetworkExceptions failure) =>
      failure is UnprocessableEntity &&
      failure.server?.code == serverRejectionCode;
}

import 'package:general/src/core/index.dart';

/// Left-to-right runs inside right-to-left text. A number followed by a Latin unit ("5 MB"), a file type ("PNG") or a signed figure ("+12%") that
/// comes after Arabic words takes the direction of the Arabic and shows turned round ("MB 5"). Wrapping the run in an isolate keeps it as typed.
abstract final class AppBidi {
  static const String lri = '\u2066';
  static const String pdi = '\u2069';

  static final RegExp _run = RegExp(r'[A-Za-z0-9][A-Za-z0-9.,%+/_-]*(?: [A-Za-z0-9][A-Za-z0-9.,%+/_-]*)*');
  static final RegExp _arabic = RegExp(r'[\u0600-\u06FF]');

  /// [text] with every Latin / number run isolated left to right.
  static String isolateLtr(String text) => text.replaceAllMapped(_run, (m) => '$lri${m[0]}$pdi');

  /// [isolateLtr] under a right-to-left [Directionality]; [text] as it is otherwise.
  static String forContext(BuildContext context, String text) => Directionality.of(context) == TextDirection.rtl ? isolateLtr(text) : text;

  static bool hasArabic(String text) => _arabic.hasMatch(text);
}

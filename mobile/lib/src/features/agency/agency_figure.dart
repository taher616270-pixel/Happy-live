import 'package:general/src/core/index.dart';

/// A diamond figure of the host report. The server ships some of them already shortened ("4.2K", or the language's own word for a
/// million), and those are shown as they came; a number goes through [AppNum.adaptive] (in full below 100K, short from it, cut: an
/// achieved figure never reads more than it is).
String agencyFigure(Object? value) {
  final text = value?.toString().trim() ?? '';
  if (text.isNotEmpty && AppNum.toInt64OrNull(text) == null) return text;
  return AppNum.adaptive(value, floor: true);
}

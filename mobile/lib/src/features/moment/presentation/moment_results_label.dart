import 'package:general/src/core/index.dart';
import 'package:general/src/features/moment/moment_strings.dart';

/// The searched word in quotation marks, as one first-strong isolate (U+2068 ... U+2069): an English word inside an Arabic line keeps its own
/// direction and the marks stay at its two sides, the opening one first in its own direction, instead of turning around it.
String momentQuoted(String query) => '⁨“$query”⁩';

/// "3 results for “word”" in the reader's language. English has one shape for every number but one; Arabic has four (one: "نتيجة واحدة",
/// two: "نتيجتان", 3 to 10: "نتائج", 11 and more: "نتيجة"), so it picks its own key, as [momentRelativeTime] does.
String momentResultsLabel(int count, String query, {required String locale}) {
  final args = {'count': '$count', 'query': momentQuoted(query)};
  if (count == 1) return MomentStrings.searchResultsOne.tr(namedArgs: args);
  if (locale == 'ar') {
    if (count == 2) return MomentStrings.searchResultsTwo.tr(namedArgs: args);
    if (count > 10) return MomentStrings.searchResultsMany.tr(namedArgs: args);
  }
  return MomentStrings.searchResultsCount.tr(namedArgs: args);
}

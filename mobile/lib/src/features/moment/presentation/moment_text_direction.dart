/// A moment's text keeps its own direction: an English post in an Arabic screen (or the reverse) is drawn left to right (right to left) with its
/// full stop at the end of the line, not at the start. The text is wrapped in a first-strong isolate (U+2068 ... U+2069), so the direction is
/// the one of its first letter and nothing around it changes.
String isolateByFirstStrong(String text) => text.isEmpty ? text : '\u2068$text\u2069';

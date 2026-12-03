/// Tells the join timeline, which measures a screen opening, that a picture of the shared image widget is ready to draw, and
/// whether it came off the phone's disk or had to be downloaded first. It lives in the base because the widget does, and
/// the widget may not know the measuring side. Nothing listens in a normal run, so a call is one null check.
abstract final class ImageDrawProbe {
  const ImageDrawProbe._();

  /// Set by the measuring side while an entry is in progress; null otherwise.
  static void Function({required bool fromNetwork})? listener;

  /// A picture is ready: [fromNetwork] is true when it was downloaded for this draw, false when the file was already on disk.
  static void ready({required bool fromNetwork}) => listener?.call(fromNetwork: fromNetwork);
}

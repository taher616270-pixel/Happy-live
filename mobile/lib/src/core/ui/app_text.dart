import 'package:general/src/core/index.dart';

/// The text ladder of the kit: a screen picks a step, it never writes a size. Colours come from [AppRole]; pass
/// [color] only for text that sits on a picture (white on a cover).
abstract final class AppText {
  /// 18 / w700: a screen or a card heading.
  /// The smallest text the kit draws, in kit units. No kit widget goes under it (a guard test reads the sources).
  static const double minSize = 12;

  /// The sizes of [preview] and [heading], for a const style that cannot call them.
  static const double previewSize = 13;
  static const double headingSize = 18;

  static TextStyle heading(BuildContext context, {Color? color}) =>
      context.bodyMedium.size(headingSize).w700.colorExt(color ?? AppRole.textPrimary);

  /// 16 / w600: the name or title of a row.
  static TextStyle title(BuildContext context, {Color? color}) =>
      context.bodyMedium.size(16).w600.colorExt(color ?? AppRole.textPrimary);

  /// 15 / w500: running text.
  static TextStyle body(BuildContext context, {Color? color}) =>
      context.bodyMedium.size(15).w500.colorExt(color ?? AppRole.textPrimary);

  /// 12 / w400: the second line of a row, a hint.
  static TextStyle caption(BuildContext context, {Color? color}) =>
      context.bodyMedium.size(12).w400.colorExt(color ?? AppRole.textSecondary);

  /// 13 / w400: the preview line of a list row (the last message, a description); the time beside it is [caption].
  static TextStyle preview(BuildContext context, {Color? color}) =>
      context.bodyMedium.size(previewSize).w400.colorExt(color ?? AppRole.textSecondary);

  /// 11 / w500: a badge or a chip label.
  static TextStyle micro(BuildContext context, {Color? color}) =>
      context.bodyMedium.size(minSize).w500.colorExt(color ?? AppRole.textSecondary);
}

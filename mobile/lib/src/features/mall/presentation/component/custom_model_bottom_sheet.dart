import 'package:general/src/core/index.dart';

/// A full or part-height sheet over the page, its body on the sheet colour with rounded top corners ([radius] 0 = square).
Future<dynamic> customModalBottomSheet(
  BuildContext context, {
  bool isDismissible = true,
  double? height,
  double? radius,
  required Widget child,
}) {
  final corner = radius ?? AppRadius.md.r;
  return showAppBottomSheet<void>(
    context,
    dismissible: isDismissible,
    height: height ?? ScreenUtil().screenHeight * 0.48,
    bare: true,
    child: ClipRRect(
      borderRadius: BorderRadius.vertical(top: Radius.circular(corner)),
      child: ColoredBox(color: ColorManager.sheetBg, child: child),
    ),
  );
}

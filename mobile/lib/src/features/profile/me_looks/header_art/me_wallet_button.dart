import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/index.dart';

/// The "My Wallet" title and its button on the wallet strip of the header-art look.
///
/// The button is a pill (height [height], never narrower than [minButtonWidth]) with [innerPadding] on each side of its label, outside the FittedBox that
/// shrinks the label. The label is not squeezed below [minLabelSize] sp: when the space runs out (a long translation, or text scale x1.3) the button grows to
/// the label's width + 2 x [innerPadding] and takes the width from the title, which shrinks instead.
class MeWalletRow extends StatelessWidget {
  const MeWalletRow({super.key, required this.title, required this.buttonLabel, required this.onPressed, required this.buttonColor, required this.buttonLabelColor});

  final String title;
  final String buttonLabel;
  final VoidCallback onPressed;
  final Color buttonColor;
  final Color buttonLabelColor;

  static const double height = 35;
  static const double minButtonWidth = 76;
  static const double innerPadding = 10;
  static const double labelSize = 13;
  static const double minLabelSize = 11;
  static const double gap = 8;

  static const buttonKey = ValueKey('me_wallet_button');
  static const labelKey = ValueKey('me_wallet_button_label');

  /// The width of the button for a row [total] wide, [titleWidth] of it wanted by the title: [natural] is the label at its size, [shrunk] the label at
  /// [minLabelSize] sp. The button hugs its label (at least [minButtonWidth]), gives up width to the width that is left but never goes under [shrunk].
  @visibleForTesting
  static double buttonWidth({required double total, required double titleWidth, required double natural, required double shrunk, required double pad, required double min, required double gapWidth}) {
    final left = total - titleWidth - gapWidth;
    final hug = natural + 2 * pad;
    final floor = shrunk + 2 * pad;
    final w = hug <= left ? hug : (left > floor ? left : floor);

    return w < min ? min : w;
  }

  @override
  Widget build(BuildContext context) {
    final scaler = MediaQuery.textScalerOf(context);
    final direction = Directionality.of(context);
    final titleStyle = context.bodyMedium.colorExt(AppRole.onDark).w600;
    final labelStyle = context.bodyMedium.copyWith(fontSize: labelSize.sp, fontWeight: FontWeight.w600).colorExt(buttonLabelColor);

    double measure(String text, TextStyle style, TextScaler s) {
      final p = TextPainter(text: TextSpan(text: text, style: style.copyWith(fontFamily: 'AppFont')), textDirection: direction, textScaler: s)..layout();
      return p.width;
    }

    return LayoutBuilder(builder: (context, box) {
      final width = buttonWidth(
        total: box.maxWidth,
        titleWidth: measure(TextWidget.resolve(title), titleStyle, scaler),
        natural: measure(TextWidget.resolve(buttonLabel), labelStyle, scaler),
        shrunk: measure(TextWidget.resolve(buttonLabel), labelStyle.copyWith(fontSize: minLabelSize.sp), TextScaler.noScaling),
        pad: innerPadding.w,
        min: minButtonWidth.w,
        gapWidth: gap.w,
      );

      return Row(
        children: [
          Expanded(
            child: FittedBox(
              fit: BoxFit.scaleDown,
              alignment: AlignmentDirectional.centerStart,
              child: TextWidget(title, style: titleStyle, padding: context.paddingOnly(top: 10)),
            ),
          ),
          SizedBox(width: gap.w),
          SizedBox(
            key: buttonKey,
            width: width,
            height: height.h,
            child: AppButton.styled(
              size: AppButtonSize.pill,
              title: buttonLabel,
              labelKey: labelKey,
              alignment: Alignment.center,
              shrinkLabel: minLabelSize,
              backgroundColor: buttonColor,
              titleColor: buttonLabelColor,
              onPressed: onPressed,
            ),
          ),
        ],
      );
    });
  }
}

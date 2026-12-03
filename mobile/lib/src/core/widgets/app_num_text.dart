import 'package:flutter/widgets.dart';
import 'package:general/src/core/utils/app_num.dart';

/// A coin / diamond / point figure that never breaks its row or card: one
/// line, left-to-right digits inside RTL text, scaled down to fit the width
/// it is given (put it in an Expanded/Flexible inside a Row).
class AppNumText extends StatelessWidget {
  const AppNumText(
    this.value, {
    super.key,
    this.style,
    this.compact = false,
    this.adaptive = false,
    this.tight = false,
    this.arabicDigits = false,
    this.alignment = AlignmentDirectional.centerStart,
  });

  final Object? value;
  final TextStyle? style;

  /// 1.2B / 35M instead of 1,200,000,000.
  final bool compact;

  /// Adapts to the size: full with grouping below 100,000, short from it
  /// (see [AppNum.adaptive]). Wins over [compact]. [tight] shortens from 10,000.
  final bool adaptive;
  final bool tight;
  final bool arabicDigits;
  final AlignmentGeometry alignment;

  @override
  Widget build(BuildContext context) {
    final text = adaptive
        ? AppNum.adaptive(value, tight: tight, arabicDigits: arabicDigits)
        : compact
        ? AppNum.compact(value, arabicDigits: arabicDigits)
        : AppNum.full(value, arabicDigits: arabicDigits);
    return FittedBox(
      fit: BoxFit.scaleDown,
      alignment: alignment,
      child: Text(text, style: style, maxLines: 1, softWrap: false, textDirection: TextDirection.ltr),
    );
  }
}

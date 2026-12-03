import 'dart:async';

import 'package:general/src/core/index.dart';

/// A label over a plain value with a copy button beside it (an account number, an IBAN, an amount). The label and the value sit on the same edge (the
/// start of the reading direction); the value's own digits and letters run left to right and it may be selected. The button puts the value on the
/// clipboard, turns into a tick for two seconds and calls [onCopied] (the screen shows its "copied" toast). The row is 56 high at least, with 12 above
/// and below; the 44 touch target is the button's.
class AppCopyField extends StatefulWidget {
  const AppCopyField({super.key, required this.label, required this.value, this.onCopied, this.copyLabel, this.valueSize = 16});

  final String label;
  final String value;
  final VoidCallback? onCopied;

  /// Accessibility label of the button (translated by the caller).
  final String? copyLabel;
  final double valueSize;

  static const Duration tickFor = Duration(seconds: 2);

  @override
  State<AppCopyField> createState() => _AppCopyFieldState();
}

class _AppCopyFieldState extends State<AppCopyField> {
  Timer? _timer;
  bool _copied = false;

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  Future<void> _copy() async {
    await Clipboard.setData(ClipboardData(text: widget.value));
    if (!mounted) return;
    setState(() => _copied = true);
    _timer?.cancel();
    _timer = Timer(AppCopyField.tickFor, () {
      if (mounted) setState(() => _copied = false);
    });
    widget.onCopied?.call();
  }

  @override
  Widget build(BuildContext context) {
    return ConstrainedBox(
      constraints: BoxConstraints(minHeight: 56.h),
      child: Padding(
        padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
        child: Row(
          children: [
            Expanded(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(widget.label, style: AppText.preview(context)),
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Directionality(
                      textDirection: TextDirection.ltr,
                      child: SelectableText(
                        widget.value,
                        key: const ValueKey('app_copy_value'),
                        style: context.bodyMedium.size(widget.valueSize).w700.colorExt(AppRole.textPrimary),
                      ),
                    ),
                  ),
                ],
              ),
            ),
            AppSpace.sm.wBox,
            Semantics(
              button: true,
              label: widget.copyLabel,
              child: InkResponse(
                key: const ValueKey('app_copy_button'),
                onTap: _copy,
                radius: 24.r,
                child: Container(
                  width: 44,
                  height: 44,
                  decoration: BoxDecoration(color: _copied ? AppRole.accentSoft : ColorManager.transparent, shape: BoxShape.circle),
                  child: Icon(_copied ? Icons.check_rounded : Icons.copy_rounded, size: AppSize.icon.w, color: _copied ? AppRole.actionInk : AppRole.textSecondary),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

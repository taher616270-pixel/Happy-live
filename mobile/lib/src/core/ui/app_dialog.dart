import 'package:general/src/core/index.dart';

part 'app_dialog_animated.dart';

/// The one dialog of the app: a surface card with a title, a text and one or two buttons (the main action is the primary one).
/// Returns what the buttons pop. Use [AppConfirmDialog.show] for a question.
class AppDialog extends StatelessWidget {
  const AppDialog({
    super.key,
    required this.title,
    required this.body,
    required this.primaryLabel,
    required this.onPrimary,
    this.secondaryLabel,
    this.onSecondary,
    this.danger = false,
    this.primaryLoading = false,
    this.primaryLeading,
    this.content,
  });

  /// The one way to put a dialog on screen: any [AppDialog] or kit dialog body goes through here, so no screen calls `showDialog` itself.
  static Future<T?> open<T>({
    required BuildContext context,
    required WidgetBuilder builder,
    bool barrierDismissible = true,
    Color? barrierColor,
  }) =>
      showDialog<T>(
        context: context,
        barrierDismissible: barrierDismissible,
        barrierColor: barrierColor,
        builder: builder,
      );

  /// A scale-in dialog with a title, a text or a child and cancel/confirm buttons, sized by the caller; the card, the title and the text take
  /// the colours a fixed-dark screen passes ([surfaceColor], [titleColor], [descriptionColor]), the buttons are the kit's.
  static Widget animated({
    Key? key,
    String? title,
    Widget? child,
    EdgeInsetsGeometry? contentPadding,
    String? conText,
    String? description,
    bool? showIcon,
    VoidCallback? onTap,
    bool? titleDivider,
    bool isHideConfirm = false,
    bool? showCloseIcon = false,
    bool? hideCancel = false,
    Widget? billText,
    double? radius,
    bool? isUpdateDialog,
    bool? needPopScope,
    @Deprecated('Read by nothing: the buttons are the kit AppButton. Delete the argument.') Color? color,
    Color? surfaceColor,
    String? cancelText,
    double? horizontalPadding,
    double? width,
    double? height,
    VoidCallback? onTapCancel,
    double? cancelWidth,
    double? cancelHeight,
    Color? titleColor,
    Color? descriptionColor,
  }) =>
      _AnimatedDialog(
        key: key,
        title: title,
        child: child,
        contentPadding: contentPadding,
        conText: conText,
        description: description,
        showIcon: showIcon,
        onTap: onTap,
        titleDivider: titleDivider,
        isHideConfirm: isHideConfirm,
        showCloseIcon: showCloseIcon,
        hideCancel: hideCancel,
        billText: billText,
        radius: radius,
        isUpdateDialog: isUpdateDialog,
        needPopScope: needPopScope,
        surfaceColor: surfaceColor,
        cancelText: cancelText,
        horizontalPadding: horizontalPadding,
        width: width,
        height: height,
        onTapCancel: onTapCancel,
        cancelWidth: cancelWidth,
        cancelHeight: cancelHeight,
        titleColor: titleColor,
        descriptionColor: descriptionColor,
      );

  final String title;
  final String body;
  final String primaryLabel;
  /// Null turns the primary button off.
  final VoidCallback? onPrimary;
  final String? secondaryLabel;
  final VoidCallback? onSecondary;

  /// Draws the primary button in the danger colour (delete, log out).
  final bool danger;

  /// Shows a spinner on the primary button and disables it.
  final bool primaryLoading;

  /// A 20 dp icon before the primary label.
  final Widget? primaryLeading;

  /// Extra content under the text (a checkbox, a field), drawn between the text and the buttons.
  final Widget? content;

  @override
  Widget build(BuildContext context) {
    return Dialog(
      backgroundColor: AppRole.surface,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(AppRadius.lg.r)),
      child: Padding(
        padding: EdgeInsets.all(AppSpace.xl.w),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            TextWidget(
              title,
              textAlign: TextAlign.center,
              style: context.titleLarge.w600.colorExt(AppRole.textPrimary),
            ),
            if (body.isNotEmpty) ...[
              SizedBox(height: AppSpace.md.h),
              TextWidget(
                body,
                textAlign: TextAlign.center,
                style: context.bodyMedium.colorExt(AppRole.textSecondary),
              ),
            ],
            if (content != null) ...[SizedBox(height: AppSpace.md.h), content!],
            SizedBox(height: AppSpace.xl.h),
            AppButton(
              label: primaryLabel,
              onPressed: onPrimary,
              isLoading: primaryLoading,
              leading: primaryLeading,
              variant:
                  danger ? AppButtonVariant.danger : AppButtonVariant.primary,
            ),
            if (secondaryLabel != null) ...[
              SizedBox(height: AppSpace.sm.h),
              AppButton(
                label: secondaryLabel!,
                variant: AppButtonVariant.ghost,
                onPressed: onSecondary ?? () => Navigator.of(context).pop(),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// The confirm question: a title, a text, a confirm and a cancel button.
/// [AppConfirmDialog.show] resolves to true only when the user confirms; a
/// tap outside or Back is a "no". Labels default to the app's Confirm / Cancel.
/// With [onConfirm] the dialog runs it first: the confirm button shows a spinner,
/// the dialog cannot be closed meanwhile, and it closes with true when the
/// work finishes. If the work throws, the dialog stays open and the error
/// is rethrown, so the work should show its own failure message.
abstract final class AppConfirmDialog {
  static Future<bool> show(
    BuildContext context, {
    required String title,
    required String body,
    String? confirmLabel,
    String? cancelLabel,
    bool danger = false,
    bool dismissible = true,
    Future<void> Function()? onConfirm,
  }) async {
    final answer = await showDialog<bool>(
      context: context,
      barrierDismissible: dismissible && onConfirm == null,
      builder: (_) => _ConfirmBody(
        title: title,
        body: body,
        confirmLabel: confirmLabel ?? StringManager.confirm.tr(),
        cancelLabel: cancelLabel ?? StringManager.cancel.tr(),
        danger: danger,
        onConfirm: onConfirm,
      ),
    );
    return answer ?? false;
  }
}

/// What a confirm dialog with a checkbox answered: whether the user confirmed and the state of the box.
class AppConfirmChoice {
  const AppConfirmChoice({required this.confirmed, required this.checked});

  final bool confirmed;
  final bool checked;
}

/// A confirm question with an explanation and one checkbox ("also delete for everyone"), and the two buttons. Resolves to an
/// [AppConfirmChoice]; a tap outside or Back is not confirmed (with the box as it was).
abstract final class AppCheckedConfirmDialog {
  static Future<AppConfirmChoice> show(
    BuildContext context, {
    required String title,
    required String body,
    required String checkboxLabel,
    bool initiallyChecked = false,
    String? confirmLabel,
    String? cancelLabel,
    bool danger = false,
  }) async {
    final answer = await showDialog<AppConfirmChoice>(
      context: context,
      builder: (_) => AppCheckedConfirmBody(
        title: title,
        body: body,
        checkboxLabel: checkboxLabel,
        initiallyChecked: initiallyChecked,
        confirmLabel: confirmLabel ?? StringManager.confirm.tr(),
        cancelLabel: cancelLabel ?? StringManager.cancel.tr(),
        danger: danger,
      ),
    );
    return answer ?? AppConfirmChoice(confirmed: false, checked: initiallyChecked);
  }
}

/// The body drawn by [AppCheckedConfirmDialog.show]; exposed so it can be shown by the one dialog opener of a screen.
class AppCheckedConfirmBody extends StatefulWidget {
  const AppCheckedConfirmBody({
    super.key,
    required this.title,
    required this.body,
    required this.checkboxLabel,
    required this.confirmLabel,
    required this.cancelLabel,
    this.initiallyChecked = false,
    this.danger = false,
  });

  final String title;
  final String body;
  final String checkboxLabel;
  final String confirmLabel;
  final String cancelLabel;
  final bool initiallyChecked;
  final bool danger;

  @override
  State<AppCheckedConfirmBody> createState() => _AppCheckedConfirmBodyState();
}

class _AppCheckedConfirmBodyState extends State<AppCheckedConfirmBody> {
  late bool _checked = widget.initiallyChecked;

  @override
  Widget build(BuildContext context) {
    return AppDialog(
      title: widget.title,
      body: widget.body,
      primaryLabel: widget.confirmLabel,
      danger: widget.danger,
      onPrimary: () => Navigator.of(context).pop(AppConfirmChoice(confirmed: true, checked: _checked)),
      secondaryLabel: widget.cancelLabel,
      onSecondary: () => Navigator.of(context).pop(AppConfirmChoice(confirmed: false, checked: _checked)),
      content: AppCheckbox(
        key: const ValueKey('confirm_checkbox'),
        value: _checked,
        label: widget.checkboxLabel,
        onChanged: (v) => setState(() => _checked = v),
      ),
    );
  }
}

class _ConfirmBody extends StatefulWidget {
  const _ConfirmBody({
    required this.title,
    required this.body,
    required this.confirmLabel,
    required this.cancelLabel,
    required this.danger,
    required this.onConfirm,
  });

  final String title;
  final String body;
  final String confirmLabel;
  final String cancelLabel;
  final bool danger;
  final Future<void> Function()? onConfirm;

  @override
  State<_ConfirmBody> createState() => _ConfirmBodyState();
}

class _ConfirmBodyState extends State<_ConfirmBody> {
  bool _busy = false;

  Future<void> _confirm() async {
    final work = widget.onConfirm;
    if (work == null) {
      Navigator.of(context).pop(true);
      return;
    }
    setState(() => _busy = true);
    try {
      await work();
    } catch (_) {
      if (mounted) setState(() => _busy = false);
      rethrow;
    }
    if (mounted) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: !_busy,
      child: AppDialog(
        title: widget.title,
        body: widget.body,
        primaryLabel: widget.confirmLabel,
        primaryLoading: _busy,
        onPrimary: _confirm,
        secondaryLabel: widget.cancelLabel,
        onSecondary: _busy ? null : () => Navigator.of(context).pop(false),
        danger: widget.danger,
      ),
    );
  }
}

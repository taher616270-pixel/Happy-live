part of 'app_dialog.dart';

class _AnimatedDialog extends StatefulWidget {
  final String? title, description;
  final VoidCallback? onTap;
  final VoidCallback? onTapCancel;
  final Widget? child;
  final String? conText;
  final String? cancelText;
  final bool isHideConfirm;
  final bool? showIcon;
  final bool? showCloseIcon;
  final bool? hideCancel;
  final bool? titleDivider;
  final bool? isUpdateDialog;
  final bool? needPopScope;
  final Widget? billText;
  final double? horizontalPadding;
  final double? radius;
  final EdgeInsetsGeometry? contentPadding;

  /// The card behind the dialog; null keeps the theme's. A fixed-dark screen passes [AppRole.fixedDarkSurface].
  final Color? surfaceColor;

  /// Dialog title / description color overrides. Screens that pin their colors pass the
  /// theme-independent [AppRole.fixedDarkText] /
  /// [AppRole.fixedDarkTextSecondary]; null keeps the theme-driven defaults.
  final Color? titleColor;
  final Color? descriptionColor;
  final double? width, height;
  final double? cancelWidth, cancelHeight;

  const _AnimatedDialog({
    super.key,
    this.title,
    this.child,
    this.contentPadding,
    this.conText,
    this.description,
    this.showIcon,
    this.onTap,
    this.titleDivider,
    this.isHideConfirm = false,
    this.showCloseIcon = false,
    this.hideCancel = false,
    this.billText,
    this.radius,
    this.isUpdateDialog,
    this.needPopScope,
    this.surfaceColor,
    this.cancelText,
    this.horizontalPadding,
    this.width,
    this.height,
    this.onTapCancel,
    this.cancelWidth,
    this.cancelHeight,
    this.titleColor,
    this.descriptionColor,
  });

  @override
  _AnimatedDialogState createState() => _AnimatedDialogState();
}

class _AnimatedDialogState extends State<_AnimatedDialog>
    with SingleTickerProviderStateMixin {
  late AnimationController _controller;
  late Animation<double> _scaleAnimation;

  @override
  void initState() {
    super.initState();

    _controller = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 300),
    );
    _scaleAnimation = Tween<double>(begin: 0.0, end: 1.0).animate(_controller);
    _controller.forward();
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: widget.needPopScope == true ? false : true,
      child: Center(
        child: ScaleTransition(
          scale: _scaleAnimation,
          child: Dialog(
            backgroundColor: ColorManager.scaffoldBg,
            insetPadding: EdgeInsets.symmetric(
                horizontal: widget.horizontalPadding ?? 25.w),
            shape: RoundedRectangleBorder(
              borderRadius: widget.radius?.radius ?? 20.radius,
            ),
            elevation: 0.0,
            child: Container(
              decoration: BoxDecoration(
                color: widget.surfaceColor ?? ColorManager.surfaceCardColor,
                borderRadius:
                    widget.radius != null ? widget.radius!.radius : 20.radius,
              ),
              child: Padding(
                padding: widget.contentPadding ?? context.paddingAll(20),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.start,
                      children: [
                        if (widget.showIcon ?? false) ...[
                          ImageWidget(
                            height: 30.h,
                            width: 30.w,
                            image: AssetsManager.googlePlayUpdate,
                          ),
                          15.wBox,
                        ],
                        if ((widget.title ?? '') != '')
                          Expanded(
                            child: TextWidget(
                              widget.title ?? '',
                              textAlign: TextAlign.center,
                              maxLines: 2,
                              style: context.bodyLarge
                                  .colorExt(widget.titleColor ??
                                      ColorManager.textPrimary)
                                  .size(16)
                                  .w600,
                            ),
                          ),
                        if (widget.showCloseIcon ?? false) ...[
                          const Spacer(),
                          GestureDetector(
                            onTap: () {
                              Navigator.pop(context);
                            },
                            child: Icon(
                              Icons.close,
                              size: 15.h,
                            ),
                          ),
                        ],
                      ],
                    ),
                    if (widget.titleDivider ?? true) ...[
                      10.hBox,
                      Divider(color: AppRole.textSecondary.withValues(alpha: 0.1)),
                    ],
                    widget.child ?? 15.hBox,
                    if (widget.billText != null) widget.billText!,
                    if (widget.billText == null &&
                        (widget.description ?? '') != '')
                      TextWidget(
                        widget.description ?? '',
                        textAlign: TextAlign.center,
                        style: context.bodyMedium.w500.colorExt(
                          widget.descriptionColor ??
                              ColorManager.secondaryText,
                        ),
                      ),
                    30.hBox,
                    if (widget.isHideConfirm == false ||
                        widget.isUpdateDialog == true)
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceEvenly,
                        children: [
                          if ((widget.isUpdateDialog ?? true) &&
                              !(widget.hideCancel ?? false))
                            Expanded(
                              child: AppButton(
                                label: widget.cancelText ??
                                    StringManager.cancel.tr(),
                                onPressed: widget.onTapCancel ??
                                    () => Navigator.of(context).pop(),
                                variant: AppButtonVariant.secondary,
                              ),
                            ),
                          if (widget.isHideConfirm == false) 20.wBox,
                          if (widget.isHideConfirm == false)
                            Expanded(
                              child: InkWell(
                                onDoubleTap: () {},
                                child: AppButton(
                                  label: widget.conText ??
                                      StringManager.confirm.tr(),
                                  onPressed: widget.onTap ?? () {},
                                ),
                              ),
                            ),
                        ],
                      ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

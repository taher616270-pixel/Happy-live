import 'package:general/src/core/index.dart';

part 'app_button_styled.dart';

enum AppButtonVariant {
  /// The main action of a screen: the palette's accent fill.
  primary,

  /// A secondary action: surface with a strong border.
  secondary,

  /// A quiet action: text only.
  ghost,

  /// A destructive action: danger fill.
  danger,

  /// A destructive action beside the main one (Reject next to Accept): surface, a danger border and danger ink, so the main action keeps the
  /// only fill.
  dangerOutline,

  /// A quiet action inside a top bar (History next to the title): text only, in the ink of the bar's header, the named theme's `on_header` or the panel's `onBar`.
  bar,
}

enum AppButtonSize {
  /// Compact: a follow mark on a video header. 28 dp tall, 12 dp text; the tap area is still 48 dp.
  xs(28, 12, 12),
  sm(40, 14, 14),
  md(52, 16, 20),
  lg(56, 16, 20),

  /// A pill that hugs its label: the wallet button of the "Me" header. 35 dp tall, 13 sp text, 10 dp each side of the label; used by [AppButton.styled].
  pill(35, 13, 10);

  const AppButtonSize(this.height, this.fontSize, this.padding);
  final double height;
  final double fontSize;
  final double padding;
}

/// The ink of a button laid on a top bar: the named theme's header ink, else the panel's bar ink (same source as [AppTopBar]).
Color get _barInk => PageHeaderPaint.barInk;

/// The one button. Pick a [variant] and a [size]; features never restyle it.
/// With a null [onPressed] or while [isLoading] the tap is disabled. Loading
/// keeps the label's width so nothing jumps.
class AppButton extends StatefulWidget {
  const AppButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.variant = AppButtonVariant.primary,
    this.size = AppButtonSize.md,
    this.isLoading = false,
    this.expand = true,
    this.leading,
    this.gradient,
  }) : assert(gradient == null || variant == AppButtonVariant.primary, 'A gradient is for the primary variant only');

  /// Translated by the button (a localisation key or plain text).
  final String label;
  final VoidCallback? onPressed;
  final AppButtonVariant variant;
  final AppButtonSize size;
  final bool isLoading;

  /// Fill the available width (default) or hug the label.
  final bool expand;

  /// A 20 dp icon shown before the label.
  final Widget? leading;

  /// A fixed identity gradient (a battle's two sides) in place of the accent fill; primary only, white (onDark) ink. The size, tap area, press,
  /// focus and disabled states are the primary button's: a disabled one drops to the neutral disabled look.
  final Gradient? gradient;

  /// A button whose colours, size and corners the caller sets (the panel's
  /// primary gradient when no colour is given). A [title] is a string or a widget.
  ///
  /// [size] gives the height, text size and the side padding of the label when those are not set. [alignment] places the label (default: start of the box,
  /// as before). [shrinkLabel] is a floor in sp for a string title: the label hugs its natural size, shrinks to fit the width it gets but never below that
  /// size (unscaled), and the button leaves it to the caller to be wide enough. [labelKey] keys the label text.
  static Widget styled({
    Key? key,
    dynamic title = '',
    required VoidCallback? onPressed,
    Color? backgroundColor,
    Color? borderColor,
    Color? shadowColor,
    double? borderWidth,
    Color? titleColor,
    double? fontSize,
    double? height,
    double? width,
    double? radius,
    EdgeInsetsGeometry? padding,
    EdgeInsetsGeometry? paddingButton,
    FontWeight? fontWeight,
    List<Color>? backgroundColors,
    double? elevation,
    AlignmentGeometry? beginGradient,
    AlignmentGeometry? endGradient,
    bool isLoading = false,
    bool isFittedBox = true,
    Color? cLoadingColor,
    AppButtonSize? size,
    AlignmentGeometry alignment = Alignment.centerLeft,
    double? shrinkLabel,
    Key? labelKey,
  }) =>
      _StyledButton(
        key: key,
        size: size,
        alignment: alignment,
        shrinkLabel: shrinkLabel,
        labelKey: labelKey,
        title: title,
        onPressed: onPressed,
        backgroundColor: backgroundColor,
        borderColor: borderColor,
        shadowColor: shadowColor,
        borderWidth: borderWidth,
        titleColor: titleColor,
        fontSize: fontSize,
        height: height,
        width: width,
        radius: radius,
        padding: padding,
        paddingButton: paddingButton,
        fontWeight: fontWeight,
        backgroundColors: backgroundColors,
        elevation: elevation,
        beginGradient: beginGradient,
        endGradient: endGradient,
        isLoading: isLoading,
        isFittedBox: isFittedBox,
        cLoadingColor: cLoadingColor,
      );

  /// The theme of a Material text button, the actions of a dialog that is not the kit's own: the ink of a text action ([AppRole.actionInk]). The app
  /// theme takes it from here, so no raw Material button is named outside the kit.
  static TextButtonThemeData get textActionsTheme => TextButtonThemeData(style: TextButton.styleFrom(foregroundColor: AppRole.actionInk));

  /// A pill button sized by the caller, filled with [buttonColor] or the
  /// panel's primary gradient; tapping is off while [isLoading].
  static Widget solid({
    Key? key,
    required String title,
    required VoidCallback onTap,
    Color? buttonColor,
    Color? borderColor,
    double? borderWidth,
    Color? titleColor,
    double? titleSize,
    double? height,
    double? width,
    double? radius,
    List<Color>? buttonColorList,
    BoxBorder? border,
    TextStyle? style,
    BorderRadiusGeometry? borderRadius,
    bool isLoading = false,
    EdgeInsetsGeometry? padding,
    FontWeight? fontWeight,
    Widget? widget,
  }) =>
      _SolidButton(
        key: key,
        title: title,
        onTap: onTap,
        buttonColor: buttonColor,
        borderColor: borderColor,
        borderWidth: borderWidth,
        titleColor: titleColor,
        titleSize: titleSize,
        height: height,
        width: width,
        radius: radius,
        buttonColorList: buttonColorList,
        border: border,
        style: style,
        borderRadius: borderRadius,
        isLoading: isLoading,
        padding: padding,
        fontWeight: fontWeight,
        widget: widget,
      );

  /// A text-only button; [content] is a string or a widget.
  static Widget plain({
    Key? key,
    required VoidCallback onTap,
    dynamic content,
    double? fontSize,
    FontWeight? fontWeight,
    Color? fontColor,
    WidgetStateProperty<Color?>? backgroundColor,
    WidgetStatePropertyAll<EdgeInsetsGeometry?>? padding,
  }) =>
      _PlainButton(
        key: key,
        onTap: onTap,
        content: content,
        fontSize: fontSize,
        fontWeight: fontWeight,
        fontColor: fontColor,
        backgroundColor: backgroundColor,
        padding: padding,
      );

  @override
  State<AppButton> createState() => _AppButtonState();
}

class _AppButtonState extends State<AppButton> {
  bool _pressed = false;
  bool _focused = false;

  bool get _enabled => widget.onPressed != null && !widget.isLoading;

  /// The sm (and xs) button is 40 (28) dp tall but its tap area is 48 x 48 dp at least. Both are fixed dp: scaled by the screen height they fell to
  /// 41 / 38 dp on a 640 dp phone, under the 48 dp minimum.
  Widget _withTouchTarget(Widget child) {
    if (widget.size != AppButtonSize.sm && widget.size != AppButtonSize.xs) return child;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: _enabled ? widget.onPressed : null,
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 48, minWidth: 48),
        child: Center(
          widthFactor: widget.expand ? null : 1,
          heightFactor: 1,
          child: child,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final v = widget.variant;
    final bool idleOff = widget.onPressed == null && !widget.isLoading;
    final bool neutralOff = idleOff && v == AppButtonVariant.primary;
    final bool useGradient = widget.gradient != null && !neutralOff;
    final Color? fill = switch (v) {
      AppButtonVariant.primary =>
        neutralOff ? AppRole.textPrimary.withValues(alpha: 0.12) : AppRole.accent,
      AppButtonVariant.danger => AppRole.dangerFill,
      AppButtonVariant.secondary || AppButtonVariant.dangerOutline => AppRole.surface,
      AppButtonVariant.ghost || AppButtonVariant.bar => null,
    };
    final Color foreground = switch (v) {
      AppButtonVariant.primary =>
        neutralOff ? AppRole.textPrimary.withValues(alpha: 0.38) : (useGradient ? AppRole.onDark : AppRole.onAccent),
      AppButtonVariant.danger => AppRole.onDark,
      AppButtonVariant.secondary => AppRole.textPrimary,
      AppButtonVariant.dangerOutline => AppRole.dangerText,
      AppButtonVariant.ghost => AppRole.accentText,
      AppButtonVariant.bar => _barInk,
    };
    final bool isGhost = v == AppButtonVariant.ghost || v == AppButtonVariant.bar;
    final BorderSide side =
        v == AppButtonVariant.secondary
            ? BorderSide(color: AppRole.borderStrong, width: 1.5)
            : v == AppButtonVariant.dangerOutline
                ? BorderSide(color: AppRole.dangerText, width: 1.5)
                : BorderSide.none;
    final radius = BorderRadius.circular(AppRadius.md.r);
    final hPad = (isGhost ? AppSpace.sm : widget.size.padding).w;

    final label = Row(
      mainAxisSize: MainAxisSize.min,
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        if (widget.leading != null) ...[
          IconTheme(
            data: IconThemeData(color: foreground, size: 20.h),
            child: widget.leading!,
          ),
          AppSpace.sm.wBox,
        ],
        Flexible(
          child: TextWidget(
            widget.label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: context.bodyMedium
                .copyWith(
                  fontSize: widget.size.fontSize.sp,
                  fontWeight: FontWeight.w600,
                )
                .colorExt(foreground),
          ),
        ),
      ],
    );

    final content = Stack(
      alignment: Alignment.center,
      children: [
        Opacity(opacity: widget.isLoading ? 0 : 1, child: label),
        if (widget.isLoading)
          SizedBox(
            width: 20.h,
            height: 20.h,
            child: CircularProgressIndicator(
              strokeWidth: 2.5,
              valueColor: AlwaysStoppedAnimation<Color>(foreground),
            ),
          ),
      ],
    );

    final body = Stack(
      clipBehavior: Clip.none,
      children: [
        Material(
          color: useGradient ? ColorManager.transparent : (fill ?? ColorManager.transparent),
          shape: RoundedRectangleBorder(borderRadius: radius, side: side),
          clipBehavior: Clip.antiAlias,
          child: Ink(
            decoration: useGradient ? BoxDecoration(gradient: widget.gradient) : const BoxDecoration(),
            child: InkWell(
              onTap: _enabled ? widget.onPressed : null,
              onHighlightChanged: (h) => setState(() => _pressed = h),
              onFocusChange: (f) => setState(() => _focused = f),
              overlayColor: WidgetStatePropertyAll(
                AppRole.shadow(0.12),
              ),
              child: ConstrainedBox(
                constraints: BoxConstraints(
                  minHeight: widget.size.height,
                  minWidth: widget.expand ? double.infinity : 0,
                ),
                child: Padding(
                  padding: EdgeInsets.symmetric(horizontal: hPad),
                  child: Center(widthFactor: 1, heightFactor: 1, child: content),
                ),
              ),
            ),
          ),
        ),
        if (_focused)
          Positioned.fill(
            left: -4.w,
            right: -4.w,
            top: -4.h,
            bottom: -4.h,
            child: IgnorePointer(
              child: DecoratedBox(
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular((AppRadius.md + 4).r),
                  border: Border.all(color: AppRole.focusRing, width: 2),
                ),
              ),
            ),
          ),
      ],
    );

    return Semantics(
      button: true,
      enabled: _enabled,
      excludeSemantics: true,
      label: TextWidget.resolve(widget.label),
      onTap: _enabled ? widget.onPressed : null,
      child: Opacity(
        opacity: idleOff && !neutralOff ? 0.4 : 1,
        child: AnimatedScale(
          scale: _pressed && _enabled ? 0.98 : 1,
          duration: const Duration(milliseconds: 90),
          child: _withTouchTarget(
            widget.expand ? body : IntrinsicWidth(child: body),
          ),
        ),
      ),
    );
  }
}

/// A square icon-only button: 40 dp visible, 48 dp tap area. [semanticLabel]
/// is required so screen readers can name it.
class AppIconButton extends StatelessWidget {
  const AppIconButton({
    super.key,
    this.icon,
    required this.onPressed,
    required this.semanticLabel,
    this.variant = AppButtonVariant.ghost,
    this.color,
    this.size,
    this.round = false,
    this.child,
    this.onCover = false,
    this.count = 0,
  }) : assert((icon == null) != (child == null), 'Give an icon or a child, not both');

  final IconData? icon;

  /// A widget in place of the icon (a picture, an animated mark). Drawn as it is: [color] and [size] do not apply.
  final Widget? child;

  /// Over a video or a cover picture: a round 40 dp disc of black at 45% with a 1 px white (16%) edge and white ink, the same in both looks.
  final bool onCover;

  /// A count pill on the corner (an [AppCountDot]); nothing for 0. Its ring is the bar's colour (a button with a count sits on a bar); over a
  /// cover it has none.
  final int count;
  final VoidCallback? onPressed;
  final String semanticLabel;

  /// A circle as big as the tap area (48 dp) instead of the 40 dp rounded square.
  final bool round;

  /// Icon colour over a cover or a coloured header, where the text colour does not read. Null uses the kit ink.
  final Color? color;

  /// Icon size in logical pixels; null is 24.
  final double? size;

  /// ghost, secondary or primary.
  final AppButtonVariant variant;

  @override
  Widget build(BuildContext context) {
    final bool primary = !onCover && variant == AppButtonVariant.primary;
    final bool secondary = !onCover && variant == AppButtonVariant.secondary;
    final bool neutralOff = primary && onPressed == null;
    final Color fg = neutralOff
        ? AppRole.textPrimary.withValues(alpha: 0.38)
        : color ?? (onCover ? AppRole.onCover : (primary ? AppRole.onAccent : AppRole.textPrimary));
    final radius = BorderRadius.circular(round || onCover ? AppRadius.full.r : AppRadius.md.r);
    final double visible = onCover ? 40 : (round ? 48 : 40.h);
    return Semantics(
      button: true,
      enabled: onPressed != null,
      label: semanticLabel,
      excludeSemantics: true,
      onTap: onPressed,
      child: Opacity(
        opacity: onPressed == null && !neutralOff ? 0.4 : 1,
        child: SizedBox(
          width: 48,
          height: 48,
          child: Stack(
            alignment: Alignment.center,
            clipBehavior: Clip.none,
            children: [
              Material(
              color: onCover
                  ? AppRole.coverScrim
                  : primary
                      ? (neutralOff ? AppRole.textPrimary.withValues(alpha: 0.12) : AppRole.accent)
                      : (secondary
                          ? AppRole.surface
                          : ColorManager.transparent),
              shape: RoundedRectangleBorder(
                borderRadius: radius,
                side:
                    onCover
                        ? const BorderSide(color: AppRole.coverScrimBorder)
                        : secondary
                        ? BorderSide(color: AppRole.borderStrong, width: 1.5)
                        : (primary && !neutralOff
                            ? BorderSide(color: AppRole.primaryEdge, width: 1.5)
                            : BorderSide.none),
              ),
              child: InkWell(
                onTap: onPressed,
                customBorder: RoundedRectangleBorder(borderRadius: radius),
                child: SizedBox(
                  width: visible,
                  height: visible,
                  child: Center(child: child ?? Icon(icon, size: (size ?? 24).h, color: fg)),
                ),
              ),
            ),
              if (count > 0) PositionedDirectional(top: 0, end: 0, child: AppCountDot(count: count, ring: onCover ? null : AppRole.bar)),
            ],
          ),
        ),
      ),
    );
  }
}

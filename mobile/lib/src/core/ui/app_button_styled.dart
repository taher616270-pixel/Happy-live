part of 'app_button.dart';

class _StyledButton extends StatelessWidget {
  const _StyledButton({
    super.key,
    this.title = '',
    required this.onPressed,
    this.backgroundColor,
    this.borderColor,
    this.shadowColor,
    this.borderWidth,
    this.titleColor,
    this.fontSize,
    this.height,
    this.width,
    this.radius,
    this.padding,
    this.paddingButton,
    this.fontWeight,
    this.backgroundColors,
    this.elevation,
    this.beginGradient,
    this.endGradient,
    this.isLoading = false,
    this.isFittedBox = true,
    this.cLoadingColor,
    this.size,
    this.alignment = Alignment.centerLeft,
    this.shrinkLabel,
    this.labelKey,
  });

  final AppButtonSize? size;
  final AlignmentGeometry alignment;
  final double? shrinkLabel;
  final Key? labelKey;
  final dynamic title;
  final VoidCallback? onPressed;
  final Color? backgroundColor;
  final Color? borderColor, shadowColor;
  final double? borderWidth;
  final Color? titleColor;
  final double? fontSize;
  final FontWeight? fontWeight;
  final double? height;
  final double? width;
  final double? radius;
  final double? elevation;
  final EdgeInsetsGeometry? padding;
  final EdgeInsetsGeometry? paddingButton;
  final bool isLoading;
  final bool isFittedBox;
  final AlignmentGeometry? beginGradient;
  final AlignmentGeometry? endGradient;
  final List<Color>? backgroundColors;
  final Color? cLoadingColor;

  @override
  Widget build(BuildContext context) {
    final height = this.height ?? size?.height;
    final fontSize = this.fontSize ?? size?.fontSize;
    final paddingButton = this.paddingButton ?? (size == null ? null : EdgeInsets.symmetric(horizontal: size!.padding.w));
    return Container(
      height: height?.h ?? 45.h,
      width: width?.w ?? ScreenUtil().screenWidth,
      padding: padding ?? context.paddingZero(),
      decoration: BoxDecoration(
        gradient: backgroundColors != null
            ? LinearGradient(
                colors: backgroundColors!,
                begin: beginGradient ?? Alignment.topLeft,
                end: endGradient ?? Alignment.bottomRight,
              )
            : null,
        borderRadius:
            BorderRadius.circular(radius?.r ?? (ScreenUtil().screenWidth).r),
      ),
      child: ElevatedButton(
        style: ElevatedButton.styleFrom(
          overlayColor: ColorManager.transparent,
          padding: paddingButton,
          minimumSize: Size(
            width?.w ?? ScreenUtil().screenWidth,
            height?.h ?? 50.h,
          ),
          maximumSize: Size(
            width?.w ?? ScreenUtil().screenWidth,
            height?.h ?? 50.h,
          ),
          shape: RoundedRectangleBorder(
            side: BorderSide(
              width: borderWidth ?? 1.0,
              color: borderColor ?? ColorManager.transparent,
            ),
            borderRadius: BorderRadius.circular(
                radius?.r ?? (ScreenUtil().screenWidth).r),
          ),
          elevation: elevation ?? 0,
          shadowColor: ColorManager.transparent,
          backgroundColor: backgroundColors != null || null != null
              ? ColorManager.transparent
              : backgroundColor ?? ColorManager.primary,
        ),
        onPressed: onPressed,
        child: isLoading == true || title is! String || shrinkLabel == null ? _plainLabel(context, fontSize) : _hugLabel(context, fontSize ?? 16),
      ),
    );
  }

  Widget _plainLabel(BuildContext context, double? fontSize) {
    return FittedBox(
      alignment: alignment,
      fit: isFittedBox ? BoxFit.contain : BoxFit.none,
      child: isLoading == true
          ? AppLoading(color: cLoadingColor)
          : title is String
              ? TextWidget(title, key: labelKey, style: _style(context, fontSize))
              : title,
    );
  }

  TextStyle _style(BuildContext context, double? fontSize) => context.bodyMedium
      .copyWith(
        fontSize: fontSize?.sp ?? 16.sp,
        fontWeight: fontWeight ?? FontWeight.w600,
      )
      .colorExt(titleColor ?? ColorManager.buttonTextColor);

  /// The label at its natural size that shrinks into the width it gets, down to [shrinkLabel] sp (unscaled) and no further.
  Widget _hugLabel(BuildContext context, double fontSize) {
    final text = TextWidget.resolve(title as String);
    final style = _style(context, fontSize);
    final direction = Directionality.of(context);
    final floorWidth = (TextPainter(
      text: TextSpan(text: text, style: style.copyWith(fontSize: shrinkLabel!.sp, fontFamily: 'AppFont')),
      textDirection: direction,
      textScaler: TextScaler.noScaling,
    )..layout())
        .width;
    final label = FittedBox(
      alignment: alignment,
      fit: BoxFit.scaleDown,
      child: TextWidget(title, key: labelKey, style: style),
    );

    return LayoutBuilder(
      builder: (context, box) => box.maxWidth >= floorWidth
          ? label
          : OverflowBox(
              maxWidth: floorWidth,
              child: SizedBox(width: floorWidth, child: label),
            ),
    );
  }
}

class _SolidButton extends StatelessWidget {
  const _SolidButton({
    super.key,
    required this.title,
    required this.onTap,
    this.buttonColor,
    this.borderColor,
    this.borderWidth,
    this.titleColor,
    this.titleSize,
    this.height,
    this.width,
    this.radius,
    this.buttonColorList,
    this.border,
    this.style,
    this.borderRadius,
    this.isLoading = false,
    this.padding,
    this.fontWeight,
    this.widget,
  });

  final String title;
  final VoidCallback onTap;
  final Color? buttonColor;
  final Widget? widget;
  final Color? borderColor;
  final double? borderWidth;
  final Color? titleColor;
  final double? titleSize;
  final double? height;
  final double? width;
  final double? radius;
  final bool isLoading;
  final EdgeInsetsGeometry? padding;
  final FontWeight? fontWeight;
  final BorderRadiusGeometry? borderRadius;
  final List<Color>? buttonColorList;
  final BoxBorder? border;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: width?.w ?? MediaQuery.sizeOf(context).width,
      height: height?.w ?? MediaQuery.sizeOf(context).height,
      decoration: BoxDecoration(
        border: border,
        borderRadius: borderRadius ?? BorderRadius.circular(radius?.r ?? 30.r),
        gradient: buttonColorList != null
            ? LinearGradient(
                colors: buttonColorList!,
              )
            : null,
      ),
      child: ElevatedButton(
        style: ElevatedButton.styleFrom(
          padding: padding ?? EdgeInsets.zero,
          shape: RoundedRectangleBorder(
            side: BorderSide(
              width: borderWidth ?? 1.0,
              color: borderColor ?? ColorManager.transparent,
            ),
            borderRadius:
                borderRadius ?? BorderRadius.circular(radius?.r ?? 30.r),
          ),
          elevation: 0.0,
          shadowColor: ColorManager.transparent,
          backgroundColor: buttonColor ??
              (buttonColorList == null && null == null
                  ? ColorManager.primary
                  : ColorManager.transparent),
        ),
        onPressed: isLoading ? null : onTap,
        child: isLoading
            ? const AppLoading()
            : widget ??
                FittedBox(
                  child: TextWidget(
                    title,
                    style: style ??
                        context.bodyMedium
                            .copyWith(
                              fontSize: titleSize?.sp ?? 8.sp,
                              fontWeight: fontWeight ?? FontWeight.w600,
                            )
                            .colorExt(
                                titleColor ?? ColorManager.buttonTextColor),
                  ),
                ),
      ),
    );
  }
}

class _PlainButton extends StatelessWidget {
  const _PlainButton({
    super.key,
    required this.onTap,
    this.content,
    this.fontSize,
    this.fontWeight,
    this.fontColor,
    this.backgroundColor,
    this.padding,
  });
  final VoidCallback onTap;
  final dynamic content;
  final double? fontSize;
  final FontWeight? fontWeight;
  final Color? fontColor;
  final WidgetStateProperty<Color?>? backgroundColor;
  final WidgetStatePropertyAll<EdgeInsetsGeometry?>? padding;
  @override
  Widget build(BuildContext context) {
    return TextButton(
      style:  ButtonStyle(
          backgroundColor:backgroundColor,
        padding:padding?? const WidgetStatePropertyAll(EdgeInsets.zero),
      ),
      
      onPressed: onTap,
      child: content is String
          ? TextWidget(
              content,
              style: context.bodyMedium.copyWith(
                fontSize: fontSize?.sp,
                fontWeight: fontWeight,
                color: fontColor,
              ),
            )
          :content
    );
  }
}


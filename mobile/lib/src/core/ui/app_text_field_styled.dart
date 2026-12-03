part of 'app_text_field.dart';

class _StyledTextField extends StatelessWidget {
  const _StyledTextField(
    this.hintText, {
    super.key,
    this.controller,
    this.keyboardType = TextInputType.text,
    this.hintStyle,
    this.isPassword = false,
    this.onChanged,
    this.focusNode,
    this.border,
    this.validator,
    this.prefixIcon,
    this.prefixColor,
    this.suffixIcon,
    this.onPressed,
    this.initialValue,
    this.suffixColor,
    this.fillColor,
    this.textInputAction,
    this.maxLines = 1,
    this.readOnly = false,
    this.onTap,
    this.enabledBorder,
    this.focusedBorder,
    this.errorBorder,
    this.focusedErrorBorder,
    this.contentPadding,
    this.maxLength,
    this.showMaxLength,
    this.hintTextDirection,
    this.textSize,
    this.cursorColor,
    this.textColor,
    this.isTappedOutside = true,
    this.minLines,
    this.onSubmitted,
    this.label,
    this.suffixIconConstraints,
    this.onEditingComplete,
    this.inputFormatters,
    this.autofocus,
    this.autocorrect = true,
    this.enableSuggestions = true,
  });

  final TextEditingController? controller;
  final TextDirection? hintTextDirection;
  final List<TextInputFormatter>? inputFormatters;
  final TextInputType keyboardType;
  final TextStyle? hintStyle;
  final String? hintText;
  final Color? prefixColor;
  final Color? fillColor;
  final FocusNode? focusNode;
  final bool isPassword;
  final bool? autofocus;
  final bool autocorrect;
  final bool enableSuggestions;
  final dynamic prefixIcon;
  final dynamic suffixIcon;
  final Color? suffixColor;
  final VoidCallback? onPressed;
  final Function(String?)? onChanged;
  final void Function()? onEditingComplete;
  final String? Function(String?)? validator;
  final String? initialValue;
  final TextInputAction? textInputAction;
  final int maxLines;
  final int? minLines;
  final bool readOnly;
  final VoidCallback? onTap;
  final InputBorder? border;
  final InputBorder? enabledBorder;
  final InputBorder? focusedBorder;
  final InputBorder? errorBorder;
  final InputBorder? focusedErrorBorder;
  final EdgeInsetsGeometry? contentPadding;
  final Color? cursorColor;
  final Color? textColor;
  final int? maxLength;
  final bool? showMaxLength;
  final double? textSize;
  final bool isTappedOutside;
  final void Function(String)? onSubmitted;
  final dynamic label;
  final BoxConstraints? suffixIconConstraints;
  @override
  Widget build(BuildContext context) {
    return TextFormField(
      onEditingComplete: onEditingComplete,
      autovalidateMode: AutovalidateMode.onUserInteraction,
      onTapOutside: isTappedOutside == true
          ? (_) {
              FocusScope.of(context).unfocus();
            }
          : null,
      autofocus: autofocus ?? false,
      initialValue: initialValue,
      controller: controller,
      keyboardType: keyboardType,
      inputFormatters: inputFormatters,
      autocorrect: autocorrect,
      enableSuggestions: enableSuggestions,
      obscureText: isPassword,
      onChanged: onChanged,
      validator: validator,
      focusNode: focusNode,
      maxLines: maxLines,
      minLines: minLines ?? 1,
      textInputAction: textInputAction,
      cursorColor: cursorColor ?? ColorManager.textPrimary,
      buildCounter: (
        BuildContext context, {
        required int currentLength,
        required bool isFocused,
        required int? maxLength,
      }) {
        return showMaxLength == null
            ? null
            : Text(
                '$currentLength/$maxLength',
                style: context.bodyMedium.w500.colorExt(
                    AppRole.textSecondary.withValues(alpha: 0.85)),
              );
      },
      maxLength: maxLength,
      style: context.bodyMedium
          .copyWith(
              color: textColor ?? ColorManager.textPrimary,
              fontWeight: FontWeight.w500)
          .size(textSize ?? 14),
      onFieldSubmitted: onSubmitted,
      textDirection: hintTextDirection,
      decoration: InputDecoration(
        label: label,
        hintTextDirection: hintTextDirection,
        contentPadding: contentPadding ??
            context.paddingSymmetric(horizontal: 20, vertical: 5),
        hintText: tr(hintText ?? ""),
        hintStyle: hintStyle ??
            context.bodyLarge.colorExt(
              ColorManager.secondaryText,
            ),
        counterStyle: context.bodyMedium.colorExt(AppRole.textSecondary),
        filled: true,
        fillColor: fillColor ?? ColorManager.transparent,
        prefixIcon: (prefixIcon != null)
            ? (prefixIcon is IconData)
                ? Icon(
                    prefixIcon,
                    size: 10.h,
                    color: prefixColor ?? ColorManager.iconColor,
                  )
                : (prefixIcon is String)
                    ? ImageWidget(
                        boxFit: BoxFit.contain,
                        image: prefixIcon,
                        color: prefixColor ?? ColorManager.iconColor,
                        height: 1.h,
                        width: 1.w,
                      )
                    : prefixIcon
            : null,
        suffixIconConstraints: suffixIconConstraints,
        suffixIcon: (suffixIcon != null)
            ? IconButton(
                onPressed: onPressed,
                padding: EdgeInsets.zero,
                style: IconButton.styleFrom(),
                icon: (suffixIcon is IconData)
                    ? Icon(
                        suffixIcon,
                        size: 20.h,
                        color: suffixColor ?? ColorManager.iconColor,
                      )
                    : (suffixIcon is String)
                        ? ImageWidget(
                            image: suffixIcon,
                            height: 20.h,
                            width: 20.w,
                          )
                        : suffixIcon,
              )
            : null,
        border: border,
        enabledBorder: enabledBorder ?? _noneIfAsked(context),
        focusedBorder: focusedBorder ?? _noneIfAsked(context),
        errorBorder: errorBorder,
        focusedErrorBorder: focusedErrorBorder,
      ),
      readOnly: readOnly,
      onTap: onTap,
    );
  }

  /// A caller that asks for no border (`border: InputBorder.none`) gets no line while the field is idle and while it has focus. The app theme gives
  /// both states an edge, and an InputDecoration takes the theme's value for every border the caller did not name, so naming [border] alone
  /// is not enough. A border the caller names for a state still wins.
  ///
  /// What it gets is the theme's outline without its line, not a bare `InputBorder.none`: the border is also the shape the field's fill is
  /// painted in, and a caller that fills its field (a white message box inside a box of its own with rounded corners) would
  /// get the fill as a plain rectangle, square corners over the rounded box.
  InputBorder? _noneIfAsked(BuildContext context) {
    if (border != InputBorder.none) return null;
    final themed = Theme.of(context).inputDecorationTheme.enabledBorder;
    return themed is OutlineInputBorder ? themed.copyWith(borderSide: BorderSide.none) : InputBorder.none;
  }
}

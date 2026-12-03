import 'package:general/src/core/index.dart';

part 'app_search_field.dart';
part 'app_text_field_styled.dart';

/// The one text field: 52 dp, 1.5 dp border that never changes width (so focus
/// does not jump), the strong border at rest (3:1), the focus ring (the accent, deeper when it is pale) plus a soft halo on focus, danger border and an
/// icon line on error, sunken fill when disabled. Validation starts after the
/// first blur and then follows every change. [errorText] forces the error state.
class AppTextField extends StatefulWidget {
  const AppTextField({
    super.key,
    this.controller,
    this.label,
    this.hint,
    this.helper,
    this.errorText,
    this.validator,
    this.keyboardType = TextInputType.text,
    this.textInputAction,
    this.isPassword = false,
    this.enabled = true,
    this.readOnly = false,
    this.autofocus = false,
    this.maxLines = 1,
    this.maxLength,
    this.prefix,
    this.suffix,
    this.focusNode,
    this.inputFormatters,
    this.autocorrect = true,
    this.enableSuggestions = true,
    this.onChanged,
    this.onSubmitted,
    this.onTap,
  }) : isSearch = false,
       compact = false,
       overHeader = false,
       onClose = null,
       isPin = false;

  /// A one-time code: digits only, [length] long, centred with wide spacing.
  AppTextField.pin({
    super.key,
    this.controller,
    int length = 6,
    this.label,
    this.errorText,
    this.validator,
    this.focusNode,
    this.autofocus = false,
    this.onChanged,
    this.onSubmitted,
  }) : hint = null,
       helper = null,
       keyboardType = TextInputType.number,
       textInputAction = TextInputAction.done,
       isPassword = false,
       enabled = true,
       readOnly = false,
       maxLines = 1,
       maxLength = length,
       prefix = null,
       suffix = null,
       inputFormatters = [FilteringTextInputFormatter.digitsOnly],
       autocorrect = true,
       enableSuggestions = true,
       onTap = null,
       isSearch = false,
       compact = false,
       overHeader = false,
       onClose = null,
       isPin = true;

  const AppTextField._search({
    this.controller,
    this.hint,
    this.focusNode,
    this.onChanged,
    this.onSubmitted,
    this.autofocus = false,
    this.compact = false,
    this.overHeader = false,
    this.onClose,
  }) : label = null,
       helper = null,
       errorText = null,
       validator = null,
       keyboardType = TextInputType.text,
       textInputAction = TextInputAction.search,
       isPassword = false,
       enabled = true,
       readOnly = false,
       maxLines = 1,
       maxLength = null,
       prefix = null,
       suffix = null,
       inputFormatters = null,
       autocorrect = true,
       enableSuggestions = true,
       onTap = null,
       isSearch = true,
       isPin = false;

  /// A field whose borders, fill, text and hint the caller sets (a themed screen's own look); [hintText] is a localisation key or plain text.
  static Widget styled(
    String? hintText, {
    Key? key,
    TextEditingController? controller,
    TextInputType keyboardType = TextInputType.text,
    TextStyle? hintStyle,
    bool isPassword = false,
    Function(String?)? onChanged,
    FocusNode? focusNode,
    InputBorder? border,
    String? Function(String?)? validator,
    dynamic prefixIcon,
    Color? prefixColor,
    dynamic suffixIcon,
    VoidCallback? onPressed,
    String? initialValue,
    Color? suffixColor,
    Color? fillColor,
    TextInputAction? textInputAction,
    int maxLines = 1,
    bool readOnly = false,
    VoidCallback? onTap,
    InputBorder? enabledBorder,
    InputBorder? focusedBorder,
    InputBorder? errorBorder,
    InputBorder? focusedErrorBorder,
    EdgeInsetsGeometry? contentPadding,
    int? maxLength,
    bool? showMaxLength,
    TextDirection? hintTextDirection,
    double? textSize,
    Color? cursorColor,
    Color? textColor,
    bool isTappedOutside = true,
    int? minLines,
    void Function(String)? onSubmitted,
    dynamic label,
    BoxConstraints? suffixIconConstraints,
    void Function()? onEditingComplete,
    List<TextInputFormatter>? inputFormatters,
    bool? autofocus,
    bool autocorrect = true,
    bool enableSuggestions = true,
  }) =>
      _StyledTextField(
        hintText,
        key: key,
        controller: controller,
        keyboardType: keyboardType,
        hintStyle: hintStyle,
        isPassword: isPassword,
        onChanged: onChanged,
        focusNode: focusNode,
        border: border,
        validator: validator,
        prefixIcon: prefixIcon,
        prefixColor: prefixColor,
        suffixIcon: suffixIcon,
        onPressed: onPressed,
        initialValue: initialValue,
        suffixColor: suffixColor,
        fillColor: fillColor,
        textInputAction: textInputAction,
        maxLines: maxLines,
        readOnly: readOnly,
        onTap: onTap,
        enabledBorder: enabledBorder,
        focusedBorder: focusedBorder,
        errorBorder: errorBorder,
        focusedErrorBorder: focusedErrorBorder,
        contentPadding: contentPadding,
        maxLength: maxLength,
        showMaxLength: showMaxLength,
        hintTextDirection: hintTextDirection,
        textSize: textSize,
        cursorColor: cursorColor,
        textColor: textColor,
        isTappedOutside: isTappedOutside,
        minLines: minLines,
        onSubmitted: onSubmitted,
        label: label,
        suffixIconConstraints: suffixIconConstraints,
        onEditingComplete: onEditingComplete,
        inputFormatters: inputFormatters,
        autofocus: autofocus,
        autocorrect: autocorrect,
        enableSuggestions: enableSuggestions,
      );

  final bool isSearch;

  /// Search only: transparent, 30 dp tall, outlined; for dark sheets.
  final bool compact;

  /// Search only: the field lies on the theme's header (not on a page or a sheet): a see-through white fill with a thin white edge, and the ink of the header's bar, so the
  /// header (a colour or a picture) shows through it. Without a header behind it the field is drawn as always.
  final bool overHeader;

  /// Search only: when set the X is always shown; it clears the text and then calls this (closes the bar).
  final VoidCallback? onClose;
  final bool isPin;
  final TextEditingController? controller;
  final String? label;
  final String? hint;
  final String? helper;
  final String? errorText;
  final String? Function(String?)? validator;
  final TextInputType keyboardType;
  final TextInputAction? textInputAction;

  /// Obscures the text and shows a reveal toggle.
  final bool isPassword;
  final bool enabled;
  final bool readOnly;
  final bool autofocus;
  final int maxLines;
  final int? maxLength;

  /// A 20 dp icon or widget at the start / end of the field.
  final Widget? prefix;
  final Widget? suffix;
  final FocusNode? focusNode;
  final List<TextInputFormatter>? inputFormatters;
  final bool autocorrect;
  final bool enableSuggestions;
  final ValueChanged<String>? onChanged;
  final ValueChanged<String>? onSubmitted;
  final VoidCallback? onTap;

  @override
  State<AppTextField> createState() => _AppTextFieldState();
}

class _AppTextFieldState extends State<AppTextField> {
  late bool _hidden = widget.isPassword;
  late final FocusNode _ownNode = FocusNode();
  late final TextEditingController _ownCtrl = TextEditingController();
  TextEditingController get _ctrl => widget.controller ?? _ownCtrl;
  bool _focused = false;
  bool _touched = false;
  String? _validatorError;

  FocusNode get _node => widget.focusNode ?? _ownNode;

  @override
  void initState() {
    super.initState();
    _node.addListener(_onFocus);
    if (widget.isSearch) _ctrl.addListener(_onText);
  }

  void _onText() {
    if (mounted) setState(() {});
  }

  void _onFocus() {
    if (!mounted) return;
    setState(() {
      if (_focused && !_node.hasFocus) _touched = true;
      _focused = _node.hasFocus;
    });
  }

  @override
  void dispose() {
    _node.removeListener(_onFocus);
    if (widget.isSearch) _ctrl.removeListener(_onText);
    _ownNode.dispose();
    _ownCtrl.dispose();
    super.dispose();
  }

  bool get _onHeader => widget.isSearch && widget.overHeader && BackgroundImgWidget.hasChosenHeaderBand;

  double get _radius => widget.isSearch ? AppRadius.full : AppRadius.md;

  Color _idleBorder(Color error) => widget.compact
      ? AppRole.borderStrong
      : (_onHeader ? ThemeHeader.searchEdge : (widget.isSearch ? ColorManager.transparent : error));

  /// The edge the field shows now: what the decorator picks for the state, worked out here so that the border can paint it on the very frame the state
  /// changes (the decorator blends one border into the next over ~170 ms and shows the old one on the first frame).
  Color _edgeNow() {
    if (!widget.enabled) return widget.isSearch && !widget.compact ? ColorManager.transparent : AppRole.border;
    if ((widget.errorText ?? _validatorError) != null) return AppRole.danger;
    if (_focused) return _onHeader ? PageHeaderPaint.barInk : (widget.isSearch ? AppRole.focusRingOnSunken : AppRole.focusRing);
    return _idleBorder(AppRole.borderStrong);
  }

  /// The soft ring of a focused field with no error (not a search field).
  Color? _ringNow() => widget.enabled && _focused && (widget.errorText ?? _validatorError) == null && !widget.isSearch ? AppRole.accentSoft : null;

  OutlineInputBorder _border(Color color) => _FieldBorder(
    borderRadius: BorderRadius.circular(_radius.r),
    borderSide: BorderSide(color: color, width: 1.5),
    edgeNow: _edgeNow,
    ringNow: _ringNow,
  );

  @override
  Widget build(BuildContext context) {
    final String? error = widget.errorText ?? _validatorError;
    final bool hasError = error != null;
    final Color borderColor = hasError ? AppRole.danger : AppRole.borderStrong;
    final Widget? suffix =
        widget.isSearch
            ? (_ctrl.text.isEmpty && widget.onClose == null
                ? null
                : IconButton(
                  padding: widget.compact ? EdgeInsets.zero : null,
                  onPressed: () {
                    _ctrl.clear();
                    widget.onChanged?.call('');
                    widget.onClose?.call();
                  },
                  icon: Container(
                    width: 28.w,
                    height: 28.w,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(shape: BoxShape.circle, color: AppRole.border),
                    child: AppSvgIcon(AppSvg.close, size: 16, color: AppRole.textPrimary),
                  ),
                ))
            : widget.isPassword
            ? IconButton(
              onPressed: () => setState(() => _hidden = !_hidden),
              icon: Icon(
                _hidden
                    ? Icons.visibility_off_outlined
                    : Icons.visibility_outlined,
                size: 20.h,
                color: ColorManager.iconColor,
              ),
            )
            : widget.suffix;
    final multi = widget.maxLines > 1 && !widget.isPassword;

    final field = TextFormField(
        controller: _ctrl,
        focusNode: _node,
        enabled: widget.enabled,
        readOnly: widget.readOnly,
        autofocus: widget.autofocus,
        obscureText: _hidden,
        keyboardType: widget.keyboardType,
        textInputAction: widget.textInputAction,
        inputFormatters: widget.inputFormatters,
        autocorrect: widget.autocorrect,
        enableSuggestions: widget.enableSuggestions,
        minLines: multi ? 4 : 1,
        maxLines: widget.isPassword ? 1 : widget.maxLines,
        maxLength: widget.maxLength,
        validator: widget.validator == null
            ? null
            : (v) {
                final e = widget.validator!(v);
                if (e != _validatorError) {
                  WidgetsBinding.instance.addPostFrameCallback((_) {
                    if (mounted) setState(() => _validatorError = e);
                  });
                }
                // Returned as is so Form.validate() sees the failure; the
                // line below the field is drawn here, not by TextFormField.
                return e;
              },
        autovalidateMode:
            _touched ? AutovalidateMode.always : AutovalidateMode.disabled,
        onChanged: widget.onChanged,
        onFieldSubmitted: widget.onSubmitted,
        onTap: widget.onTap,
        onTapOutside: (_) => _node.unfocus(),
        textAlign: widget.isPin ? TextAlign.center : TextAlign.start,
        cursorColor: _onHeader ? PageHeaderPaint.barInk : (widget.isSearch ? AppRole.focusRingOnSunken : AppRole.focusRing),
        style: context.bodyLarge.w500
            .colorExt(
              _onHeader ? PageHeaderPaint.barInk : (widget.enabled ? AppRole.textPrimary : AppRole.textSecondary),
            )
            .copyWith(letterSpacing: widget.isPin ? 8 : null),
        decoration: InputDecoration(
          hintText: widget.hint == null ? null : tr(widget.hint!),
          hintStyle: context.bodyLarge.colorExt(_onHeader ? PageHeaderPaint.barInk.withValues(alpha: 0.75) : AppRole.textSecondary),
          counterText: widget.maxLength == null ? '' : null,
          errorStyle: const TextStyle(fontSize: 0, height: 0),
          filled: true,
          fillColor: _onHeader
              ? ThemeHeader.searchFill
              : widget.compact
              ? ColorManager.transparent
              : (widget.enabled && !widget.isSearch)
              ? AppRole.surface
              : AppRole.surfaceSunken,
          constraints: BoxConstraints(
            minHeight: (widget.compact ? 30 : (widget.isSearch ? 48 : (multi ? 96 : 52))).h,
          ),
          contentPadding: EdgeInsetsDirectional.symmetric(
            horizontal: widget.compact ? AppSpace.md.w : AppSpace.lg.w,
            vertical: widget.compact ? AppSpace.xs.h : AppSpace.md.h,
          ),
          isDense: widget.compact,
          prefixIcon:
              widget.isSearch
                  ? AppSvgIcon(AppSvg.search, size: 20, color: _onHeader ? PageHeaderPaint.barInk : ColorManager.iconColor)
                  : widget.prefix == null
                  ? null
                  : IconTheme(
                    data: IconThemeData(
                      size: 20.h,
                      color: ColorManager.iconColor,
                    ),
                    child: widget.prefix!,
                  ),
          suffixIcon: suffix,
          prefixIconConstraints: widget.compact
              ? BoxConstraints(minWidth: 32.w, minHeight: 30.h)
              : null,
          suffixIconConstraints: widget.compact
              ? BoxConstraints(minWidth: 32.w, minHeight: 30.h)
              : null,
          border: _border(_idleBorder(borderColor)),
          enabledBorder: _border(_idleBorder(borderColor)),
          // A field that is off keeps the quiet hairline: a disabled control is exempt from the 3:1 an idle one meets.
          disabledBorder: _border(widget.isSearch && !widget.compact ? ColorManager.transparent : AppRole.border),
          // The soft ring of a focused field is painted by the border itself, round the input box and nothing else: a shadow round the whole
          // TextFormField also took the line the decorator keeps for a helper or an error under the box (a filled strip under the field).
          focusedBorder: _border(hasError ? AppRole.danger : (_onHeader ? PageHeaderPaint.barInk : (widget.isSearch ? AppRole.focusRingOnSunken : AppRole.focusRing))),
          errorBorder: _border(AppRole.danger),
          focusedErrorBorder: _border(AppRole.danger),
        ),
      );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        if (widget.label != null) ...[
          AppFieldLabel(widget.label!),
          6.hBox,
        ],
        field,
        if (hasError) ...[
          AppSpace.xs.hBox,
          Row(
            children: [
              Icon(Icons.error_outline, size: 16.h, color: AppRole.dangerText),
              AppSpace.xs.wBox,
              Expanded(
                child: TextWidget(
                  error,
                  style: context.bodySmall
                      .copyWith(fontWeight: FontWeight.w500)
                      .colorExt(AppRole.dangerText),
                ),
              ),
            ],
          ),
        ] else if (widget.helper != null) ...[
          AppSpace.xs.hBox,
          TextWidget(
            widget.helper!,
            style: context.bodySmall.colorExt(AppRole.textSecondary),
          ),
        ],
      ],
    );
  }
}

/// The small bold caption over a field, also used for fields the kit does not draw (a picture slot).
class AppFieldLabel extends StatelessWidget {
  const AppFieldLabel(this.text, {super.key});

  final String text;

  @override
  Widget build(BuildContext context) => TextWidget(
        text,
        style: context.bodyMedium
            .copyWith(fontSize: 13.sp, fontWeight: FontWeight.w600)
            .colorExt(AppRole.textPrimary),
      );
}

/// The border of an [AppTextField]: an outline that paints the field's edge for the state the field is in NOW ([edgeNow]) instead of the colour it was made
/// with, and the soft focus ring ([ringNow], 3 outside the edge) when the field has one. The decorator blends one border into the next over ~170 ms and on the
/// first frame of that it paints the old one, so an error edge arrived a frame late; asking the field for the colour at paint time makes it immediate.
/// The ring is drawn by the border so that it hugs the input box: it is not part of the box the decorator keeps for the helper or error line under it, which
/// a shadow round the whole TextFormField was (a filled strip under the field). [borderSide] keeps the colour the border is made for (it is what the tests and
/// the decorator's own comparison read).
class _FieldBorder extends OutlineInputBorder {
  const _FieldBorder({super.borderRadius, super.borderSide, this.edgeNow, this.ringNow});

  final Color Function()? edgeNow;
  final Color? Function()? ringNow;

  static const double _spread = 3;

  @override
  OutlineInputBorder copyWith({BorderSide? borderSide, BorderRadius? borderRadius, double? gapPadding}) => _FieldBorder(
    borderRadius: borderRadius ?? this.borderRadius,
    borderSide: borderSide ?? this.borderSide,
    edgeNow: edgeNow,
    ringNow: ringNow,
  );

  @override
  ShapeBorder? lerpFrom(ShapeBorder? a, double t) => this;

  @override
  ShapeBorder? lerpTo(ShapeBorder? b, double t) => b;

  @override
  void paint(Canvas canvas, Rect rect, {double? gapStart, double gapExtent = 0.0, double gapPercentage = 0.0, TextDirection? textDirection}) {
    final Color? soft = ringNow?.call();
    if (soft != null) {
      final RRect box = borderRadius.toRRect(rect);
      canvas.drawPath(Path()..fillType = PathFillType.evenOdd..addRRect(box.inflate(_spread))..addRRect(box), Paint()..color = soft);
    }
    final Color now = edgeNow?.call() ?? borderSide.color;
    final OutlineInputBorder drawn = OutlineInputBorder(borderRadius: borderRadius, borderSide: borderSide.copyWith(color: now), gapPadding: gapPadding);
    drawn.paint(canvas, rect, gapStart: gapStart, gapExtent: gapExtent, gapPercentage: gapPercentage, textDirection: textDirection);
  }
}

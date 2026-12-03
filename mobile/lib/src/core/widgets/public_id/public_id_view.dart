
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/index.dart';

/// The ONLY place a user's public ID is drawn: every screen that shows one goes through here.
///
/// - the ordinary "ID: 1234567" line;
/// - the line a filler of the public ID place draws for the user's [extras], or
///   the one a screen gives with [lineBuilder].
///
/// Up to 10 characters; longer text scales down, never overflows.
class PublicIdView extends StatelessWidget {
  const PublicIdView({
    super.key,
    required this.value,
    this.extras,
    this.lineBuilder,
    this.copyable = true,
    this.animate = true,
    this.textStyle,
    this.plainColor,
    this.mainAxisAlignment,
    this.surface,
    this.inChip = false,
  });

  final String value;

  /// The kept fields of the user the ID belongs to, for the line a filler of the public ID place draws.
  final UserExtras? extras;

  /// The line to draw instead of the ordinary one, given the line style; null draws the ordinary line.
  final Widget? Function(TextStyle lineStyle)? lineBuilder;

  final bool copyable;

  /// False in list rows and cards: the look (color) stays, the motion does
  /// not, so a long list never owns a subscription per row.
  final bool animate;

  /// Overrides the default look of the ordinary line: its size and weight and, when the style carries one, its colour.
  final TextStyle? textStyle;

  /// Color of the ordinary line and its copy icon; it wins over the colour in [textStyle]. With neither, the line is the secondary text.
  final Color? plainColor;

  final MainAxisAlignment? mainAxisAlignment;

  /// What the value sits on, when it is not the app's card surface (a screen
  /// that paints its own).
  final Color? surface;

  /// Drawn inside an identity chip: a filler of the public ID place draws no capsule of its own.
  final bool inChip;

  static const double _lineHeight = 1.2;
  static const double _iconSmall = 14;
  static const double _iconLarge = 18;
  static const double _iconLargeFrom = 15.5;

  void _copy(BuildContext context) {
    Clipboard.setData(ClipboardData(text: value));
    AppToast.success(context, StringManager.theTextHasBeenCopied.tr());
  }

  @override
  Widget build(BuildContext context) {
    final alignment = mainAxisAlignment ?? MainAxisAlignment.center;
    final fallback = Theme.of(context)
        .textTheme
        .labelMedium!
        .copyWith(fontSize: 12.sp);
    final given = textStyle ?? fallback;
    final ink = plainColor ?? textStyle?.color;
    final size = given.fontSize ?? 12.sp;
    // The line is 1.2x the font: a multiplier, never pixels.
    final shared = given.copyWith(
      height: _lineHeight,
      fontFeatures: const [FontFeature.tabularFigures()],
    );

    final iconSize = size >= _iconLargeFrom ? _iconLarge : _iconSmall;
    final icon = copyable
        ? Padding(
            padding: EdgeInsetsDirectional.only(start: AppSpace.xs.w),
            child: Icon(
              Icons.copy,
              size: iconSize,
              color: ink ??
                  AppRole.textSecondary.withValues(alpha: 0.70),
            ),
          )
        : null;

    final kept = extras;
    final special = lineBuilder?.call(shared) ??
        (kept == null
            ? null
            : PublicIds.line(PublicIdLine(
                value: value,
                extras: kept,
                lineStyle: shared,
                animate: animate,
                plainColor: ink,
                surface: surface,
                inChip: inChip,
              )));
    final Widget text = special ??
        TextWidget(
          StringManager.idWithValue.tr(namedArgs: {'id': value}),
          isTranslate: false,
          style: shared.copyWith(
            color: ink ?? ColorManager.secondaryText,
          ),
        );

    return GestureDetector(
      onTap: copyable ? () => _copy(context) : null,
      behavior: HitTestBehavior.opaque,
      child: LayoutBuilder(
        builder: (context, constraints) {
          final fitted = FittedBox(fit: BoxFit.scaleDown, child: text);
          final body = constraints.hasBoundedWidth
              ? Flexible(child: fitted)
              : ConstrainedBox(
                  constraints: BoxConstraints(maxWidth: 150.w),
                  child: fitted,
                );
          // Start-aligned, the line is only as wide as its text: a full-width Row inside a Wrap or a chip
          // painted a wide bar under the ID. Center/end keep filling, they need the width to place the text.
          return Row(
            mainAxisSize: alignment == MainAxisAlignment.start
                ? MainAxisSize.min
                : MainAxisSize.max,
            mainAxisAlignment: alignment,
            children: [body, if (icon != null) icon],
          );
        },
      ),
    );
  }
}

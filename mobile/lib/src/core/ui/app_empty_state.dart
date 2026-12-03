import 'package:general/src/core/index.dart';

/// The one "nothing here / something failed" panel: a quiet picture, a title, an optional
/// message and an optional action. An empty list has no action of its own (the screen refreshes by pulling down);
/// give [actionLabel] and [onAction] only for a real call to action ("add the first post").
/// [AppErrorView] and the offline and ban cases are the same panel with the right picture and wording.
/// [accentColor] pins the panel to the theme-independent palette.
class AppEmptyState extends StatelessWidget {
  const AppEmptyState({
    super.key,
    this.title,
    this.message,
    this.icon,
    this.actionLabel,
    this.onAction,
    this.iconSize,
    this.titleStyle,
    this.messageStyle,
    this.accentColor,
    this.danger = false,
    this.circled = false,
    this.art,
    this.primaryAction = false,
    this.fullWidthAction = false,
    this.quietIcon = AppSvg.empty,
  });

  /// Localisation key or text. Defaults to "no data yet".
  final String? title;

  /// Localisation key or text; hidden when null or empty.
  final String? message;

  /// A Material icon drawn instead of the kit's quiet picture (a blocked account); null draws [AppQuietDisc] with [AppSvg.empty].
  final IconData? icon;

  /// The action is drawn only when both this and [onAction] are given.
  final String? actionLabel;
  final VoidCallback? onAction;
  final double? iconSize;
  final TextStyle? titleStyle;
  final TextStyle? messageStyle;
  final Color? accentColor;

  /// Draws the icon and title in the danger colour (a blocked account).
  final bool danger;

  /// Puts the icon on a soft accent disc (a quiet first-run state).
  final bool circled;

  /// A picture (an illustration the caller builds) drawn instead of the icon, at its own size.
  final Widget? art;

  /// Draws the action as the filled primary button instead of the quiet outlined one (a first-run call to action).
  final bool primaryAction;

  /// Stretches the action to the full width instead of hugging its label (a failed load whose only way out is the retry); the look stays [primaryAction]'s.
  final bool fullWidthAction;

  /// The kit icon on the quiet disc when there is no [icon] and no [art].
  final AppSvg quietIcon;

  /// Below this height the panel is drawn compact (a short sheet or tab).
  static const double compactBelow = 360;

  @override
  Widget build(BuildContext context) {
    final pinned = accentColor != null;
    // A pinned panel reads the fixed-dark inks, which are light: on the light look's surface they vanish (1.2:1), so
    // they are held to 4.5:1 on the surface the look puts them on, and the quiet line is the same ink faded as far as it still reads.
    final Color primary = pinned
        ? ColorManager.readableInk(AppRole.fixedDarkText, [AppRole.surface])
        : AppRole.textPrimary;
    final Color secondary = !pinned
        ? AppRole.textSecondary
        : primary == AppRole.fixedDarkText
            ? ColorManager.readableInk(AppRole.fixedDarkTextSecondary, [AppRole.surface])
            : ColorManager.fadedInk(primary, over: [AppRole.surface]);
    final text = message;
    final glyph = icon;
    final label = actionLabel;
    return LayoutBuilder(builder: (context, box) {
    final bool compact = box.hasBoundedHeight && box.maxHeight < compactBelow;
    final double pad = (compact ? AppSpace.sm : AppSpace.xl).h;
    return Padding(
      padding: EdgeInsets.fromLTRB(AppSpace.lg.w, pad, AppSpace.lg.w, pad),
      // Above the middle, not on it: a centred panel leaves a big hole over and under it and reads as lost.
      child: Align(
        alignment: const Alignment(0, -0.35),
        // Last resort in a sheet shorter than even the compact panel: it shrinks instead of overflowing.
        child: FittedBox(
          fit: BoxFit.scaleDown,
          child: ConstrainedBox(
          constraints: BoxConstraints(maxWidth: box.hasBoundedWidth ? box.maxWidth - 2 * AppSpace.lg.w : double.infinity),
          child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (art != null) ...[
              art!,
              AppSpace.lg.hBox,
            ] else if (glyph == null) ...[
              AppQuietDisc(quietIcon, compact: compact),
              (compact ? AppSpace.sm : AppSpace.lg).hBox,
            ] else if (circled)
              Container(
                padding: EdgeInsets.all(AppSpace.xl.w),
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: AppRole.accentSoft,
                ),
                child: Icon(
                  glyph,
                  size: iconSize?.h ?? 52.h,
                  color: AppRole.accentText,
                ),
              )
            else
              Icon(
                glyph,
                size: iconSize?.h ?? 90.h,
                color: danger ? AppRole.danger : secondary,
              ),
            if (art == null && glyph != null && circled) AppSpace.lg.hBox,
            TextWidget(
              tr(title ?? StringManager.noDataYet),
              textAlign: TextAlign.center,
              style:
                  titleStyle ??
                  context.bodyLarge.size(21).w600.colorExt(
                    danger ? AppRole.dangerText : primary,
                  ),
            ),
            if (text != null && text.isNotEmpty) ...[
              AppSpace.xs.hBox,
              TextWidget(
                tr(text),
                textAlign: TextAlign.center,
                style:
                    messageStyle ??
                    context.bodyMedium.size(14).copyWith(color: secondary, height: 1.35),
              ),
            ],
            if (onAction != null && label != null) ...[
              (AppSpace.xl + AppSpace.md).hBox,
              ConstrainedBox(
                constraints: BoxConstraints(minWidth: 160.w),
                child: Align(
                  heightFactor: 1,
                  child: AppButton(
                    label: label,
                    onPressed: onAction!,
                    variant: primaryAction ? AppButtonVariant.primary : AppButtonVariant.secondary,
                    expand: fullWidthAction,
                  ),
                ),
              ),
            ],
          ],
        ),
        ),
        ),
      ),
    );
    });
  }
}

/// A failed request: a message and a "Try again" button when [onRetry] is given (the one place a button beats pulling down:
/// the failure may have left nothing to pull).
/// [offline] swaps the wording and icon for a lost connection.
class AppErrorView extends StatelessWidget {
  const AppErrorView({
    super.key,
    this.message,
    this.onRetry,
    this.offline = false,
    this.iconSize,
    this.titleStyle,
    this.messageStyle,
    this.accentColor,
  });

  /// The error view for a failed request, read from its [FailureKind]: a lost connection gets the offline wording, any other
  /// failure shows its own translated [NetworkFailureX.message]. The one way a screen turns a [NetworkExceptions] into an error panel.
  factory AppErrorView.failure(
    NetworkExceptions failure, {
    Key? key,
    VoidCallback? onRetry,
    double? iconSize,
    TextStyle? titleStyle,
    TextStyle? messageStyle,
    Color? accentColor,
  }) {
    final network = failure.kind == FailureKind.network;
    final text = failure.message;
    return AppErrorView(
      key: key,
      offline: network,
      message: network || text.isEmpty ? null : text,
      onRetry: onRetry,
      iconSize: iconSize,
      titleStyle: titleStyle,
      messageStyle: messageStyle,
      accentColor: accentColor,
    );
  }

  final String? message;
  final VoidCallback? onRetry;
  final bool offline;
  final double? iconSize;
  final TextStyle? titleStyle;
  final TextStyle? messageStyle;
  final Color? accentColor;

  @override
  Widget build(BuildContext context) {
    return AppEmptyState(
      quietIcon: AppSvg.cloudOff,
      title:
          offline
              ? StringManager.noConnection
              : StringManager.someWrong,
      message:
          message ??
          (offline
              ? StringManager.unableToConnect
              : StringManager.couldNotLoad),
      actionLabel: onRetry == null ? null : StringManager.tryAgain.tr(),
      onAction: onRetry,
      iconSize: iconSize,
      titleStyle: titleStyle,
      messageStyle: messageStyle,
      accentColor: accentColor,
    );
  }
}

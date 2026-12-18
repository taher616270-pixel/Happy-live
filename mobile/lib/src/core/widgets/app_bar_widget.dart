import 'package:general/src/core/index.dart';

class AppBarWidget extends StatelessWidget implements PreferredSizeWidget {
  const AppBarWidget({
    super.key,
    this.title = '',
    this.isShowBack = true,
    this.backgroundColor,
    this.shadow = Colors.transparent,
    this.titleStyle,
    this.iconColor,
    this.iconLasted,
    this.height,
    this.actions,
    this.onLeadingPressed,
    this.centerTitle = true,
    this.titleSpacing,
  });

  final dynamic title;
  final bool isShowBack;
  final Color? backgroundColor;
  final TextStyle? titleStyle;
  final Color? iconColor;
  final Color? shadow;
  final Widget? iconLasted;
  final List<Widget>? actions;
  final double? height;
  final Future<void> Function()? onLeadingPressed;
  final bool centerTitle;
  final double? titleSpacing;

  /// A bar left to the page's own colour (none given, or the page's own tone named by a screen that used to spell it out) is the shared top bar: the panel's header role, or
  /// the header of the named theme chosen: one source for every page. A bar with a colour of its own (a transparent one over a band, an accent one) stays as it was drawn.
  bool get _wearsPageTone => backgroundColor == null || backgroundColor == AppRole.page || backgroundColor == AppRole.pageAlt;

  Widget? _back(BuildContext context, Color color) => isShowBack == false
      ? null
      : IconButton(
          onPressed: () async {
            if (onLeadingPressed != null) {
              await onLeadingPressed!();
            } else {
              Navigator.pop(context);
            }
          },
          style: IconButton.styleFrom(padding: context.paddingZero(), backgroundColor: Colors.transparent),
          icon: BackChevron(size: 20.5.h, color: color),
        );

  @override
  Widget build(BuildContext context) {
    // Over the app's one header (an AppScaffold with a theme chosen) the bar never has a colour of its own: it is the shared see-through bar whatever a screen asked for.
    if (_wearsPageTone || ThemeHeaderScope.of(context)) {
      // the ink is the header's, whatever a screen wrote for its own page tone (iconColor and the colour of titleStyle are ignored here)
      final ink = PageHeaderPaint.barInk;
      return AppTopBar(
        height: height,
        automaticallyImplyLeading: isShowBack,
        leading: _back(context, ink),
        centerTitle: centerTitle,
        titleSpacing: titleSpacing,
        title: title is String ? title as String : null,
        titleStyle: titleStyle,
        titleWidget: title is String ? null : title as Widget?,
        actions: actions ?? [iconLasted ?? const SizedBox()],
      );
    }
    return AppBar(
      toolbarHeight: height,
      automaticallyImplyLeading: isShowBack,
      elevation: 1,
      scrolledUnderElevation: 1,
      shadowColor: shadow,
      backgroundColor: backgroundColor ?? AppRole.page,
      leading: _back(context, iconColor ?? AppRole.textPrimary),
      centerTitle: centerTitle,
      titleSpacing: titleSpacing,
      title: (title is String)
          ? TextWidget(
              title,
              style: titleStyle ??
                  context.titleLarge.w600
                      .size(16)
                      .colorExt(AppRole.textPrimary),
            )
          : title,
      actions: actions ??
          [
            iconLasted ?? const SizedBox(),
          ],
    );
  }

  @override
  Size get preferredSize =>
      height == null ? AppBar().preferredSize : Size.fromHeight(height ?? 0);
}

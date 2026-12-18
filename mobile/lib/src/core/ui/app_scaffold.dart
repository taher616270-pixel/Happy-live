import 'package:general/src/core/index.dart';

/// The page of a screen: background, top bar and bottom slots in one place, instead of a raw
/// `Scaffold` + `AppBar`. With [fixedDark] the page is dark in both themes (a player, a camera, a
/// viewer): the bar, the fill and the status-bar icons use the fixed dark roles. Everything you
/// put in the [body] of a fixed-dark page must read [AppRole.fixedDarkText] and friends, because
/// the active palette stays light in the light theme.
class AppScaffold extends StatelessWidget {
  const AppScaffold({
    super.key,
    required this.body,
    this.title,
    this.titleWidget,
    this.leading,
    this.actions = const [],
    this.showAppBar = true,
    this.fixedDark = false,
    this.backgroundColor,
    this.bottomNavigationBar,
    this.floatingActionButton,
    this.resizeToAvoidBottomInset,
    this.extendBodyBehindAppBar = false,
    this.appBar,
    this.headerMode = HeaderMode.inner,
  });

  final Widget body;

  /// Plain bar title; [titleWidget] wins when both are given.
  final String? title;
  final Widget? titleWidget;
  final Widget? leading;
  final List<Widget> actions;
  final bool showAppBar;
  final bool fixedDark;

  /// Overrides the page fill (null reads the palette page, or the fixed dark page).
  final Color? backgroundColor;
  final Widget? bottomNavigationBar;
  final Widget? floatingActionButton;
  final bool? resizeToAvoidBottomInset;
  final bool extendBodyBehindAppBar;

  /// A ready-made bar (a conversation header, a tabs bar) used instead of the plain one; [title], [leading] and [actions] are then ignored.
  final PreferredSizeWidget? appBar;

  /// [HeaderMode.main] only for the pages of the bottom tabs (the big header that melts into the page); every other page wears the small clean one.
  final HeaderMode headerMode;

  @override
  Widget build(BuildContext context) {
    final Color bg = backgroundColor ?? (fixedDark ? AppRole.fixedDarkBg : ColorManager.scaffoldBg);
    // A named theme (or a header file the panel uploaded) paints ONE header behind the page and its bar; the bar is then see-through over it.
    final headed = !fixedDark && showAppBar && BackgroundImgWidget.hasChosenHeaderBand && !ThemeHeaderScope.of(context);
    final PreferredSizeWidget? bar = !showAppBar
        ? null
        : appBar ?? AppTopBar(
            title: title,
            titleWidget: titleWidget,
            leading: leading,
            actions: actions,
            fixedDark: fixedDark,
          );
    final scaffold = Scaffold(
      backgroundColor: headed ? ColorManager.transparent : bg,
      extendBodyBehindAppBar: extendBodyBehindAppBar,
      resizeToAvoidBottomInset: resizeToAvoidBottomInset,
      appBar: bar,
      body: body,
      bottomNavigationBar: bottomNavigationBar,
      floatingActionButton: floatingActionButton,
    );
    final page = !headed
        ? scaffold
        : ColoredBox(
            color: bg,
            child: Stack(
              children: [
                // main: the fade starts below the bar AND what hangs under it (tabs). inner: the header is the status bar and the toolbar only, with a clean edge; tabs, search and content sit on the page colour.
                Positioned(
                  top: 0,
                  left: 0,
                  right: 0,
                  child: headerMode == HeaderMode.main
                      ? ThemeHeader(fadeTo: bg, solidUntil: ThemeHeader.barReach(context, bar))
                      : ThemeHeader.inner(reach: ThemeHeader.toolbarReach(context, bar)),
                ),
                ThemeHeaderScope(child: scaffold),
              ],
            ),
          );
    if (!fixedDark) return page;
    return AnnotatedRegion<SystemUiOverlayStyle>(value: SystemUiOverlayStyle.light, child: page);
  }
}

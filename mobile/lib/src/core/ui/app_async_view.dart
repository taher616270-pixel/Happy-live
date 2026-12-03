import 'package:general/src/core/index.dart';

/// Picks what a request shows: [AppLoading] while it loads, [AppErrorView]
/// (or its offline form) on failure, a blocked-account panel, [AppEmptyState]
/// (or [childEmpty]) when there is nothing, and [child] otherwise. An empty result draws no button (the screen refreshes
/// by pulling down); [buttonTitle] with [onTap] adds a real call to action. [onTap] alone is the retry of the error forms.
/// [accentColor] pins the states to the theme-independent palette.
class AppAsyncView extends StatelessWidget {
  const AppAsyncView({
    super.key,
    required this.reqState,
    this.childEmpty,
    required this.title,
    required this.subTitle,
    this.onTap,
    this.onRefresh,
    this.isBlock,
    this.buttonTitle,
    this.titleStyle,
    this.subTitleStyle,
    this.isLoadingCenter,
    this.isNeedLoadingWidget = true,
    this.accentColor,
    required this.child,
  });

  final RequestState reqState;
  final Widget child;
  final Widget? childEmpty;
  final String? isBlock;
  final String? buttonTitle;
  final String title, subTitle;
  final VoidCallback? onTap;

  /// A pull down on the empty, error and offline panels calls this (or [onTap] when this is null); they fill the space and stay pullable. Null leaves them as plain panels.
  final Future<void> Function()? onRefresh;
  final TextStyle? titleStyle;
  final TextStyle? subTitleStyle;
  final bool? isNeedLoadingWidget;
  final bool? isLoadingCenter;
  final Color? accentColor;

  /// A screen that sent only [onTap] (its reload) is pullable too: the pull calls it and ends at once, until the screen sends its own [onRefresh].
  Future<void> Function()? get _pull => onRefresh ?? (onTap == null ? null : () async => onTap!());

  Widget _pullable(Widget panel) {
    final pull = _pull;
    return pull == null ? panel : AppPullable(onRefresh: pull, color: accentColor, child: panel);
  }

  @override
  Widget build(BuildContext context) {
    if (reqState.isLoading) {
      if (isNeedLoadingWidget == false) return child;
      return isLoadingCenter ?? false
          ? AppLoading.panel(color: accentColor)
          : AppLoading(color: accentColor);
    }
    if (reqState.isError) {
      return _pullable(AppErrorView(
        message: isBlock,
        onRetry: onTap,
        titleStyle: titleStyle,
        messageStyle: subTitleStyle,
        accentColor: accentColor,
      ));
    }
    if (reqState.isOffline) {
      return _pullable(AppErrorView(
        offline: true,
        onRetry: onTap,
        titleStyle: titleStyle,
        messageStyle: subTitleStyle,
        accentColor: accentColor,
      ));
    }
    if (reqState.userBan) {
      return _pullable(AppEmptyState(
        icon: Icons.block,
        title: title,
        danger: true,
        titleStyle: titleStyle,
      ));
    }
    if (reqState.isEmpty) {
      return childEmpty ??
          _pullable(AppEmptyState(
            title: title,
            message: subTitle,
            onAction: buttonTitle == null ? null : onTap,
            actionLabel: buttonTitle,
            titleStyle: titleStyle,
            messageStyle: subTitleStyle,
            accentColor: accentColor,
          ));
    }
    return child;
  }
}

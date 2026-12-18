import 'package:general/src/core/index.dart';

/// One action icon of a header (call, search, menu): an icon button in the ink of the bar.
class AppHeaderAction extends StatelessWidget {
  const AppHeaderAction({super.key, required this.icon, required this.onPressed, required this.semanticLabel});

  final IconData icon;
  final VoidCallback? onPressed;
  final String semanticLabel;

  @override
  Widget build(BuildContext context) =>
      AppIconButton(icon: icon, onPressed: onPressed, semanticLabel: semanticLabel, color: AppRole.onBar);
}

/// The top bar of a conversation (a chat, a group, a channel): the back arrow, a picture, the title with an optional small
/// mark beside it, a line under it, and action icons at the end. [onTap] covers the whole title block (picture, title and
/// line). The fill and ink come from [AppRole.bar] / [AppRole.onBar], so it reads in the light and the dark theme and
/// follows a buyer's header colour. Give it to [AppScaffold.appBar]. It knows nothing about what the conversation is.
class AppConversationHeader extends StatelessWidget implements PreferredSizeWidget, HasToolbarExtent {
  const AppConversationHeader({
    super.key,
    required this.title,
    this.subtitle,
    this.avatar,
    this.titleMark,
    this.onTap,
    this.actions = const [],
    this.leading,
  });

  final String title;

  /// The line under the title (members, last seen, typing).
  final String? subtitle;

  /// The picture, drawn at its own size (use the kit avatar or an avatar ring).
  final Widget? avatar;

  /// A small mark beside the title (an [AppMiniLabel]).
  final Widget? titleMark;
  final VoidCallback? onTap;

  /// Action icons at the end; use [AppHeaderAction].
  final List<Widget> actions;

  /// Replaces the automatic back arrow.
  final Widget? leading;

  @override
  double get toolbarExtent => kToolbarHeight;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  @override
  Widget build(BuildContext context) {
    final paint = PageHeaderPaint.current();
    final Color ink = paint?.ink ?? AppRole.onBar;
    final Widget titleRow = Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Flexible(
          child: Text(
            title,
            key: const ValueKey('conversation_title'),
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppText.title(context, color: ink),
          ),
        ),
        if (titleMark != null) ...[SizedBox(width: AppSpace.xs.w), titleMark!],
      ],
    );
    final Widget block = Row(
      children: [
        if (avatar != null) ...[avatar!, SizedBox(width: AppSpace.md.w)],
        Expanded(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              titleRow,
              if (subtitle != null)
                Text(
                  subtitle!,
                  key: const ValueKey('conversation_subtitle'),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: AppText.caption(context, color: ink.withValues(alpha: 0.72)),
                ),
            ],
          ),
        ),
      ],
    );
    return AppBar(
      backgroundColor: paint != null ? ColorManager.transparent : AppRole.bar,
      flexibleSpace: paint == null || ThemeHeaderScope.of(context) ? null : SizedBox.expand(child: DecoratedBox(key: const ValueKey('page_header_fill'), decoration: BoxDecoration(gradient: paint.gradient))),
      systemOverlayStyle: paint?.overlay,
      foregroundColor: ink,
      iconTheme: IconThemeData(color: ink),
      elevation: 0,
      scrolledUnderElevation: 0,
      leading: leading,
      titleSpacing: 0,
      title: InkWell(key: const ValueKey('conversation_header_tap'), onTap: onTap, child: block),
      actions: [...actions, SizedBox(width: AppSpace.xs.w)],
    );
  }
}

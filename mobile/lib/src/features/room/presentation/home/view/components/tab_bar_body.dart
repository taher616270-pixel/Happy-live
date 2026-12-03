part of 'package:general/src/features/room/presentation/home/view/home_page.dart';

class _TabBarBody extends StatelessWidget {
  const _TabBarBody({required this.controller, required this.views});

  final TabController controller;
  final List<HomeTabView> views;

  /// The ink of the page header (the one every top bar reads): the named theme's, else the panel's bar ink.
  static Color get _headerInk => (PageHeaderPaint.of(ColorManager.palette.isDark ? Brightness.dark : Brightness.light))?.ink ?? AppRole.onBar;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        AppSpace.xs.wBox,
        Expanded(
          child: AppHeaderTabBar(
            controller: controller,
            color: _headerInk,
            tabs: [
              for (final v in views)
                AppHeaderTab(
                  label: v.titleKey.tr(),
                  tag: v.tagKey?.tr(),
                ),
            ],
          ),
        ),
        HomeActionsRow(
          color: _headerInk,
          size: 24.5.h,
          skin: homeTabSkin,
        ),
        AppIconButton(
          onPressed: () {
            Navigator.pushNamed(context, Routes.searchScreen);
          },
          icon: Icons.search,
          size: 24.5.h,
          color: _headerInk,
          semanticLabel: StringManager.search.tr(),
        ),
      ],
    );
  }
}

part of '../mall_page.dart';

class _MallTabBar extends StatelessWidget {
  final TabController controller;
  final List<StoreShelf> tabs;

  const _MallTabBar({required this.controller, required this.tabs});

  @override
  Widget build(BuildContext context) {
    // no fill of its own: the tabs sit on the page colour under the small header
    return Container(
      color: ColorManager.transparent,
      child: AppTabBar(
        controller: controller,
        isScrollable: true,
        onTap: (index) {
          di<MallBloc>().add(ChangeAppBarUIMallEvent(index: controller.index));
        },
        tabs: [
          for (final tab in tabs)
            Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
              child: Text(tab.label.tr()),
            ),
        ],
      ),
    );
  }
}

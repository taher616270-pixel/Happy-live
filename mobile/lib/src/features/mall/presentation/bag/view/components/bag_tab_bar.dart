part of '../bag_page.dart';

/// The bag's tabs: the same kit bar as the store's (`_MallTabBar`), with the same text, scrolling and line, so the two screens are one look.
class BagTabBar extends StatelessWidget {
  final TabController controller;
  final List<BagEntry> entries;

  const BagTabBar({required this.controller, required this.entries, super.key});

  @override
  Widget build(BuildContext context) {
    return Container(
      color: ColorManager.transparent,
      child: AppTabBar(
        controller: controller,
        isScrollable: true,
        tabs: [
          for (final entry in entries)
            Padding(
              padding: EdgeInsets.symmetric(horizontal: AppSpace.sm.w),
              child: Text((entry.tab?.label ?? entry.section!.title).tr()),
            ),
        ],
      ),
    );
  }
}

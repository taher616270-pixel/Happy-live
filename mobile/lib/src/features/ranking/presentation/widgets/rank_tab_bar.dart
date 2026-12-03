import 'package:general/src/core/index.dart';

/// The boards' tab row under the title, in both skins. It is written over a picture, so it is the kit's `onMedia` kind: no band, no box, the page shows through; the words read on the dark veil of the page.
class TopTabBar extends StatelessWidget {
  final TabController controller;

  /// Translation keys of the boards, in screen order.
  final List<String> titleKeys;
  const TopTabBar({
    required this.controller,
    required this.titleKeys,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 32.h,
      child: AppTabBar(
        kind: AppTabKind.onMedia,
        controller: controller,
        isScrollable: true,
        tabs: [for (final key in titleKeys) Text(key.tr())],
      ),
    );
  }
}

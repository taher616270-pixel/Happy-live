import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/core/index.dart';

class TabBarAgency extends StatefulWidget {
  const TabBarAgency({
    super.key,
    required this.controller,
    required this.isOwner,
  });

  final TabController? controller;

  /// مالك الوكالة أو أدمنها. تُحسب في الشاشة الأب مرة واحدة.
  final bool isOwner;

  @override
  State<TabBarAgency> createState() => _TabBarAgencyState();
}

class _TabBarAgencyState extends State<TabBarAgency> {
  late final ValueNotifier<int> selectedIndexNotifier;

  @override
  void initState() {
    super.initState();
    selectedIndexNotifier = ValueNotifier<int>(widget.controller!.index);
    widget.controller!.addListener(_onTabChanged);
  }

  /// الشاشة الأب بتعيد إنشاء الـTabController لما عدد التابات يتغيّر (حالة
  /// المستخدم بتوصل بعد اللود)، فلازم الاستماع ينتقل للكنترولر الجديد — وإلا
  /// فضلنا مستمعين لواحد متخلَّص منه والمؤشّر ما يتحدّثش.
  @override
  void didUpdateWidget(covariant TabBarAgency oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.controller != widget.controller) {
      oldWidget.controller?.removeListener(_onTabChanged);
      widget.controller?.addListener(_onTabChanged);
      selectedIndexNotifier.value = widget.controller?.index ?? 0;
    }
  }

  void _onTabChanged() {
    if (!mounted) return;
    selectedIndexNotifier.value = widget.controller?.index ?? 0;
  }

  @override
  void dispose() {
    widget.controller?.removeListener(_onTabChanged);
    selectedIndexNotifier.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<int>(
      valueListenable: selectedIndexNotifier,
      builder: (context, value, _) {
        return Row(
          children: [
            AppTabBar(
              controller: widget.controller,
              isScrollable: true,
              tabs: [
                // العام (Public) أولًا، ثم مركز المضيف — بترتيب أطفال TabBarView نفسه.
                // [isOwner] بتيجي محسوبة من الشاشة (مالك وكالة أو أدمنها) وهي
                // نفسها مصدر عدد التابات وأطفال TabBarView؛ المضيف العضو يشوف
                // «مركز المضيف» بس.
                if (widget.isOwner)
                  Text(
                    AgencyStrings.public.tr().toUpperCase(),
                  ),
                Text(AgencyStrings.hostCenter.tr().toUpperCase()),
                if (widget.isOwner)
                  Text(
                    AgencyStrings.target.tr().toUpperCase(),
                  ),
              ],
            ),
           ],
        );
      },
    );
  }
}

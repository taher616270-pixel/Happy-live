import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/ui/ui.dart';

class _Host extends StatefulWidget {
  const _Host({required this.index});
  final int index;
  @override
  State<_Host> createState() => _HostState();
}

class _HostState extends State<_Host> with SingleTickerProviderStateMixin {
  late final TabController c = TabController(length: 5, vsync: this, initialIndex: widget.index);
  @override
  void dispose() {
    c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        body: AppHeaderTabBar(
          controller: c,
          color: Colors.black,
          tabs: const [
            AppHeaderTab(label: 'All chats'),
            AppHeaderTab(label: 'Unread', tag: '3'),
            AppHeaderTab(label: 'Groups'),
            AppHeaderTab(label: 'Channels'),
            AppHeaderTab(label: 'Status'),
          ],
        ),
      );
}

void main() {
  for (final dir in [TextDirection.ltr, TextDirection.rtl]) {
    testWidgets('AppHeaderTabBar: the last, selected tab is fully on screen ($dir)', (tester) async {
      await tester.pumpWidget(ScreenUtilInit(
        designSize: const Size(375, 812),
        builder: (_, __) => MaterialApp(
          builder: (c, w) => Directionality(textDirection: dir, child: w!),
          home: const _Host(index: 4),
        ),
      ));
      await tester.pumpAndSettle();
      final screen = tester.view.physicalSize / tester.view.devicePixelRatio;
      final r = tester.getRect(find.text('Status'));
      expect(r.left, greaterThanOrEqualTo(0), reason: '$r');
      expect(r.right, lessThanOrEqualTo(screen.width), reason: '$r');
    });
  }
}

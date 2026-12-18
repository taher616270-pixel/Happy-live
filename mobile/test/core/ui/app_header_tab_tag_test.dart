// A tab's tag sits beside the word in its own width: it never covers the last letter, and the word stays where it is
// whether the tag is there or not. Both directions.
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/ui/app_tab_bar.dart';

Widget _host(TextDirection d, String? tag) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        builder: (c, w) => Directionality(textDirection: d, child: w!),
        home: Scaffold(
          body: DefaultTabController(
            length: 2,
            child: AppHeaderTabBar(color: Colors.black, tabs: [
              const AppHeaderTab(label: 'first'),
              AppHeaderTab(label: 'second', tag: tag),
            ]),
          ),
        ),
      ),
    );

void main() {
  for (final d in TextDirection.values) {
    testWidgets('tag does not overlap the word and the word does not move ($d)', (t) async {
      await t.pumpWidget(_host(d, null));
      // The word's gap to the tab before it, so a scroll offset of the bar cannot hide a shift.
      double gap() {
        final first = t.getRect(find.text('first'));
        final second = t.getRect(find.text('second'));
        return d == TextDirection.ltr ? second.left - first.right : first.left - second.right;
      }

      final bare = gap();
      await t.pumpWidget(_host(d, 'NEW'));
      final word = t.getRect(find.text('second'));
      final tag = t.getRect(find.text('NEW'));
      expect(gap(), closeTo(bare, 0.01), reason: 'the word is where it was without the tag');
      if (d == TextDirection.ltr) {
        expect(tag.left, greaterThanOrEqualTo(word.right));
      } else {
        expect(tag.right, lessThanOrEqualTo(word.left));
      }
    });
  }
}

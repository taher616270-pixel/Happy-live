// A start-aligned ID line is as wide as its text, so a background painted around it (a chip, a Wrap child) hugs it; the
// centered default still fills the width it is given, so the screens that rely on that keep their place.
import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/widgets/public_id/public_id_view.dart';

void main() {
  Future<double> widthIn(WidgetTester tester, PublicIdView view) async {
    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(
        home: Scaffold(
          body: Align(
            alignment: Alignment.topLeft,
            child: SizedBox(width: 800, child: Wrap(children: [Container(key: const Key('box'), child: view)])),
          ),
        ),
      ),
    ));
    await tester.pump();
    return tester.getSize(find.byKey(const Key('box'))).width;
  }

  testWidgets('start-aligned: the box hugs the text, far narrower than the room it is given', (tester) async {
    final w = await widthIn(
        tester, const PublicIdView(value: '1234567', animate: false, copyable: false, mainAxisAlignment: MainAxisAlignment.start));
    expect(w, lessThan(400));
  });

  testWidgets('centered default: still fills the width', (tester) async {
    final w = await widthIn(tester, const PublicIdView(value: '1234567', animate: false, copyable: false));
    expect(w, 800);
  });
}

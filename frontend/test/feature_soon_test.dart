import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:happy_live/widgets/feature_soon.dart';

void main() {
  testWidgets('Every unavailable feature shows exactly جاري تفعيل الميزة',
      (tester) async {
    await tester.pumpWidget(
        MaterialApp(home: Scaffold(body: Builder(builder: (context) {
      return TextButton(
          onPressed: () => showFeatureSoon(context, name: 'المتجر'),
          child: const Text('افتح'));
    }))));
    await tester.tap(find.text('افتح'));
    await tester.pump();
    expect(find.text('جاري تفعيل الميزة'), findsOneWidget);
    expect(find.text('جاري تفعيل ميزة المتجر'), findsNothing);
    await tester.pump(const Duration(seconds: 5));
  });
}

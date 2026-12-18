import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/widgets/cache/cache_image_widget.dart';
import 'package:general/src/core/widgets/cover_placeholder.dart';

void main() {
  testWidgets('draws its box with an icon, and the fallback builder makes the same widget', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Column(
          children: [
            const CoverPlaceholder(width: 100, height: 80, radius: 8),
            CoverPlaceholder.fallback(const ImageFallbackBox(width: 50, height: 40)),
          ],
        ),
      ),
    );
    expect(find.byType(CoverPlaceholder), findsNWidgets(2));
    expect(find.byIcon(Icons.door_front_door_rounded), findsNWidgets(2));
    expect(tester.getSize(find.byType(CoverPlaceholder).first), const Size(100, 80));
    expect(tester.getSize(find.byType(CoverPlaceholder).last), const Size(50, 40));
  });
}

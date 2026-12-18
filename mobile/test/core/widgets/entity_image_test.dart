// A person's picture is a circle; the picture of a thing (room, host agency, charge agency, family) is a rounded square
// whose corner is the same share of its side at every size.
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

Widget _host(Widget child) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Center(child: child))),
    );

BorderRadius _clip(WidgetTester tester) {
  final clip = tester.widget<ClipRRect>(find.descendant(of: find.byType(UserImage), matching: find.byType(ClipRRect)).first);
  return clip.borderRadius as BorderRadius;
}

void main() {
  testWidgets('person (default) is a circle: the corner is half the side', (tester) async {
    await tester.pumpWidget(_host(const UserImage(image: '', displayName: 'Ali', imageSize: 60)));
    expect(_clip(tester).topLeft.x, closeTo(30.r, 0.001));
  });

  testWidgets('entity is a rounded square: the corner is the token share of the side, at every size', (tester) async {
    for (final size in [40.0, 64.0, 120.0]) {
      await tester.pumpWidget(_host(EntityImage(image: '', name: 'Room', size: size)));
      final r = _clip(tester).topLeft.x;
      expect(r, closeTo(size * AppRadius.entityRatio, 0.001), reason: 'size $size');
      expect(r, lessThan(size / 2), reason: 'never a circle');
    }
  });

  testWidgets('the letters fallback of an entity is square too, not a circle', (tester) async {
    await tester.pumpWidget(_host(const EntityImage(image: '', name: 'Room', size: 80)));
    final initials = tester.widget<InitialsAvatar>(find.byType(InitialsAvatar));
    expect(initials.borderRadius?.topLeft.x, closeTo(80 * AppRadius.entityRatio, 0.001));
  });

  testWidgets('an explicit borderRadius still wins over the shape', (tester) async {
    await tester.pumpWidget(_host(UserImage(shape: AvatarShape.entity, image: '', displayName: 'x', imageSize: 60, borderRadius: BorderRadius.circular(3))));
    expect(_clip(tester).topLeft.x, 3);
  });
}

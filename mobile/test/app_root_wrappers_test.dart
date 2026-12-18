import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/slots.dart';

AppRootWrapper _wrap(String id, int order, String tag, {String? feature}) =>
    AppRootWrapper(
      id: id,
      order: order,
      feature: feature,
      wrap: (child) => Directionality(
        textDirection: TextDirection.ltr,
        child: Column(children: [Text(tag), Expanded(child: child)]),
      ),
    );

void main() {
  tearDown(() {
    AppFeatures.reset();
    appRootWrappers.clear();
  });

  group('wrapAppRoot', () {

    testWidgets('lowest order is outermost, a closed feature is skipped',
        (tester) async {
      appRootWrappers
        ..register(_wrap('inner', 20, 'inner'))
        ..register(_wrap('outer', 10, 'outer'))
        ..register(_wrap('off', 15, 'off', feature: 'switched_off'));
      AppFeatures.applyFromJson({'switched_off': {'enabled': false}});
      await tester.pumpWidget(wrapAppRoot(const SizedBox(key: Key('leaf'))));
      expect(find.text('off'), findsNothing);
      expect(find.byKey(const Key('leaf')), findsOneWidget);
      expect(tester.getTopLeft(find.text('outer')).dy,
          lessThan(tester.getTopLeft(find.text('inner')).dy));
      final outerAncestorOfInner = find.descendant(
        of: find.ancestor(of: find.text('outer'), matching: find.byType(Column)),
        matching: find.text('inner'),
      );
      expect(outerAncestorOfInner, findsOneWidget);
    });
  });
}

import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';

void main() {
  tearDown(Places.clear);

  PlaceWidgetBuilder text(String prefix) =>
      (context, args) => Text('$prefix${args['v']}', textDirection: TextDirection.ltr);

  testWidgets('an id picks that entry, none picks the first in order', (t) async {
    Places.register('x.badge', PlaceEntry(id: 'b', order: 2, data: {'builder': text('b')}));
    Places.register('x.badge', PlaceEntry(id: 'a', order: 1, data: {'builder': text('a')}));
    await t.pumpWidget(const PlaceView('x.badge', args: {'v': 1}));
    expect(find.text('a1'), findsOneWidget);
    await t.pumpWidget(const PlaceView('x.badge', id: 'b', args: {'v': 1}));
    expect(find.text('b1'), findsOneWidget);
  });

}

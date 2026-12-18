import 'package:flutter/widgets.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/message_skin.dart';
import 'package:general/src/core/base/places.dart';

void main() {
  tearDown(Places.clear);

  testWidgets('nobody fills the place: the message is drawn as it is', (tester) async {
    const child = SizedBox(key: Key('msg'));
    late Widget out;
    await tester.pumpWidget(Builder(builder: (context) {
      out = wrapMessageSkin(context, art: 'a.png', child: child);
      return out;
    }));
    expect(out, same(child));
  });

  testWidgets('an entry that wraps dresses the message with the art it was given', (tester) async {
    Places.register(
      messageSkinPlace,
      PlaceEntry(id: 'skin', data: {
        'wrap': (BuildContext c, String art, Widget child) => KeyedSubtree(key: Key('art:$art'), child: child),
      }),
    );
    await tester.pumpWidget(Builder(builder: (context) => wrapMessageSkin(context, art: 'a.png', child: const SizedBox(key: Key('msg')))));
    expect(find.byKey(const Key('art:a.png')), findsOneWidget);
    expect(find.byKey(const Key('msg')), findsOneWidget);
  });

  testWidgets('an entry without a wrap is skipped and the next one dresses it', (tester) async {
    Places.register(messageSkinPlace, const PlaceEntry(id: 'a', order: 1));
    Places.register(
      messageSkinPlace,
      PlaceEntry(id: 'b', order: 2, data: {
        'wrap': (BuildContext c, String art, Widget child) => KeyedSubtree(key: const Key('b'), child: child),
      }),
    );
    await tester.pumpWidget(Builder(builder: (context) => wrapMessageSkin(context, art: 'x', child: const SizedBox())));
    expect(find.byKey(const Key('b')), findsOneWidget);
  });
}

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/app.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/base/strip_queue.dart';
import 'package:general/src/core/bloc/layout_bloc.dart';
import 'package:general/src/core/widgets/overlay_strip_host.dart';
import 'package:get_it/get_it.dart';

/// The app-wide strip draws every registered renderer (each feeds its own
/// banners), and the strip queue's one item at a time goes to the renderer of
/// its kind only. Every banner of the app was lost from 10-27 to 11-30 when
/// the host drew a renderer only while the queue held an item of its kind,
/// which nobody ever pushed.
void main() {
  final di = GetIt.instance;

  setUp(() {
    di.registerSingleton<LayoutBloc>(LayoutBloc());
    NavObserver.currentRoute.value = '/somewhere';
  });

  tearDown(() async {
    await di<LayoutBloc>().close();
    await di.reset();
    stripRenderers.clear();
    stripGates.clear();
    StripQueue.clear();
  });

  Widget app({Widget? body}) => MaterialApp(
        home: OverlayStripHost(child: body ?? const Text('app-body')),
      );

  testWidgets('a renderer that draws its own banner is drawn with nothing in the queue', (tester) async {
    stripRenderers.register(StripRenderer(
      id: 'own',
      builder: (_, __, ___) => const Positioned(top: 10, left: 0, child: Text('own-banner')),
    ));

    await tester.pumpWidget(app());

    expect(StripQueue.current.value, isNull);
    expect(find.text('app-body'), findsOneWidget);
    expect(find.text('own-banner'), findsOneWidget);
  });

  testWidgets('the queue item goes to the renderer of its kind only; the others are drawn with none', (tester) async {
    final got = <String, StripItem?>{};
    for (final id in ['a', 'b']) {
      stripRenderers.register(StripRenderer(
        id: id,
        builder: (_, item, __) {
          got[id] = item;
          return Text('renderer-$id');
        },
      ));
    }

    StripQueue.push(const StripItem(id: 'a1', kind: 'a'));
    await tester.pumpWidget(app());

    expect(find.text('renderer-a'), findsOneWidget);
    expect(find.text('renderer-b'), findsOneWidget);
    expect(got['a']?.id, 'a1');
    expect(got.containsKey('b'), isTrue);
    expect(got['b'], isNull);

    StripQueue.dismissCurrent();
    await tester.pump();
    expect(got['a'], isNull, reason: 'its item ended: the renderer stays, with no item');
    expect(find.text('renderer-a'), findsOneWidget);
  });

  testWidgets('two queue items never show together: the second waits for the first (the 10-27 line)', (tester) async {
    final got = <String, String?>{};
    for (final id in ['a', 'b']) {
      stripRenderers.register(StripRenderer(
        id: id,
        builder: (_, item, __) {
          got[id] = item?.id;
          return const SizedBox();
        },
      ));
    }

    StripQueue.push(const StripItem(id: 'a1', kind: 'a'));
    StripQueue.push(const StripItem(id: 'b1', kind: 'b'));
    StripQueue.push(const StripItem(id: 'b1', kind: 'b'));
    await tester.pumpWidget(app());

    expect(got, {'a': 'a1', 'b': null});
    expect(StripQueue.waiting, 1, reason: 'the second copy of b1 is dropped');

    StripQueue.dismissCurrent();
    await tester.pump();
    expect(got, {'a': null, 'b': 'b1'});

    StripQueue.dismissCurrent();
    await tester.pump();
    expect(got, {'a': null, 'b': null});
  });

  testWidgets('an empty strip takes no room: the banner beside it is placed against the whole screen and a touch reaches the screen below', (tester) async {
    var taps = 0;
    stripRenderers.register(StripRenderer(
      id: 'empty',
      order: 1,
      builder: (_, __, ___) => const SizedBox(),
    ));
    stripRenderers.register(StripRenderer(
      id: 'banner',
      order: 2,
      builder: (_, __, ___) => const PositionedDirectional(
        start: 20,
        end: 20,
        top: 45,
        child: SizedBox(key: ValueKey('banner-box'), height: 40),
      ),
    ));

    await tester.pumpWidget(app(
      body: Center(
        child: TextButton(onPressed: () => taps++, child: const Text('below')),
      ),
    ));

    final screen = tester.getSize(find.byType(OverlayStripHost));
    final banner = tester.getRect(find.byKey(const ValueKey('banner-box')));
    expect(banner.width, screen.width - 40);
    expect(banner.left, 20);
    expect(banner.top, 45);

    await tester.tap(find.text('below'));
    expect(taps, 1);
  });

  testWidgets('a gated renderer is kept away where a strip gate blocks; an ungated one is still drawn', (tester) async {
    stripRenderers.register(StripRenderer(id: 'gated', builder: (_, __, ___) => const Text('gated')));
    stripRenderers.register(StripRenderer(id: 'open', gated: false, builder: (_, __, ___) => const Text('ungated')));
    stripGates.register(StripGate(id: 'quiet', blocks: (route) => route == '/quiet'));

    await tester.pumpWidget(app());
    expect(find.text('gated'), findsOneWidget);
    expect(find.text('ungated'), findsOneWidget);

    NavObserver.currentRoute.value = '/quiet';
    await tester.pump();
    expect(find.text('gated'), findsNothing);
    expect(find.text('ungated'), findsOneWidget);
  });

  testWidgets('an item of a kind nobody draws is skipped so the line keeps moving', (tester) async {
    var drawn = 0;
    stripRenderers.register(StripRenderer(
      id: 'known',
      builder: (_, item, __) {
        if (item != null) drawn++;
        return const SizedBox();
      },
    ));

    StripQueue.push(const StripItem(id: 'x', kind: 'nobody'));
    StripQueue.push(const StripItem(id: 'k', kind: 'known'));
    expect(StripQueue.current.value?.id, 'x');
    await tester.pumpWidget(app());

    await tester.pump();
    expect(StripQueue.current.value?.id, 'k');
    expect(StripQueue.waiting, 0);
    expect(drawn, greaterThan(0));
    StripQueue.clear();
  });
}

import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/widgets/connection_bar.dart';

Widget _app(Stream<bool> stream, {bool connected = true, Widget? extra}) {
  return ScreenUtilInit(
    designSize: const Size(400, 900),
    builder: (_, __) => MediaQuery(
      data: const MediaQueryData(size: Size(400, 900), padding: EdgeInsets.only(top: 30)),
      child: MaterialApp(
        home: ConnectionBarShell(
          connection: stream,
          initiallyConnected: connected,
          child: Scaffold(
            body: Column(
              children: [
                Builder(
                  builder: (c) => SizedBox(key: const Key('header'), height: 50, child: Text('top=${MediaQuery.paddingOf(c).top}')),
                ),
                if (extra != null) extra,
              ],
            ),
          ),
        ),
      ),
    ),
  );
}

void main() {
  testWidgets('offline: the strip takes its own row and the header starts below it, never under it', (tester) async {
    final c = StreamController<bool>.broadcast();
    addTearDown(c.close);
    await tester.pumpWidget(_app(c.stream));
    final before = tester.getTopLeft(find.byKey(const Key('header'))).dy;
    expect(find.byIcon(Icons.wifi_off), findsNothing);

    c.add(false);
    await tester.pump();
    final strip = tester.getRect(find.byIcon(Icons.wifi_off));
    final header = tester.getRect(find.byKey(const Key('header')));
    expect(find.byIcon(Icons.wifi_off), findsOneWidget);
    expect(header.top, greaterThanOrEqualTo(strip.bottom), reason: 'the header must not sit under the strip');
    expect(header.top, greaterThan(before));
    expect(find.text('top=0.0'), findsOneWidget, reason: 'the status-bar inset is spent by the strip');

    c.add(true);
    await tester.pump();
    await tester.pump();
    expect(find.byIcon(Icons.wifi_off), findsNothing);
    expect(tester.getTopLeft(find.byKey(const Key('header'))).dy, before);
  });

  testWidgets('a screen with its own connection bar hides the app-wide strip, and gives it back when it leaves', (tester) async {
    final c = StreamController<bool>.broadcast();
    addTearDown(c.close);
    final show = ValueNotifier<bool>(true);
    await tester.pumpWidget(_app(c.stream, connected: false, extra: ValueListenableBuilder<bool>(
      valueListenable: show,
      builder: (_, on, __) => on ? const OwnsConnectionBar(child: SizedBox(key: Key('room'))) : const SizedBox.shrink(),
    )));
    await tester.pump();
    await tester.pump();
    expect(find.byIcon(Icons.wifi_off), findsNothing);

    show.value = false;
    await tester.pump();
    await tester.pump();
    expect(find.byIcon(Icons.wifi_off), findsOneWidget);
  });
}

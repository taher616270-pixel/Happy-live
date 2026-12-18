import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/ui/ui.dart';

Widget _host(Widget child) => ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(home: Scaffold(body: Center(child: child))),
    );

void main() {
  tearDown(Places.clear);

  testWidgets('shows thumbnail, play button, title and owner; tap goes to the caller', (tester) async {
    var taps = 0;
    await tester.pumpWidget(_host(AppMediaShareCard(
      title: 'My reel',
      ownerName: 'Sara',
      thumbnail: const ColoredBox(color: Colors.blue),
      ownerAvatar: const ColoredBox(color: Colors.red),
      onTap: () => taps++,
    )));
    expect(find.byKey(const ValueKey('media_share_card_thumb')), findsOneWidget);
    expect(find.byKey(const ValueKey('media_share_card_play')), findsOneWidget);
    expect(find.text('My reel'), findsOneWidget);
    expect(find.text('Sara'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('media_share_card')));
    expect(taps, 1);
  });

  testWidgets('no play icon when asked, no owner row when there is no owner', (tester) async {
    await tester.pumpWidget(_host(const AppMediaShareCard(title: 'T', showPlay: false)));
    expect(find.byKey(const ValueKey('media_share_card_play')), findsNothing);
    expect(find.byKey(const ValueKey('media_share_card_owner')), findsNothing);
  });

  testWidgets('a card type owned by a feature is drawn by the chat renderer place inside a bare shell', (tester) async {
    var opened = '';
    Places.register(
      'chat.message_renderers',
      PlaceEntry(id: 'reel', feature: 'reel', data: {
        'builder': (BuildContext context, Map<String, Object?> view) => AppMessageShell(
              bare: true,
              mine: view['isMine'] == true,
              time: '3:36 PM',
              child: AppMediaShareCard(title: '${view['body']}', ownerName: 'Sara', onTap: () => opened = '${view['id']}'),
            ),
      }),
    );
    await tester.pumpWidget(_host(const PlaceView('chat.message_renderers', id: 'reel', args: {'id': '7', 'body': 'Hello reel', 'isMine': false})));
    expect(find.text('Hello reel'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('media_share_card')));
    expect(opened, '7');
  });
}

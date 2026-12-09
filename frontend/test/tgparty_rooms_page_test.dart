import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:happy_live/pages/tgparty_rooms_page.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

http.Response jsonResponse(Object value, [int status = 200]) =>
    http.Response.bytes(
      utf8.encode(jsonEncode(value)),
      status,
      headers: const {'content-type': 'application/json; charset=utf-8'},
    );

Map<String, dynamic> room(String id, String name,
        {String createdAt = '2026-12-08T00:00:00Z'}) =>
    {
      'id': id,
      'roomCode': id.toUpperCase(),
      'name': name,
      'description': 'وصف $name',
      'announcement': 'أهلاً بكم في $name',
      'imageUrl': '',
      'status': 'active',
      'membersCount': 12,
      'createdAt': createdAt,
    };

http.Client roomsClient(
    {List<Map<String, dynamic>>? popular, List<Map<String, dynamic>>? newest}) {
  return MockClient((request) async {
    final path = request.url.path;
    if (path.endsWith('/rooms/recommended')) {
      return jsonResponse({
        'ok': true,
        'rooms': popular ??
            [
              room('r1', 'الأولى'),
              room('r2', 'الثانية'),
              room('r3', 'الثالثة'),
              room('r4', 'الرابعة')
            ]
      });
    }
    if (path.endsWith('/rooms/mine')) {
      return jsonResponse({'ok': true, 'room': null}, 200);
    }
    if (path.endsWith('/explore/banners')) {
      return jsonResponse({'ok': true, 'banners': []}, 200);
    }
    if (path.endsWith('/rooms')) {
      return jsonResponse({
        'ok': true,
        'rooms': newest ?? [room('new1', 'غرفة حديثة')]
      });
    }
    return jsonResponse({'ok': false}, 404);
  });
}

Widget host(Widget child) => MaterialApp(home: child);

void main() {
  testWidgets(
      'Popular keeps TGParty tabs, podium, row cards and opens a real room',
      (tester) async {
    Map<String, dynamic>? opened;
    await tester.pumpWidget(host(TGPartyRoomsPage(
      accessToken: 'token',
      apiBase: 'https://test.local/api/v1',
      httpClient: roomsClient(),
      rankAnimations: false,
      onOpenRoom: (value) => opened = value,
    )));
    await tester.pumpAndSettle();

    expect(find.text('أنا'), findsOneWidget);
    expect(find.text('الأكثر شعبية'), findsOneWidget);
    final fourthRoom = find.byKey(const ValueKey('tgparty_room_r4'));
    await tester.scrollUntilVisible(
      fourthRoom,
      180,
      scrollable: find.descendant(
        of: find.byType(CustomScrollView),
        matching: find.byType(Scrollable),
      ),
    );
    await tester.pumpAndSettle();
    expect(fourthRoom, findsOneWidget);
    expect(find.text('الأولى'), findsOneWidget);

    await tester.tap(fourthRoom);
    expect(opened?['id'], 'r4');
  });

  testWidgets(
      'Me opens my-room action, Newest uses rooms list, and Friends reports pending',
      (tester) async {
    Map<String, dynamic>? myRoom;
    Map<String, dynamic>? opened;
    var myRoomOpened = false;
    await tester.pumpWidget(host(TGPartyRoomsPage(
      accessToken: 'token',
      apiBase: 'https://test.local/api/v1',
      httpClient: roomsClient(),
      rankAnimations: false,
      onMyRoom: (value) {
        myRoomOpened = true;
        myRoom = value;
      },
      onOpenRoom: (value) => opened = value,
    )));
    await tester.pumpAndSettle();

    await tester.tap(find.text('أنا'));
    await tester.pumpAndSettle();
    expect(find.text('الأصدقاء'), findsOneWidget);
    expect(find.text('أتابعهم'), findsOneWidget);
    expect(find.text('الأحدث'), findsOneWidget);

    await tester.tap(find.byKey(const ValueKey('tgparty_my_room_hero_button')));
    expect(myRoomOpened, isTrue);
    expect(myRoom, isNull);

    await tester.tap(find.text('الأحدث'));
    await tester.pumpAndSettle();
    final newestRoom = find.byKey(const ValueKey('tgparty_room_new1'));
    await tester.scrollUntilVisible(
      newestRoom,
      180,
      scrollable: find.descendant(
        of: find.byType(ListView).last,
        matching: find.byType(Scrollable),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('غرفة حديثة'), findsOneWidget);
    await tester.tap(newestRoom);
    expect(opened?['id'], 'new1');

    await tester.tap(find.text('الأصدقاء'));
    await tester.pump();
    expect(find.text('جاري تفعيل الميزة'), findsWidgets);
    await tester.pump(const Duration(seconds: 5));
  });
}

import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:happy_live/chat/chats_page.dart';
import 'package:happy_live/pack_assets/pack_asset_bundle.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

http.Response jsonResponse(Object value, [int status = 200]) =>
    http.Response.bytes(
      utf8.encode(jsonEncode(value)),
      status,
      headers: const {'content-type': 'application/json; charset=utf-8'},
    );

const direct = {
  'id': 'conversation-1',
  'kind': 'direct',
  'displayName': 'سارة',
  'otherUserId': 'user-1',
  'userCode': '12345678',
  'avatarUrl': '',
  'lastMessage': 'مرحباً',
  'unreadCount': 2,
};
const group = {
  'id': 'conversation-2',
  'kind': 'group',
  'title': 'مجموعة الأصدقاء',
  'lastMessage': 'أهلاً',
  'unreadCount': 0,
};

http.Client chatsClient() => MockClient((request) async {
      if (request.url.path.endsWith('/messages/conversations') &&
          request.method == 'GET') {
        return jsonResponse({
          'ok': true,
          'conversations': [direct, group]
        });
      }
      if (request.url.path.endsWith('/messages/search')) {
        return jsonResponse({
          'ok': true,
          'users': [
            const {
              'userId': 'user-3',
              'name': 'ليان',
              'userCode': '87654321',
              'avatarUrl': ''
            }
          ],
          'groups': const [],
        });
      }
      if (request.url.path.endsWith('/messages/conversations') &&
          request.method == 'POST') {
        return jsonResponse(
            {'ok': true, 'conversationId': 'conversation-3', 'kind': 'direct'});
      }
      return jsonResponse({'ok': false}, 404);
    });

Widget host(Widget child) => DefaultAssetBundle(
    bundle: PackAssetBundle(), child: MaterialApp(home: child));

void main() {
  testWidgets(
      'All and Unread filter Happy Live conversations and open chat/profile',
      (tester) async {
    Map<String, dynamic>? opened;
    Map<String, dynamic>? profile;
    await tester.pumpWidget(host(ChatsPage(
      accessToken: 'token',
      apiBase: 'https://test.local/api/v1',
      httpClient: chatsClient(),
      enableAutoRefresh: false,
      onOpenConversation: (value) => opened = value,
      onOpenProfile: (value) => profile = value,
    )));
    await tester.pumpAndSettle();

    expect(find.text('الكل'), findsOneWidget);
    expect(find.text('غير مقروءة'), findsOneWidget);
    expect(find.text('سارة'), findsOneWidget);
    expect(find.text('مجموعة الأصدقاء'), findsOneWidget);

    await tester.tap(find.text('غير مقروءة'));
    await tester.pumpAndSettle();
    expect(find.text('سارة'), findsOneWidget);
    expect(find.text('مجموعة الأصدقاء'), findsNothing);

    await tester
        .tap(find.byKey(const ValueKey('chats_conversation_conversation-1')));
    expect(opened?['id'], 'conversation-1');
    await tester.tap(find
        .byKey(const ValueKey('chats_conversation_avatar_conversation-1')));
    expect(profile?['otherUserId'], 'user-1');
  });

  testWidgets(
      'New chat searches and opens the server-created direct conversation',
      (tester) async {
    Map<String, dynamic>? opened;
    await tester.pumpWidget(host(ChatsPage(
      accessToken: 'token',
      apiBase: 'https://test.local/api/v1',
      httpClient: chatsClient(),
      enableAutoRefresh: false,
      onOpenConversation: (value) => opened = value,
    )));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const ValueKey('chats_new_chat_button')));
    await tester.pump();
    expect(
        tester
            .widget<TextField>(
                find.byKey(const ValueKey('chats_chat_search_field')))
            .focusNode
            ?.hasFocus,
        isTrue);
    await tester.enterText(
        find.byKey(const ValueKey('chats_chat_search_field')), 'ليا');
    await tester.pump(const Duration(milliseconds: 400));
    await tester.pumpAndSettle();
    expect(find.text('ليان'), findsOneWidget);

    await tester.tap(find.byKey(const ValueKey('chats_search_user_user-3')));
    await tester.pump();
    expect(opened?['id'], 'conversation-3');
    expect(opened?['otherUserId'], 'user-3');
  });

  testWidgets('Media settings opens the package screen', (tester) async {
    SharedPreferences.setMockInitialValues({});
    await tester.pumpWidget(host(ChatsPage(
      accessToken: 'token',
      apiBase: 'https://test.local/api/v1',
      httpClient: chatsClient(),
      enableAutoRefresh: false,
    )));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('chats_more_button')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('إعدادات الوسائط'));
    await tester.pumpAndSettle();
    expect(find.text('التحميل التلقائي'), findsOneWidget);
    expect(find.byKey(const ValueKey('auto_download_photos')), findsOneWidget);
    expect(find.byKey(const ValueKey('auto_download_videos')), findsOneWidget);
  });
}

import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/main.dart' show navKey;
import 'package:general/src/core/base/push_kinds.dart';
import 'package:general/src/core/services/notification/notification_service.dart';

/// A push that arrives while the app is open shows the in-app banner once and never a system notification.
void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  tearDown(() {
    PushKinds.clear();
    PushKinds.foregroundListeners.clear();
  });

  testWidgets('a foreground push shows the in-app banner once, tells the kind owner, and never shows a local notification',
      (tester) async {
    final channelCalls = <String>[];
    const channel = MethodChannel('dexterous.com/flutter/local_notifications');
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(channel, (call) async {
      channelCalls.add(call.method);
      return null;
    });
    addTearDown(() => TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(channel, null));

    await tester.pumpWidget(ScreenUtilInit(
      designSize: const Size(375, 812),
      builder: (_, __) => MaterialApp(navigatorKey: navKey, home: const Scaffold(body: SizedBox())),
    ));
    final heard = <Map<String, dynamic>>[];
    PushKinds.foregroundListeners.add(heard.add);

    NotificationService().onForegroundPush(const RemoteMessage(
      data: {'title': 'hi', 'body': 'there'},
      notification: RemoteNotification(title: 'hi', body: 'there'),
    ));
    await tester.runAsync(pumpEventQueue);
    await tester.pump(const Duration(milliseconds: 500));

    expect(find.text('there'), findsOneWidget);
    expect(heard.length, 1);
    expect(channelCalls.where((m) => m == 'show'), isEmpty);
    await tester.pump(const Duration(seconds: 20));
  });
}

// The update dialog and the "signed in from another device" dialog show the
// wording the panel set (update_notice / data.notice) when the server sent it,
// and the app's own translated text when it did not.

import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/network/server_message.dart';

void main() {
  late Directory tmp;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_notice_test');
    Hive.init(tmp.path);
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    if (tmp.existsSync()) tmp.deleteSync(recursive: true);
  });

  group('ServerNotice', () {
    test('the 505 body carries it under data.notice', () {
      expect(
        extractServerNotice({
          'message': 'Another device login with your account',
          'data': {
            'notice': {'title': 'Signed in elsewhere', 'body': 'On iPhone 15'}
          },
        }),
        const ServerNotice(title: 'Signed in elsewhere', body: 'On iPhone 15'),
      );
      expect(extractServerNotice({'message': 'x', 'data': null}), isNull);
      expect(extractServerNotice('<html>'), isNull);
    });
  });

}

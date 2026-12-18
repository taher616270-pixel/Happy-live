import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/login_video_store.dart';

/// The login screen's background video is downloaded once, again only
/// when the URL or the version changed, forgotten when the panel removes it,
/// and a failure of any kind leaves the screen on its own background.
void main() {
  late Directory tmp;
  late List<String> fetched;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('appgo_login_video_store_test');
    Hive.init('${tmp.path}/hive');
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      if (tmp.existsSync()) tmp.deleteSync(recursive: true);
    } on FileSystemException {
      // Windows keeps a handle on the box file shortly after close; the OS temp cleaner takes it.
    }
  });

  setUp(() async {
    await Hive.box(KeysManager.USER_BOX).clear();
    LoginVideoStore.current.value = null;
    EndPoints.setStorageBaseUrl('https://cdn.example/files/');
    fetched = [];
    LoginVideoStore.evict = (_) async {};
    LoginVideoStore.fetch = (url) async {
      fetched.add(url);
      final file = File('${tmp.path}/${url.hashCode}.mp4');
      await file.writeAsBytes([1, 2, 3]);
      return file;
    };
  });

  const url = 'https://cdn.example/files/login-video/a.mp4';

  test('a new video is downloaded once and published to the screen', () async {
    await LoginVideoStore.sync(url, 1);

    expect(fetched, [url]);
    expect(LoginVideoStore.pathFor(), isNotNull);
    expect(LoginVideoStore.current.value, LoginVideoStore.pathFor());
  });

}

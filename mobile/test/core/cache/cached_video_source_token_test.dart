import 'dart:io';
import 'dart:math';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/network/cached_video_source.dart';

class _Quiet implements HttpClientAdapter {
  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? r, Future<void>? c) async =>
      ResponseBody.fromBytes(const [1, 2, 3], 200, headers: {Headers.contentLengthHeader: ['3']});
  @override
  void close({bool force = false}) {}
}

/// Its own file on purpose: the token is the first thing this process draws from the random source, so a source seeded with a number
/// anybody can guess (a `Random(1)` for `Random.secure()`) gives the very value the guesses below spell out.
void main() {
  test('the token of the first server of a process is not what a guessable seed produces', () async {
    HttpOverrides.global = null;
    final tmp = await Directory.systemTemp.createTemp('video_token');
    Hive.init('${tmp.path}/hive');
    EndPoints.androidPath = tmp.path;
    EndPoints.iosPath = tmp.path;
    EndPoints.setStorageBaseUrl('https://cdn.example/files/');
    GetIt.I.registerSingleton<Dio>(Dio()..httpClientAdapter = _Quiet(), instanceName: 'downloadDio');

    final source = CachedVideoSource();
    final handle = await source.open('https://cdn.example/files/chat_stories/token_a.mp4');
    expect(handle, isNotNull);
    String hexOf(Random r) => List.generate(16, (_) => r.nextInt(256).toRadixString(16).padLeft(2, '0')).join();
    for (final seed in [0, 1, 2, 3, 7, 42, 100, 1234, 12345]) {
      expect(source.token, isNot(hexOf(Random(seed))), reason: 'seed $seed');
    }
    expect(source.token, matches(RegExp(r'^[0-9a-f]{32}$')));
    handle!.release();
    await source.shutdown();
  });
}

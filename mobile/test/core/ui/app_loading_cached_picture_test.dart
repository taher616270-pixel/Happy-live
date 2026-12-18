import 'dart:async';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/index.dart';

class _Count implements HttpClientAdapter {
  int hits = 0;

  /// A url whose answer waits until its completer is completed.
  final gates = <String, Completer<void>>{};

  @override
  Future<ResponseBody> fetch(RequestOptions o, Stream<Uint8List>? r, Future<void>? c) async {
    hits++;
    await gates[o.uri.path]?.future;
    return ResponseBody.fromBytes(const [1, 2, 3], 200);
  }

  @override
  void close({bool force = false}) {}
}

void main() {
  late Directory tmp;
  final adapter = _Count();

  setUpAll(() async {
    TestWidgetsFlutterBinding.ensureInitialized();
    tmp = await Directory.systemTemp.createTemp('app_loading_pic');
    Hive.init('${tmp.path}/hive');
    EndPoints.androidPath = tmp.path;
    EndPoints.iosPath = tmp.path;
    EndPoints.setStorageBaseUrl('https://cdn.example/files/');
    GetIt.I.registerSingleton<Dio>(Dio()..httpClientAdapter = adapter, instanceName: 'downloadDio');
  });

  testWidgets('the panel loading picture is downloaded once, then every look reads the file', (tester) async {
    const url = 'https://cdn.example/files/images/loading_a1.png';
    ConstantsManager.loadingAnimationUrl = url;
    await tester.runAsync(() async {
      await AssetCacheManager().getCachedAsset(url);
    });
    expect(adapter.hits, 1);

    await tester.pumpWidget(ScreenUtilInit(designSize: const Size(375, 812), builder: (_, __) => const MaterialApp(home: Scaffold(body: AppLoading()))));
    expect(find.byType(Image), findsOneWidget, reason: 'drawn from the file on the first frame');
    expect(adapter.hits, 1, reason: 'a second look sends no request');
    final image = tester.widget<Image>(find.byType(Image));
    expect(image.image, isA<FileImage>());
    ConstantsManager.loadingAnimationUrl = '';
  });

  testWidgets('a picture that arrives after the url changed does not replace the new one', (tester) async {
    const a = 'https://cdn.example/files/images/loading_slow_a.png';
    const b = 'https://cdn.example/files/images/loading_b.png';
    await tester.runAsync(() async => AssetCacheManager().getCachedAsset(b));
    adapter.gates['/files/images/loading_slow_a.png'] = Completer<void>();

    Widget app(double size) => ScreenUtilInit(
          designSize: const Size(375, 812),
          builder: (_, __) => MaterialApp(home: Scaffold(body: AppLoading(size: size))),
        );

    ConstantsManager.loadingAnimationUrl = a;
    final before = adapter.hits;
    // Built on the real clock, so the download the widget starts runs while the test waits.
    await tester.runAsync(() async {
      await tester.pumpWidget(app(30));
      for (var i = 0; i < 100 && adapter.hits == before; i++) {
        await Future<void>.delayed(const Duration(milliseconds: 10));
      }
    });
    expect(adapter.hits, before + 1, reason: 'a is on the wire, held');
    expect(find.byType(Image), findsNothing, reason: 'a is not on the phone yet');

    ConstantsManager.loadingAnimationUrl = b;
    await tester.pumpWidget(app(31));
    expect(find.byType(Image), findsOneWidget);
    String shown() => ((tester.widget<Image>(find.byType(Image)).image) as FileImage).file.path;
    expect(shown(), endsWith('loading_b.png'));

    await tester.runAsync(() async {
      adapter.gates.values.first.complete();
      // a finishes downloading into its cache file: wait until it is there.
      final cache = AssetCacheManager();
      for (var i = 0; i < 100 && cache.cachedFileSync(a) == null; i++) {
        await Future<void>.delayed(const Duration(milliseconds: 10));
      }
      expect(cache.cachedFileSync(a), isNotNull, reason: 'the old answer did arrive');
      await Future<void>.delayed(const Duration(milliseconds: 50));
    });
    await tester.pump();
    expect(shown(), endsWith('loading_b.png'), reason: 'the late answer of the old url must not take the place');
    ConstantsManager.loadingAnimationUrl = '';
  });
}

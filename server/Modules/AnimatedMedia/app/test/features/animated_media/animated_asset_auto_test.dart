import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/widgets.dart';
import 'package:flutter_svga/flutter_svga.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:hive/hive.dart';
import 'package:lottie/lottie.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/core/widgets/image_view_widget.dart';
import 'package:general/src/features/animated_media/animated_kind.dart';
import 'package:general/src/features/animated_media/animation_player_module.dart';
import 'package:general/src/features/animated_media/asset_kind.dart';
import 'package:general/src/features/animated_media/entrance_banner_view.dart';
import 'package:general/src/features/animated_media/profile_frame_media.dart';
import 'package:general/src/features/animated_media/widgets/cache_video_widget.dart';
import 'package:general/src/features/animated_media/widgets/show_svga.dart';
import 'package:get_it/get_it.dart';

/// The renderer the installed feature picks for a request, by its id.
String? picked({String? url, String? type, Uint8List? bytes, bool local = false}) =>
    animatedRendererForRequest(AnimatedAssetRequest(
      url: url,
      type: type,
      bytes: bytes,
      assetPath: local ? url : null,
    ))?.id;

void main() {
  setUpAll(() => Hive.init(Directory.systemTemp.createTempSync('anim_hive').path));
  setUp(() {
    animatedAssetRenderers.clear();
    AnimationPlayerModule().registerDependencies(GetIt.asNewInstance());
  });
  tearDown(animatedAssetRenderers.clear);

  group('AnimatedAsset.auto: the installed feature picks the player', () {
    test('by the declared type', () {
      expect(picked(url: 'a/x', type: 'svga'), 'animation_player.svga');
      expect(picked(url: 'a/x', type: 'vap'), 'animation_player.vap');
      expect(picked(url: 'a/x', type: 'alpha'), 'animation_player.alpha');
      expect(picked(url: 'a/x', type: 'mp4'), 'animation_player.mp4');
      expect(picked(url: 'a/x', type: 'pag'), 'animation_player.pag');
      expect(picked(url: 'a/x', type: 'lottie'), 'animation_player.lottie');
    });

    test('by the extension when nothing is declared, query string ignored', () {
      expect(picked(url: 'https://c/w.SVGA?v=1'), 'animation_player.svga');
      expect(picked(url: 'https://c/w.mp4'), 'animation_player.mp4');
      expect(picked(url: 'https://c/w.pag'), 'animation_player.pag');
      expect(picked(url: 'https://c/w.json'), 'animation_player.lottie');
    });

    test('a still image or an unknown address is claimed by no player', () {
      expect(picked(url: 'https://c/w.webp'), isNull);
      expect(picked(url: 'https://c/w.png', type: 'png'), isNull);
      expect(picked(url: 'https://c/noext'), isNull);
    });

    test('the declared type beats the extension', () {
      expect(picked(url: 'a/w.mp4', type: 'vap'), 'animation_player.vap');
      expect(picked(url: 'a/w.mp4', type: 'alpha'), 'animation_player.alpha');
    });

    test('a PAG header in the bytes wins over the declared type', () {
      final pag = Uint8List.fromList([0x50, 0x41, 0x47, 1, 2]);
      expect(picked(bytes: pag, type: 'svga'), 'animation_player.pag');
      expect(picked(bytes: Uint8List.fromList([1, 2, 3]), type: 'svga'), 'animation_player.svga');
    });

    test('a local svga goes to the player that takes files', () {
      expect(picked(url: 'assets/a.svga', local: true), 'animation_player.svga_player');
    });
  });

  group('AnimatedAsset.auto without the feature draws the still image', () {
    testWidgets('no renderer installed: the image widget, not an empty box', (t) async {
      animatedAssetRenderers.clear();
      await t.pumpWidget(Directionality(
        textDirection: TextDirection.ltr,
        child: AnimatedAsset.auto(url: 'https://c/w.svga', size: 30),
      ));
      expect(find.byType(ImageViewWidget), findsOneWidget);
    });

    testWidgets('an explicit kind nobody installed draws an empty box of its size', (t) async {
      animatedAssetRenderers.clear();
      await t.pumpWidget(Directionality(
        textDirection: TextDirection.ltr,
        child: Align(
          alignment: Alignment.topLeft,
          child: AnimatedAsset.auto(kind: AnimatedKind.vap, url: 'a/w.vap', size: 30),
        ),
      ));
      expect(t.getSize(find.byType(AnimatedAsset)), const Size(30, 30));
    });
  });

  group('mp4 loops only when asked', () {
    testWidgets('loop reaches the video player from AnimatedAsset.auto, true and false', (t) async {
      late BuildContext ctx;
      await t.pumpWidget(Builder(builder: (c) {
        ctx = c;
        return const SizedBox();
      }));
      CacheVideoWidget built(bool loop) {
        final request = AnimatedAssetRequest(url: 'a/w.mp4', type: 'mp4', loop: loop, playOnce: !loop);
        return animatedRendererForRequest(request)!.build(ctx, request) as CacheVideoWidget;
      }

      expect(built(true).loop, isTrue);
      expect(built(false).loop, isFalse);
      expect(built(false).playOnce, isTrue);
    });

    test('a reel always loops; any other clip loops only with loop and not playOnce', () {
      bool l(bool reels, bool loop, bool once) => CacheVideoWidget.shouldLoop(isReels: reels, loop: loop, playOnce: once);
      expect(l(true, false, false), isTrue);
      expect(l(false, true, false), isTrue);
      expect(l(false, false, false), isFalse);
      expect(l(false, true, true), isFalse);
      expect(l(false, false, true), isFalse);
    });
  });

  group('the installed renderers hand the request on', () {
    testWidgets('size, loop and callbacks reach a renderer that matches', (t) async {
      animatedAssetRenderers.clear();
      AnimatedAssetRequest? seen;
      animatedAssetRenderers.register(AnimatedAssetRenderer(
        id: 't.any',
        kind: 't',
        matches: (r) => r.source == 'a/w.svga',
        build: (c, r) {
          seen = r;
          return const SizedBox();
        },
      ));
      var finished = 0;
      await t.pumpWidget(Directionality(
        textDirection: TextDirection.ltr,
        child: AnimatedAsset.auto(url: 'a/w.svga', size: 40, loop: false, onFinished: () => finished++, muted: true),
      ));
      expect(seen!.width, 40);
      expect(seen!.height, 40);
      expect(seen!.playOnce, isTrue);
      expect(seen!.muted, isTrue);
      seen!.onFinished!();
      expect(finished, 1);
    });

    testWidgets('a real file: the local player gets it', (t) async {
      final file = File('test/fixtures/animated_media/sample.svga');
      await t.pumpWidget(Directionality(
        textDirection: TextDirection.ltr,
        child: AnimatedAsset.auto(file: file, size: 40),
      ));
      expect(find.byType(ShowSVGA), findsOneWidget);
      await t.pumpWidget(const SizedBox());
    });
  });

  group('the real sample of every format (test/fixtures/animated_media)', () {
    Uint8List read(String n) => File('test/fixtures/animated_media/$n').readAsBytesSync();
    bool has(Uint8List b, String box) => String.fromCharCodes(b).contains(box);

    test('svga: the parser reads it and the feature picks the svga player', () async {
      final movie = await SVGAParser.shared.decodeFromBuffer(read('sample.svga'));
      expect(movie.params.frames, greaterThan(0));
      expect(picked(url: 'sample.svga'), 'animation_player.svga');
    });

    test('mp4: an mp4 container the mp4 player claims', () {
      final b = read('sample_mp4.mp4');
      expect(String.fromCharCodes(b.sublist(4, 8)), 'ftyp');
      expect(has(b, 'vapc'), isFalse);
      expect(picked(url: 'sample_mp4.mp4'), 'animation_player.mp4');
    });

    test('alpha: an mp4 container the alpha player claims when it is declared alpha', () {
      final b = read('sample_alpha.mp4');
      expect(String.fromCharCodes(b.sublist(4, 8)), 'ftyp');
      expect(picked(url: 'sample_alpha.mp4', type: 'alpha'), 'animation_player.alpha');
    });

    test('vap: carries the vapc box and the vap player claims it when declared vap', () {
      final b = read('sample_vap.mp4');
      expect(String.fromCharCodes(b.sublist(4, 8)), 'ftyp');
      expect(has(b, 'vapc'), isTrue);
      expect(picked(url: 'sample_vap.mp4', type: 'vap'), 'animation_player.vap');
    });

    test('pag: has the PAG header, which wins over a wrong declared type', () {
      final b = read('sample.pag');
      expect(isPagHeader(b), isTrue);
      expect(picked(bytes: b, type: 'svga'), 'animation_player.pag');
    });

    testWidgets('lottie: decodes and draws', (t) async {
      final composition = await t.runAsync(() => LottieComposition.fromBytes(read('sample.json')));
      expect(composition!.duration, greaterThan(Duration.zero));
      await t.pumpWidget(Directionality(
        textDirection: TextDirection.ltr,
        child: Lottie(composition: composition, width: 40, height: 40),
      ));
      expect(find.byType(Lottie), findsOneWidget);
      expect(picked(url: 'sample.json'), 'animation_player.lottie');
    });
  });

  test('the sample svga is a real file the parser reads', () async {
    final bytes = await File('test/fixtures/animated_media/sample.svga').readAsBytes();
    final movie = await SVGAParser.shared.decodeFromBuffer(bytes);
    expect(movie.params.frames, greaterThan(0));
    expect(assetKindOf(null, url: 'test/fixtures/animated_media/sample.svga'), AssetKind.svga);
  });

  group('entrance banner kind (one copy for room and live)', () {
    AssetKind k(String? u, {bool pag = false}) => entranceAssetKind(u, pagEnabled: pag);
    test('picks from the path', () {
      expect(k('a/w.svga'), AssetKind.svga);
      expect(k('a/w.zz'), AssetKind.svga);
      expect(k('a/w.webp?v=1'), AssetKind.image);
      expect(k('https://c/w.MP4?t=9'), AssetKind.mp4);
      expect(k('a/w.pag', pag: true), AssetKind.pag);
      expect(k('a/w.pag'), AssetKind.unknown);
      expect(k('https://c/noext?f=a.png'), AssetKind.unknown);
      expect(k(null), AssetKind.unknown);
      expect(entranceTypeName(AssetKind.unknown), isNull);
      expect(entranceTypeName(AssetKind.image), 'png');
    });
  });

  group('profile frame kind (one copy for room and live)', () {
    test('PAG, svga file, declared type; a VAP that is not a video is an image', () {
      expect(profileFrameKind('pag', 'a/f.pag'), AssetKind.pag);
      expect(profileFrameKind('', 'a/f.svga'), AssetKind.svga);
      expect(profileFrameKind('mp4', 'a/f.mp4'), AssetKind.mp4);
      expect(profileFrameKind('vap', 'a/f.mp4'), AssetKind.vap);
      expect(profileFrameKind('vap', 'a/f.png'), AssetKind.image);
      expect(profileFrameKind('alpha', 'a/f.mp4'), AssetKind.alphaMp4);
      expect(profileFrameKind('png', 'a/f.png'), AssetKind.image);
    });
  });
}

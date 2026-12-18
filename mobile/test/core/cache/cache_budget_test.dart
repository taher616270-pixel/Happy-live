// A folder of the storage host can be given a ceiling and an age of its own (a status video: tens of megabytes, gone from the server after
// a day), so a few of its files do not push out every picture the cache holds, and it does not stay four days. A big save is reined in
// at once, not at the next start, and nothing that is in use (a video that is playing) is deleted by it.

import 'dart:io';
import 'dart:math';
import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/cache/asset_cache_base.dart';
import 'package:general/src/core/cache/image_cache_manager.dart';
import 'package:general/src/core/constants/end_points.dart';
import 'package:hive/hive.dart';

int _boxes = 0;

/// A cache with the numbers a test needs: a small ceiling, folders with budgets, the size from which a save runs a pass.
class _Cache extends AssetCacheBase {
  _Cache({required this.cap, this.budgets = const [], this.afterSave, this.failPass = false, this.window = const Duration(minutes: 2)})
      : _id = _boxes++;

  final int cap;
  final List<CacheBudget> budgets;
  final int? afterSave;
  final bool failPass;

  /// How long a file counts as in use: the real two minutes, unless a test has to wait for the end of it.
  final Duration window;
  final int _id;

  int passes = 0;
  int running = 0;
  int mostAtOnce = 0;

  /// Runs at the start of every pass with its number (1 for the first), so a test lands a save at the moment it chooses: inside the pass.
  Future<void> Function(int pass)? beforePass;

  @override
  String get boxName => 'budget_test_${_id}_box';
  @override
  int get maxCacheBytes => cap;
  @override
  String get logTag => '[BudgetTest]';
  @override
  int? get evictAfterSaveBytes => afterSave;
  @override
  Duration get inUseWindow => window;

  @override
  CacheBudget? budgetOf(String key) {
    CacheBudget? found;
    for (final b in budgets) {
      if (key.startsWith(b.prefix) && (found == null || b.prefix.length > found.prefix.length)) found = b;
    }
    return found;
  }

  @override
  Future<void> evictExpiredCache() async {
    passes++;
    running++;
    mostAtOnce = max(mostAtOnce, running);
    try {
      await beforePass?.call(passes);
      await Future<void>.delayed(const Duration(milliseconds: 5));
      if (failPass) throw StateError('the pass failed');
      await super.evictExpiredCache();
    } finally {
      running--;
    }
  }
}

Duration _min(int n) => Duration(minutes: n);
Duration _hours(int n) => Duration(hours: n);

void main() {
  late Directory tmp;
  var seq = 0;

  setUpAll(() async {
    tmp = await Directory.systemTemp.createTemp('cache_budget');
    final docs = Directory('${tmp.path}/docs')..createSync();
    Hive.init('${tmp.path}/hive');
    EndPoints.androidPath = docs.path;
    EndPoints.iosPath = docs.path;
    EndPoints.setStorageBaseUrl('https://cdn.example/files/');
  });
  tearDownAll(() async {
    await Hive.close();
    try {
      tmp.deleteSync(recursive: true);
    } on FileSystemException {
      // Windows may still hold the box file for a moment.
    }
  });

  /// Puts [bytes] bytes in [cache] under [key], last used [ago] ago.
  Future<File> put(AssetCacheBase cache, String key, int bytes, {Duration ago = Duration.zero}) async {
    final src = File('${tmp.path}/src_${seq++}.bin')..writeAsBytesSync(Uint8List(bytes)..fillRange(0, bytes, 1));
    final kept = await cache.keepLocalFile('https://cdn.example/files/$key', src);
    kept!.setLastModifiedSync(DateTime.now().subtract(ago));
    return kept;
  }

  bool has(AssetCacheBase cache, String key) => File('${cache.getCachePath()}/$key').existsSync();

  group('a folder with a ceiling', () {
    test('never holds more than it: its coldest files go first', () async {
      final cache = _Cache(cap: 10000, budgets: const [CacheBudget('clips/', maxBytes: 300)]);
      await put(cache, 'clips/a.mp4', 100, ago: _min(40));
      await put(cache, 'clips/b.mp4', 100, ago: _min(30));
      await put(cache, 'clips/c.mp4', 100, ago: _min(20));
      await put(cache, 'clips/d.mp4', 100, ago: _min(10));

      await cache.evictExpiredCache();

      expect([for (final k in ['a', 'b', 'c', 'd']) has(cache, 'clips/$k.mp4')], [false, true, true, true]);
    });

    test('does not push the pictures out: they lose only what the cache as a whole is over by', () async {
      Future<_Cache> filled(List<CacheBudget> budgets) async {
        final cache = _Cache(cap: 1000, budgets: budgets);
        for (var i = 0; i < 6; i++) {
          await put(cache, 'avatars/$i.jpg', 100, ago: _hours(10 + i));
        }
        for (var i = 0; i < 3; i++) {
          await put(cache, 'clips/$i.mp4', 200, ago: _min(10 + i));
        }
        await cache.evictExpiredCache();
        return cache;
      }

      int pictures(_Cache c) => [for (var i = 0; i < 6; i++) has(c, 'avatars/$i.jpg')].where((x) => x).length;
      int clips(_Cache c) => [for (var i = 0; i < 3; i++) has(c, 'clips/$i.mp4')].where((x) => x).length;

      final without = await filled(const []);
      expect(pictures(without), lessThan(6), reason: 'the clips took the room: the oldest pictures went (what happens without a ceiling)');

      final within = await filled(const [CacheBudget('clips/', maxBytes: 300)]);
      expect(clips(within), 1, reason: 'two clips are 400 bytes, over the 300');
      expect(pictures(within), 6, reason: 'every picture stays: 600 + 200 fits the 1000');
    });

    test('goes by the longest folder that matches', () async {
      final cache = _Cache(cap: 10000, budgets: const [
        CacheBudget('clips/', maxBytes: 1000),
        CacheBudget('clips/long/', maxBytes: 100),
      ]);
      await put(cache, 'clips/x.mp4', 100, ago: _min(30));
      await put(cache, 'clips/y.mp4', 100, ago: _min(20));
      await put(cache, 'clips/long/a.mp4', 100, ago: _min(30));
      await put(cache, 'clips/long/b.mp4', 100, ago: _min(20));

      await cache.evictExpiredCache();

      expect(has(cache, 'clips/x.mp4') && has(cache, 'clips/y.mp4'), isTrue, reason: 'two files of the 1000 folder');
      expect([has(cache, 'clips/long/a.mp4'), has(cache, 'clips/long/b.mp4')], [false, true], reason: 'the 100 folder holds one');
    });
  });

  group('a folder with an age', () {
    test('drops what is past it, and leaves the age of everything else alone', () async {
      final cache = _Cache(cap: 10000, budgets: const [CacheBudget('clips/', maxBytes: 10000, maxAge: Duration(hours: 24))]);
      await put(cache, 'clips/expired.mp4', 100, ago: _hours(30));
      await put(cache, 'clips/live.mp4', 100, ago: _hours(2));
      await put(cache, 'avatars/old.jpg', 100, ago: _hours(30));

      await cache.evictExpiredCache();

      expect(has(cache, 'clips/expired.mp4'), isFalse);
      expect(has(cache, 'clips/live.mp4'), isTrue);
      expect(has(cache, 'avatars/old.jpg'), isTrue, reason: 'a picture is not judged by the clips age');
    });

    test('counts from the last use: a file that is read again stays', () async {
      final cache = _Cache(cap: 10000, budgets: const [CacheBudget('clips/', maxBytes: 10000, maxAge: Duration(hours: 24))]);
      await put(cache, 'clips/watched.mp4', 100, ago: _hours(30));
      await put(cache, 'clips/forgotten.mp4', 100, ago: _hours(30));

      expect(cache.cachedFileSync('https://cdn.example/files/clips/watched.mp4'), isNotNull);
      await cache.evictExpiredCache();

      expect(has(cache, 'clips/watched.mp4'), isTrue);
      expect(has(cache, 'clips/forgotten.mp4'), isFalse);
    });
  });

  group('a file in use', () {
    test('is not deleted by a pass, though its folder is over the ceiling', () async {
      final cache = _Cache(cap: 10000, budgets: const [CacheBudget('clips/', maxBytes: 100)]);
      await put(cache, 'clips/playing.mp4', 200, ago: _min(1));
      await put(cache, 'clips/cold.mp4', 100, ago: _min(10));

      await cache.evictExpiredCache();

      expect(has(cache, 'clips/playing.mp4'), isTrue, reason: 'used a minute ago: a player may have it open');
      expect(has(cache, 'clips/cold.mp4'), isFalse);
    });

    test('is not deleted by a pass, though the cache as a whole is over its ceiling', () async {
      final cache = _Cache(cap: 150);
      await put(cache, 'avatars/playing.mp4', 200, ago: _min(1));
      await put(cache, 'avatars/cold.jpg', 100, ago: _min(10));

      await cache.evictExpiredCache();

      expect(has(cache, 'avatars/playing.mp4'), isTrue);
      expect(has(cache, 'avatars/cold.jpg'), isFalse);
    });

    test('is deleted by the first pass after it has gone quiet', () async {
      final cache = _Cache(cap: 150);
      final file = await put(cache, 'avatars/was_playing.mp4', 200, ago: _min(1));
      await cache.evictExpiredCache();
      expect(file.existsSync(), isTrue);

      file.setLastModifiedSync(DateTime.now().subtract(_min(3)));
      await cache.evictExpiredCache();

      expect(file.existsSync(), isFalse);
    });
  });

  group('a pass that had to leave a file alone because it is in use', () {
    // The window is short so a test can wait for the end of it, and longer than the error of the file clock: a file time is kept in whole
    // seconds on some systems (truncated down), so "saved now" can read up to a second old. A busy machine is late, never early: the waits poll.
    const window = Duration(seconds: 2);

    // Longer than the follow-up waits after the window (a second more): a second follow-up that should not be there would have come by then.
    const afterIt = Duration(milliseconds: 3500);

    Future<bool> until(bool Function() done) async {
      final end = DateTime.now().add(const Duration(seconds: 8));
      while (!done() && DateTime.now().isBefore(end)) {
        await Future<void>.delayed(const Duration(milliseconds: 25));
      }
      return done();
    }

    test('is followed by one when the window has ended, though nobody saves and nothing starts', () async {
      final cache = _Cache(cap: 150, window: window);
      final file = await put(cache, 'avatars/video.mp4', 200);

      await cache.evictExpiredCache();
      expect(file.existsSync(), isTrue, reason: 'saved just now: in use, and the cache is over its ceiling');

      expect(await until(() => !file.existsSync()), isTrue, reason: 'the pass that follows the window brings the cache back under it');
    });

    test('whichever limit a file in use held back gets that pass: the ceiling of a folder, and the age of a folder', () async {
      final folderCache = _Cache(cap: 10000, window: window, budgets: const [CacheBudget('clips/', maxBytes: 100)]);
      final clip = await put(folderCache, 'clips/playing.mp4', 200);
      final ageCache = _Cache(
        cap: 10000,
        window: window,
        budgets: const [CacheBudget('clips/', maxBytes: 10000, maxAge: Duration(milliseconds: 50))],
      );
      final stale = await put(ageCache, 'clips/stale.mp4', 100, ago: const Duration(milliseconds: 200));

      await folderCache.evictExpiredCache();
      await ageCache.evictExpiredCache();
      expect(clip.existsSync(), isTrue, reason: 'the cache as a whole is within its ceiling, the folder is over its own: in use');
      expect(stale.existsSync(), isTrue, reason: 'older than the folder age, but used less than a window ago: in use');

      expect(await until(() => !clip.existsSync() && !stale.existsSync()), isTrue);
    });

    test('passes that were all held back ask for one follow-up between them, not one each', () async {
      final cache = _Cache(cap: 150, window: window);
      final file = await put(cache, 'avatars/video.mp4', 200);

      await Future.wait([for (var i = 0; i < 3; i++) cache.evictExpiredCache()]);
      expect(cache.passes, 3);

      expect(await until(() => !file.existsSync()), isTrue);
      await Future<void>.delayed(afterIt);
      expect(cache.passes, 4, reason: 'one follow-up; it held nothing back, so nothing after it');
    });

    test('nothing held back, nothing asked for: a pass that met every limit is the last', () async {
      final cache = _Cache(cap: 150, window: window);
      await put(cache, 'avatars/cold.jpg', 200, ago: _min(30));
      await put(cache, 'avatars/cool.jpg', 100, ago: _min(20));

      await cache.evictExpiredCache();
      await Future<void>.delayed(afterIt);

      expect(cache.passes, 1);
    });

    test('a second burst, after the first follow-up has run, gets its follow-up too', () async {
      final cache = _Cache(cap: 150, window: window);
      final first = await put(cache, 'avatars/video1.mp4', 200);
      await cache.evictExpiredCache();
      expect(await until(() => !first.existsSync()), isTrue, reason: 'the first follow-up ran');

      final second = await put(cache, 'avatars/video2.mp4', 200);
      await cache.evictExpiredCache();
      expect(second.existsSync(), isTrue, reason: 'saved just now: in use, and the cache is over its ceiling again');

      expect(await until(() => !second.existsSync()), isTrue, reason: 'a follow-up that has run does not use up the next one');
    });

    test('a follow-up that is itself held back asks for another, so a save that lands during it is not left for the next start', () async {
      final cache = _Cache(cap: 150, window: window);
      late File second;
      // The follow-up is the second pass. A save lands just before it reads the folder: it finds that file in use and the cache over its
      // ceiling again, and has to ask for one more. It asks from inside its own pass, so the slot of the timer that started it must be free
      // by then, and not only after the pass.
      cache.beforePass = (pass) async {
        if (pass == 2) second = await put(cache, 'avatars/video2.mp4', 200);
      };
      final first = await put(cache, 'avatars/video1.mp4', 200);

      await cache.evictExpiredCache();
      expect(first.existsSync(), isTrue, reason: 'saved just now: in use, and the cache is over its ceiling');

      expect(await until(() => !first.existsSync()), isTrue, reason: 'the follow-up took the first video: it had gone out of use');
      expect(await until(() => !second.existsSync()), isTrue, reason: 'the follow-up found the second one in use, and asked for one more');
    });

    test('the follow-up is one pass at a time like any other: a save that lands while it runs gets its pass after it, not beside it', () async {
      final cache = _Cache(cap: 150, afterSave: 150, window: window);
      late File second;
      // The first big save runs a pass that is held back (pass 1). The follow-up is the second pass; a big save lands inside it and, as
      // every big save does, asks for a pass of its own: that one has to wait for the follow-up to end.
      cache.beforePass = (pass) async {
        if (pass == 2) second = await put(cache, 'avatars/video2.mp4', 200);
      };
      final first = await put(cache, 'avatars/video1.mp4', 200);
      await cache.evictionIdle;
      expect(first.existsSync(), isTrue, reason: 'saved just now: in use, and the cache is over its ceiling');

      expect(await until(() => !first.existsSync()), isTrue, reason: 'the follow-up took the first video');
      expect(await until(() => !second.existsSync()), isTrue, reason: 'and asked for one more for the second, which was in use');
      expect(cache.mostAtOnce, 1, reason: 'the follow-up ran as a pass of its own, never beside the one the save asked for');
    });

    test('a limit the pass brought exactly to its ceiling is met: no follow-up for it', () async {
      // A folder holding 300 against a ceiling of 200: its cold file goes and it holds exactly 200, which is within the ceiling.
      final folder = _Cache(cap: 10000, window: window, budgets: const [CacheBudget('clips/', maxBytes: 200)]);
      final coldClip = await put(folder, 'clips/cold.mp4', 100, ago: _min(30));
      final playingClip = await put(folder, 'clips/playing.mp4', 200);
      // The cache as a whole holding 200 against a ceiling of 150: the same.
      final whole = _Cache(cap: 150, window: window);
      final coldPicture = await put(whole, 'avatars/cold.jpg', 50, ago: _min(30));
      final playingVideo = await put(whole, 'avatars/playing.mp4', 150);

      await folder.evictExpiredCache();
      await whole.evictExpiredCache();
      expect([coldClip.existsSync(), playingClip.existsSync()], [false, true], reason: 'the cold clip made room; the playing one is in use');
      expect([coldPicture.existsSync(), playingVideo.existsSync()], [false, true], reason: 'the cold picture made room; the playing video is in use');

      await Future<void>.delayed(afterIt);

      expect(folder.passes, 1, reason: 'the folder is at its ceiling, not over it: nothing left a limit unmet');
      expect(whole.passes, 1, reason: 'the cache is at its ceiling, not over it: nothing left a limit unmet');
    });
  });

  group('a big save', () {
    test('runs a pass at once and keeps the folder to its ceiling, without anyone asking for a pass', () async {
      final cache = _Cache(cap: 10000, afterSave: 150, budgets: const [CacheBudget('clips/', maxBytes: 250)]);
      final old = await put(cache, 'clips/old.mp4', 200, ago: _min(30));
      await cache.evictionIdle;
      cache.passes = 0;

      final fresh = await put(cache, 'clips/new.mp4', 200);
      await cache.evictionIdle;

      expect(cache.passes, 1);
      expect(old.existsSync(), isFalse);
      expect(fresh.existsSync(), isTrue, reason: 'what was just saved is in use');
    });

    test('is not undone by its own pass when it is bigger than the ceiling', () async {
      final cache = _Cache(cap: 10000, afterSave: 150, budgets: const [CacheBudget('clips/', maxBytes: 100)]);

      final fresh = await put(cache, 'clips/big.mp4', 300);
      await cache.evictionIdle;

      expect(fresh.existsSync(), isTrue);
    });

    test('a small save does not run a pass', () async {
      final cache = _Cache(cap: 10000, afterSave: 150);

      await put(cache, 'avatars/small.jpg', 100);
      await cache.evictionIdle;

      expect(cache.passes, 0);
    });

    test('a run of big saves never has two passes at once, and ends with a pass after the last one', () async {
      final cache = _Cache(cap: 10000, afterSave: 150, budgets: const [CacheBudget('clips/', maxBytes: 250)]);
      final old = await put(cache, 'clips/old.mp4', 200, ago: _min(30));
      await cache.evictionIdle;
      cache.passes = 0;

      await Future.wait([for (var i = 0; i < 4; i++) put(cache, 'clips/n$i.mp4', 200)]);
      await cache.evictionIdle;

      expect(cache.mostAtOnce, 1);
      expect(cache.passes, inInclusiveRange(1, 4));
      expect(old.existsSync(), isFalse);
    });

    test('a pass that fails does not fail the save', () async {
      final cache = _Cache(cap: 10000, afterSave: 150, failPass: true);

      final saved = await put(cache, 'clips/x.mp4', 200);
      await cache.evictionIdle;

      expect(saved.existsSync(), isTrue);
      expect(cache.passes, 1);
    });
  });

  group('AssetCacheManager.limitPrefix', () {
    test('a feature registers a folder, and a status video cannot take the pictures room or stay four days', () async {
      final cache = AssetCacheManager();
      AssetCacheManager.limitPrefix('chat_stories/', maxBytes: (2 << 20) + 100, maxAge: const Duration(hours: 24));
      await put(cache, 'avatars/mine.jpg', 1000, ago: _hours(72));
      await put(cache, 'avatars/forgotten.jpg', 1000, ago: _hours(120));
      await put(cache, 'chat_stories/expired.mp4', 100, ago: _hours(30));
      final yesterday = await put(cache, 'chat_stories/yesterday.mp4', (1 << 20) + (1 << 19), ago: _min(10));
      await cache.evictionIdle;

      // A status video arrives: a big save, so the pass runs by itself.
      final fresh = await put(cache, 'chat_stories/new.mp4', (1 << 20) + 100);
      await cache.evictionIdle;

      expect(has(cache, 'chat_stories/expired.mp4'), isFalse, reason: 'past the folder age');
      expect(yesterday.existsSync(), isFalse, reason: 'with the new one the folder is over its ceiling: the coldest goes');
      expect(fresh.existsSync(), isTrue);
      expect(has(cache, 'avatars/mine.jpg'), isTrue, reason: 'the pictures are untouched by the videos');
      expect(has(cache, 'avatars/forgotten.jpg'), isFalse, reason: 'the cache age (four days) still rules the pictures');
    });

    test('asking again for a folder replaces its limits', () async {
      final cache = AssetCacheManager();
      AssetCacheManager.limitPrefix('replaced/', maxBytes: 100);
      await put(cache, 'replaced/a.bin', 100, ago: _min(30));
      await put(cache, 'replaced/b.bin', 100, ago: _min(20));
      AssetCacheManager.limitPrefix('replaced/', maxBytes: 1000);

      await cache.evictExpiredCache();

      expect(has(cache, 'replaced/a.bin') && has(cache, 'replaced/b.bin'), isTrue);
    });

    test('takes a folder that ends in a slash', () {
      expect(() => AssetCacheManager.limitPrefix('chat_stories', maxBytes: 1), throwsA(isA<AssertionError>()));
      expect(() => AssetCacheManager.limitPrefix('/', maxBytes: 1), throwsA(isA<AssertionError>()));
      expect(() => AssetCacheManager.limitPrefix('a/', maxBytes: 0), throwsA(isA<AssertionError>()));
    });
  });
}

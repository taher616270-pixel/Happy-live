import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';
import '../support/settle_cache_spaces.dart';

void main() {
  late Directory tmp;

  setUp(() {
    tmp = Directory.systemTemp.createTempSync('cache_space_');
    EndPoints.androidPath = tmp.path;
    EndPoints.iosPath = tmp.path;
    Hive.init(tmp.path);
  });

  tearDown(() async {
    await settleCacheSpaces();
    await Hive.close();
    try {
      tmp.deleteSync(recursive: true);
    } on FileSystemException {
      // a box file Hive still holds on Windows; the OS temp dir clears it
    }
  });

  test('a space keeps its files in cache/<slug>, counts them and clears them', () async {
    final space = CacheSpace('demo', maxBytes: 1 << 20);
    final dir = Directory(space.getCachePath())..createSync(recursive: true);
    File('${dir.path}/a.bin').writeAsBytesSync(List.filled(100, 1));
    expect(space.getCachePath(), '${tmp.path}/cache/demo');
    expect(await space.sizeBytes(), 100);
    await space.clearAll();
    expect(dir.existsSync(), isFalse);
  });

}


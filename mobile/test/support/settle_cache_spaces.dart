import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:general/src/core/base/cache_clearers.dart';
import 'package:hive/hive.dart';

/// Waits for the box every registered cache space opens on its own (`cs_<slug>__keys`, started in its constructor and never awaited).
/// A test that points Hive at a temp folder calls this BEFORE `Hive.close()` and before it deletes the folder: a box still opening, or open,
/// would make the folder go away under it (PathNotFoundException "failed after it had already completed", or a locked file on Windows).
///
/// A box whose open was started inside a `testWidgets` (fake-async zone) never completes; the wait is capped so that such a test is not held forever.
Future<void> settleCacheSpaces() async {
  String? waitingOn;
  try {
    await _settle((box) => waitingOn = box).timeout(const Duration(seconds: 3));
  } on TimeoutException {
    // the open belongs to a fake-async zone that is gone; Hive.close() after this closes whatever is open
    debugPrint('settleCacheSpaces: gave up after 3s waiting for the cache-space box "$waitingOn" (its open never completed; Hive.close() follows)');
  }
}

Future<void> _settle(void Function(String box) onBox) async {
  for (final c in cacheClearers.all) {
    final space = c.space;
    if (space == null) continue;
    final box = 'cs_${space}__keys';
    onBox(box);
    try {
      await Hive.openBox<String>(box);
    } catch (_) {}
  }
}

import 'dart:convert';
import 'dart:io';

import 'package:crypto/crypto.dart';
import 'package:flutter_video_thumbnail_plus/flutter_video_thumbnail_plus.dart';
import 'package:general/src/core/index.dart';
import 'package:path_provider/path_provider.dart';

class VideoFrames {
  VideoFrames._();

  static final Map<String, Future<File?>> _inFlight = {};

  static Future<File?> of(String source) => _inFlight.putIfAbsent(source, () => _cut(source));

  static Future<File?> _cut(String source) async {
    try {
      final dir = Directory('${(await getTemporaryDirectory()).path}/chat_video_frames');
      await dir.create(recursive: true);
      final name = md5.convert(utf8.encode(source)).toString();
      final cached = File('${dir.path}/$name.jpg');
      if (await cached.exists() && await cached.length() > 0) return cached;
      final cut = await FlutterVideoThumbnailPlus.thumbnailFile(
        video: source,
        thumbnailPath: dir.path,
        imageFormat: ImageFormat.jpeg,
        maxHeight: 480,
        quality: 70,
        timeMs: 500,
      );
      if (cut == null) return null;
      final made = File(cut);
      if (!await made.exists()) return null;
      return made.path == cached.path ? made : await made.rename(cached.path);
    } catch (e, s) {
      Methods.recordNonFatal(e, s, reason: 'Cutting a first frame for a chat video failed');
      return null;
    }
  }
}

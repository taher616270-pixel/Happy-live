import 'dart:async';
import 'dart:io';
import 'dart:math';

import 'package:ffmpeg_kit_flutter_new/ffmpeg_kit.dart';
import 'package:ffmpeg_kit_flutter_new/ffprobe_kit.dart';
import 'package:general/src/core/cache/asset_cache_base.dart';
import 'package:general/src/core/index.dart';
import 'package:image/image.dart' as img;
import 'package:path_provider/path_provider.dart';

/// Disk cache for alpha-channel gift videos.
///
/// The only cache that TRANSFORMS what it downloads. The source packs colour
/// and alpha side by side and which half is which varies per file, so each
/// asset is analysed once and re-encoded into the layout the player expects.
/// That gives every key a second `_processed` entry, which is why this manager
/// overrides [AssetCacheBase]'s Hive bookkeeping (values are PATHS, not keys)
/// and its eviction (dropping an original must take its processed companion
/// with it). Init, paths, temp-sweeping and the atomic download are inherited.
class AlphaAssetCacheManager extends AssetCacheBase {
  static final AlphaAssetCacheManager _instance =
      AlphaAssetCacheManager._internal();
  factory AlphaAssetCacheManager() => _instance;
  AlphaAssetCacheManager._internal() {
    initAsync();
  }

  @override
  String get boxName => 'alpha_cache_box';

  @override
  bool get onlyOurOrigin => true;

  @override
  int get maxCacheBytes => 300 * 1024 * 1024; // 300 MB

  @override
  String get logTag => '[AlphaCache]';

  /// Unique suffix for the FFmpeg output temp path, so two encodes of one
  /// asset never write the same file.
  static int _tmpSeq = 0;

  /// Processing-level dedup, on top of the inherited download-level one: two
  /// concurrent calls for one url used to run two FFmpeg processes writing the
  /// SAME output file, registering a corrupt result in Hive.
  final Map<String, Future<File?>> _inFlightProcessing = {};

  /// Hive holds the file PATH for every alpha entry rather than the key: a
  /// processed entry lives at a derived name and must be resolvable from the
  /// box alone.
  @override
  Future<void> saveCachedAsset(String cleanKey, File file) async {
    await ensureInitialized();
    try {
      await cacheBox?.put(cleanKey, file.path);
    } catch (e) {
      Methods.printLog('$logTag failed to save cached asset: $e');
    }
  }

  /// A caller asking for "the file" wants the PLAYABLE one, so this returns the
  /// re-encoded result, not the raw download.
  @override
  Future<File?> downloadWithProgress(
    String url, {
    Function(int, int)? onReceiveProgress,
    String? cleanKey,
  }) async {
    try {
      return await getProcessedVideoFile(url,
          onReceiveProgress: onReceiveProgress);
    } catch (e) {
      Methods.printLog('$logTag download failed for $url: $e');
      return null;
    }
  }

  /// Adds the progress callback the processing pipeline needs; the hit/miss
  /// path itself is the shared one.
  ///
  /// It did NOT used to be: this cache read a hit without touching the file's
  /// mtime, so its 300 MB size-cap LRU sorted by DOWNLOAD time and could evict
  /// a gift played daily ahead of one never played — and it left zero-byte
  /// leftovers on disk instead of dropping them. [takeDiskHit] fixes both.
  @override
  Future<File?> getCachedAsset(
    String url, {
    Function(int, int)? onReceiveProgress,
  }) async {
    await ensureInitialized();
    final resolved = resolveUrl(url);
    if (resolved == null) return null;
    final cleanKey = extractRelativePath(resolved);

    try {
      final hit = await takeDiskHit(cleanKey);
      if (hit != null) return hit;
      return await fetchAndVerify(resolved, cleanKey,
          onReceiveProgress: onReceiveProgress);
    } catch (e) {
      Methods.printLog('$logTag getCachedAsset error: $e');
      return await fetchAndVerify(resolved, cleanKey,
          onReceiveProgress: onReceiveProgress);
    }
  }

  /// Hive stores RELATIVE paths for processed entries (absolute Documents
  /// paths break on iOS after an app update changes the container UUID).
  /// Legacy absolute entries (start with '/') are still resolved as-is.
  String _resolveStoredPath(String stored) =>
      stored.startsWith('/') ? stored : '${getCachePath()}/$stored';

  Future<File?> getProcessedVideoFile(
    String url, {
    Function(int, int)? onReceiveProgress,
    Duration timeout = const Duration(seconds: 90),
  }) {
    // Processing-level dedup: two concurrent calls for the same url used to
    // run two FFmpeg processes writing the SAME output file -> corrupt file
    // registered in Hive. The second caller now awaits the first's result.
    final processedKey = '${extractRelativePath(url)}_processed';
    final inFlight = _inFlightProcessing[processedKey];
    if (inFlight != null) {
      return inFlight;
    }

    final future = _downloadAndProcessVideo(
      url,
      onReceiveProgress: onReceiveProgress,
      timeout: timeout,
    );
    _inFlightProcessing[processedKey] = future;
    future.whenComplete(() {
      if (identical(_inFlightProcessing[processedKey], future)) {
        _inFlightProcessing.remove(processedKey);
      }
    });
    return future;
  }

  Future<File?> _downloadAndProcessVideo(
    String url, {
    Function(int, int)? onReceiveProgress,
    Duration timeout = const Duration(seconds: 90),
  }) async {
    await ensureInitialized();

    final cleanKey = extractRelativePath(url);
    final processedKey = '${cleanKey}_processed';
    const total = 100;

    void report(int v) => onReceiveProgress?.call(v.clamp(0, total), total);

    // Phase boundaries
    const downloadEnd = 40;
    const analyzeEnd = 60;

    final cachedPath = cacheBox?.get(processedKey);
    if (cachedPath != null) {
      final cachedFile = File(_resolveStoredPath(cachedPath));
      if (await cachedFile.exists() && await cachedFile.length() > 0) {
        report(total);
        return cachedFile;
      } else {
        if (await cachedFile.exists()) await cachedFile.delete();
        await cacheBox?.delete(processedKey);
      }
    }

    // -------------------
    // 1) DOWNLOAD PROGRESS
    // -------------------
    final originalFile = await getCachedAsset(
      url,
      onReceiveProgress: (received, totalBytes) {
        if (totalBytes > 0) {
          final p = ((received / totalBytes) * downloadEnd).toInt();
          report(p);
        }
      },
    );

    if (originalFile == null || !await originalFile.exists()) {
      Methods.printLog('Download failed: $url');
      return null;
    }

    report(downloadEnd);

    // -------------------
    // 2) ANALYZE PHASE
    // -------------------
    String result;
    try {
      result = await ColorAnalyzer().detectColoredHalfFast(originalFile.path);
    } catch (e) {
      Methods.printLog('Analyze error: $e');
      return null;
    }

    report(analyzeEnd);

    final processedRelPath = '${cleanKey}_processed.mp4';
    final processedPath = '${getCachePath()}/$processedRelPath';
    final processedFile = File(processedPath);
    // FFmpeg writes to a unique ".tmp" path, renamed to the final path only on
    // verified success — a failed/killed/timed-out encode can never leave a
    // partial file at the cache path, and the orphan-temp sweep reclaims
    // leftovers. The ".tmp" extension hides the container from FFmpeg, so the
    // command passes "-f mp4" explicitly. Unlike a download this needs no
    // live-temp registration: [timeout] bounds the encode well inside the
    // sweep's orphan window, so it can never be swept mid-write.
    final processedTempPath =
        '$processedPath.${DateTime.now().microsecondsSinceEpoch}_${_tmpSeq++}.tmp';
    final processedTempFile = File(processedTempPath);

    String cmd = '';
    if (result == "left") {
      cmd = '-i "${originalFile.path}" '
          '-filter_complex "[0:v]crop=iw/2:ih:0:0[left];'
          '[0:v]crop=iw/2:ih:iw/2:0[right];'
          '[right][left]hstack=inputs=2[v]" '
          '-map "[v]" -map 0:a? -c:a copy '
          '-c:v libx264 -preset ultrafast -crf 18 '
          '-f mp4 "$processedTempPath"';
    } else if (result == "right") {
      cmd = '-i "${originalFile.path}" '
          '-filter_complex "[0:v]crop=iw/2:ih:iw/2:0[right];'
          '[0:v]crop=iw/2:ih:0:0[left];'
          '[left][right]hstack=inputs=2[v]" '
          '-map "[v]" -map 0:a? -c:a copy '
          '-c:v libx264 -preset ultrafast -crf 18 '
          '-f mp4 "$processedTempPath"';
    } else {
      return null;
    }

    // TRY TO GET DURATION (safer progress)
    double? durationSec;
    try {
      final infoSession =
          await FFprobeKit.getMediaInformation(originalFile.path);
      final info = infoSession.getMediaInformation();
      final durStr = info?.getDuration();
      durationSec = double.tryParse(durStr ?? "");
    } catch (_) {}

    // -------------------
    // 3) FFmpeg WITH PROGRESS
    // -------------------
    final ffmpegCompleter = Completer<void>();
    const ffmpegStart = analyzeEnd;
    const ffmpegEnd = total;
    bool isCompleted = false;
    // Publish gate: only a session that reports SUCCESS may be renamed onto
    // the cache path. A non-empty partial from a failed/killed/timed-out
    // encode must never be registered (it used to be served for a year).
    bool ffmpegSucceeded = false;

    void safeComplete() {
      if (!isCompleted) {
        isCompleted = true;
        if (!ffmpegCompleter.isCompleted) {
          ffmpegCompleter.complete();
        }
      }
    }

    try {
      await FFmpegKit.executeAsync(
        cmd,
        (session) async {
          try {
            final rc = await session.getReturnCode();
            if (rc != null && rc.isValueSuccess()) {
              ffmpegSucceeded = true;
            } else {
              Methods.printLog(
                  'FFmpeg failed with return code: ${rc?.getValue()}');
            }
          } catch (e) {
            Methods.printLog('FFmpeg session error: $e');
          } finally {
            safeComplete();
          }
        },
        (log) {
          // Log callback - can be used for debugging
        },
        (stats) {
          final timeMs = stats.getTime();
          if (timeMs > 0) {
            final currentSec = timeMs / 1000.0;
            double frac;

            if (durationSec != null && durationSec > 0) {
              frac = (currentSec / durationSec).clamp(0.0, 1.0);
            } else {
              // fallback – assume 60s max
              frac = (currentSec / 60.0).clamp(0.0, 1.0);
            }

            final p = ffmpegStart + ((ffmpegEnd - ffmpegStart) * frac).toInt();
            report(p);
          }
        },
      );

      // Wait with timeout to prevent infinite hang
      await ffmpegCompleter.future.timeout(
        timeout,
        onTimeout: () {
          Methods.printLog('FFmpeg processing timed out after $timeout');
          safeComplete();
        },
      );
    } catch (e) {
      Methods.printLog('FFmpeg execution error: $e');
      safeComplete();
    }

    if (ffmpegSucceeded && await processedTempFile.exists()) {
      final stat = await processedTempFile.stat();
      if (stat.size > 0) {
        // Atomic publish: rename the finished temp onto the final path, then
        // record the RELATIVE path in Hive (survives iOS container changes).
        await processedTempFile.rename(processedPath);
        await cacheBox?.put(processedKey, processedRelPath);
        report(total);
        return processedFile;
      }
    }
    // Failure (or empty output): reclaim the temp so partials never linger.
    if (await processedTempFile.exists()) {
      await processedTempFile.delete().catchError((_) => processedTempFile);
    }

    return null;
  }

  @override
  Future<int> getCacheSize() async {
    await ensureInitialized();
    final keys = cacheBox?.keys.cast<String>().toList() ?? [];
    int total = 0;
    for (final key in keys) {
      final path = cacheBox?.get(key);
      if (path == null) continue;
      final file = key.endsWith('_processed')
          ? File(_resolveStoredPath(path))
          : File('${getCachePath()}/$key');
      if (await file.exists()) {
        total += await file.length();
      }
    }
    return total;
  }

  @override
  Future<void> evictExpiredCache() async {
    try {
      await ensureInitialized();
      await sweepOrphanTemps();
      final keys = cacheBox?.keys.cast<String>().toList() ?? [];
      if (keys.isEmpty) return;

      final appPath = getCachePath();
      final now = DateTime.now();
      final fileMeta = <CachedFileMeta>[];

      for (final key in keys) {
        final isProcessed = key.endsWith('_processed');
        final storedPath = isProcessed ? cacheBox?.get(key) : '$appPath/$key';
        if (storedPath == null) {
          await cacheBox?.delete(key);
          continue;
        }

        final file =
            File(isProcessed ? _resolveStoredPath(storedPath) : storedPath);
        if (!await file.exists()) {
          await cacheBox?.delete(key);
          continue;
        }
        final stat = await file.stat();
        if (now.difference(stat.modified) > maxAge) {
          await file.delete();
          await cacheBox?.delete(key);
          if (!isProcessed) {
            final processedKey = '${key}_processed';
            final processedPath = cacheBox?.get(processedKey);
            if (processedPath != null) {
              final pFile = File(_resolveStoredPath(processedPath));
              if (await pFile.exists()) await pFile.delete();
              await cacheBox?.delete(processedKey);
            }
          }
        } else {
          fileMeta.add(CachedFileMeta(key, stat.size, stat.modified));
        }
      }

      int totalSize = fileMeta.fold(0, (sum, f) => sum + f.size);
      if (totalSize <= maxCacheBytes) return;

      fileMeta.sort((a, b) => a.modified.compareTo(b.modified));
      // An original's eviction cascades to its "_processed" companion, which
      // may ALSO have its own entry later in fileMeta. Track evicted keys so
      // that entry is skipped instead of decrementing totalSize a second time
      // (the double-subtract made eviction stop early and leave the cache
      // over its cap).
      final evicted = <String>{};
      for (final meta in fileMeta) {
        if (totalSize <= maxCacheBytes) break;
        if (evicted.contains(meta.key)) continue;
        final isProcessed = meta.key.endsWith('_processed');
        final storedPath =
            isProcessed ? cacheBox?.get(meta.key) : '$appPath/${meta.key}';
        if (storedPath != null) {
          final file =
              File(isProcessed ? _resolveStoredPath(storedPath) : storedPath);
          if (await file.exists()) await file.delete();
        }
        await cacheBox?.delete(meta.key);
        evicted.add(meta.key);
        totalSize -= meta.size;

        if (!isProcessed) {
          final processedKey = '${meta.key}_processed';
          if (evicted.contains(processedKey)) continue;
          final processedPath = cacheBox?.get(processedKey);
          if (processedPath != null) {
            final pFile = File(_resolveStoredPath(processedPath));
            if (await pFile.exists()) {
              totalSize -= await pFile.length();
              await pFile.delete();
            }
            await cacheBox?.delete(processedKey);
            evicted.add(processedKey);
          }
        }
      }
    } catch (e) {
      Methods.printLog('$logTag eviction error: $e');
    }
  }

  @override
  Future<void> clearAllCache() async {
    try {
      await ensureInitialized();
      final keys = cacheBox?.keys.cast<String>().toList() ?? [];
      final appPath = getCachePath();
      for (final key in keys) {
        final isProcessed = key.endsWith('_processed');
        final path = isProcessed ? cacheBox?.get(key) : '$appPath/$key';
        if (path != null) {
          final file = File(isProcessed ? _resolveStoredPath(path) : path);
          if (await file.exists()) await file.delete();
        }
      }
      await cacheBox?.clear();
    } catch (e) {
      Methods.printLog('$logTag clearAllCache error: $e');
    }
  }
}

class ColorAnalyzer {
  static final ColorAnalyzer _instance = ColorAnalyzer._internal();
  factory ColorAnalyzer() => _instance;
  ColorAnalyzer._internal();

  double _rgbToHue(double r, double g, double b) {
    final rf = r / 255.0;
    final gf = g / 255.0;
    final bf = b / 255.0;

    final maxVal = max(rf, max(gf, bf));
    final minVal = min(rf, min(gf, bf));
    final delta = maxVal - minVal;

    if (delta == 0) return 0.0;

    double hue;
    if (maxVal == rf) {
      hue = ((gf - bf) / delta) % 6;
    } else if (maxVal == gf) {
      hue = ((bf - rf) / delta) + 2;
    } else {
      hue = ((rf - gf) / delta) + 4;
    }

    hue *= 60;
    if (hue < 0) hue += 360;
    return hue;
  }

  double _rgbToSaturation(double r, double g, double b) {
    final rf = r / 255.0;
    final gf = g / 255.0;
    final bf = b / 255.0;

    final maxVal = max(rf, max(gf, bf));
    final minVal = min(rf, min(gf, bf));

    if (maxVal == 0) return 0.0;
    return (maxVal - minVal) / maxVal;
  }

  double _rgbToBrightness(double r, double g, double b) {
    final rf = r / 255.0;
    final gf = g / 255.0;
    final bf = b / 255.0;
    return max(rf, max(gf, bf));
  }

  double _colorDiversityFromDecoded(img.Image decoded) {
    final image =
        (decoded.width > 400) ? img.copyResize(decoded, width: 400) : decoded;
    final cropH = (image.height * 0.75).floor();
    final cropped = img.copyCrop(image,
        x: 0, y: 0, width: image.width, height: max(1, cropH));

    final hueBuckets = <int>{};
    int totalColoredPixels = 0;
    double totalSaturation = 0.0;
    double totalBrightness = 0.0;

    for (int y = 0; y < cropped.height; y++) {
      for (int x = 0; x < cropped.width; x++) {
        final pixel = cropped.getPixel(x, y);
        final r = pixel.r.toDouble();
        final g = pixel.g.toDouble();
        final b = pixel.b.toDouble();

        final sat = _rgbToSaturation(r, g, b);
        final brightness = _rgbToBrightness(r, g, b);

        if (sat < 0.15 && brightness > 0.9) continue;
        if (sat < 0.1) continue;
        if (brightness < 0.05) continue;

        final hue = _rgbToHue(r, g, b);
        final hueBucket = (hue / 15).floor();
        hueBuckets.add(hueBucket);

        totalColoredPixels++;
        totalSaturation += sat;
        totalBrightness += brightness;
      }
    }

    if (totalColoredPixels == 0) return 0.0;

    final averageSaturation = totalSaturation / totalColoredPixels;
    final averageBrightness = totalBrightness / totalColoredPixels;
    final hueVariety = hueBuckets.length / 24.0;

    final diversity = (hueVariety * 0.45) +
        (averageSaturation * 0.5) +
        (averageBrightness * 0.05);

    if (averageSaturation < 0.15) {
      return diversity * 0.5;
    }

    return min(1.0, diversity);
  }

  Future<double> _getVideoDuration(String videoPath) async {
    final session = await FFprobeKit.getMediaInformation(videoPath);
    final info = session.getMediaInformation();
    if (info != null) {
      final durationStr = info.getDuration();
      if (durationStr != null) {
        return double.tryParse(durationStr) ?? 0.0;
      }
    }
    return 0.0;
  }

  Future<String> detectColoredHalfFast(String videoPath) async {
    final tempDir = await getTemporaryDirectory();
    final List<String> tempFiles = []; // Track temp files for cleanup

    try {
      final duration = await _getVideoDuration(videoPath);

      // Handle invalid duration
      if (duration <= 0) {
        Methods.printLog('Invalid video duration: $duration');
        return "left"; // Default fallback
      }

      final minEdge = (duration <= 5.0) ? 0.01 : 0.5;

      final times = (duration <= 5.0)
          ? List.generate(3, (i) {
              final step = duration / 4;
              return ((i + 1) * step).clamp(minEdge, duration - minEdge);
            })
          : [
              (duration * 0.25).clamp(minEdge, duration - minEdge),
              (duration * 0.5).clamp(minEdge, duration - minEdge),
              (duration * 0.75).clamp(minEdge, duration - minEdge),
            ];

      double leftSum = 0.0;
      double rightSum = 0.0;
      int successfulFrames = 0;

      for (final t in times) {
        final thumbPath =
            '${tempDir.path}/frame_${t.toStringAsFixed(2)}_${DateTime.now().millisecondsSinceEpoch}.jpg';
        tempFiles.add(thumbPath);

        final cmd =
            '-ss $t -i "$videoPath" -vframes 1 -q:v 1 -vf scale=320:-2 "$thumbPath"';

        try {
          final session = await FFmpegKit.execute(cmd);
          final returnCode = await session.getReturnCode();

          if (returnCode == null || !returnCode.isValueSuccess()) {
            Methods.printLog('FFmpeg frame extraction failed at $t');
            continue;
          }
        } catch (e) {
          Methods.printLog('FFmpeg execute error at $t: $e');
          continue;
        }

        final thumbFile = File(thumbPath);
        if (await thumbFile.exists()) {
          try {
            final bytes = await thumbFile.readAsBytes();

            // Memory safety check
            if (bytes.isEmpty) {
              Methods.printLog('Empty frame file at $t');
              continue;
            }

            final decoded = img.decodeImage(bytes);

            if (decoded == null) {
              Methods.printLog('Failed to decode frame at $t');
              continue;
            }

            // Validate dimensions before cropping
            if (decoded.width < 2 || decoded.height < 1) {
              Methods.printLog(
                  'Invalid frame dimensions: ${decoded.width}x${decoded.height}');
              continue;
            }

            final halfW = decoded.width ~/ 2;

            // Ensure valid crop dimensions
            if (halfW < 1) {
              Methods.printLog('Invalid half width: $halfW');
              continue;
            }

            final leftImg = img.copyCrop(decoded,
                x: 0, y: 0, width: halfW, height: decoded.height);
            final rightImg = img.copyCrop(decoded,
                x: halfW,
                y: 0,
                width: decoded.width - halfW,
                height: decoded.height);

            Methods.printLog(
                'Frame at $t: Left width=${leftImg.width}, Right width=${rightImg.width}, Total width=${decoded.width}');

            leftSum += _colorDiversityFromDecoded(leftImg);
            rightSum += _colorDiversityFromDecoded(rightImg);
            successfulFrames++;
          } catch (e) {
            // Handle OutOfMemoryError and other decode exceptions
            Methods.printLog('Frame processing error at $t: $e');
            continue;
          }
        }
      }

      // Handle case where no frames were processed successfully
      if (successfulFrames == 0) {
        Methods.printLog('No frames processed successfully, using default');
        return "left";
      }

      Methods.printLog(
          'Left Sum: $leftSum, Right Sum: $rightSum (from $successfulFrames frames)');

      final result = leftSum > rightSum ? "left" : "right";
      Methods.printLog('Selected half: $result');
      return result;
    } catch (e) {
      Methods.printLog('detectColoredHalfFast error: $e');
      return "left"; // Default fallback on error
    } finally {
      // Clean up all temporary files
      for (final path in tempFiles) {
        try {
          final file = File(path);
          if (await file.exists()) {
            await file.delete();
          }
        } catch (e) {
          Methods.printLog('Failed to delete temp file $path: $e');
        }
      }
    }
  }
}

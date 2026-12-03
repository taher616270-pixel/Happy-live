import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:path_provider/path_provider.dart';
import 'package:general/src/core/network/swallowed.dart';

/// Release-safe, best-effort diagnostic logger for the lucky-gift pipeline.
///
/// `print`/`log` are stripped (or hidden, e.g. Huawei) in release builds, so the
/// LUCKYFLY trace is also appended to a plain text file on the device that can be
/// pulled WITHOUT root:
///
///   adb pull /storage/emulated/0/Android/data/<applicationId>/files/app_lucky.log
///
/// Contract:
/// - Never throws and never blocks the UI (fire-and-forget, all I/O guarded).
/// - Writes are serialized through a single internal future chain so concurrent
///   callers can't interleave or corrupt the file.
/// - If the storage path is unavailable, it silently no-ops.
/// - The file is truncated (oldest half dropped) once it exceeds [_maxBytes] so
///   it can never grow without bound.
class DuplicateLog {
  DuplicateLog._();

  static const String _fileName = 'app_duplicates.log';
  static const int _maxBytes = 1024 * 1024; // 1 MB cap.

  /// Serializes writes so overlapping fire-and-forget calls append in order
  /// and never race on the same file handle.
  static Future<void> _chain = Future<void>.value();

  /// Resolved once and reused; null means "resolution failed / unavailable".
  static File? _file;
  static bool _resolved = false;

  /// Appends a single timestamped line. Fire-and-forget: the returned future is
  /// the internal chain, callers do NOT need to await it.
  static void write(String msg) {
    // Chain off the previous write; swallow everything so a failure can never
    // surface to the caller or the global zone guard.
    _chain = _chain.then((_) => _append(msg)).catchError((swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'DuplicateLog.write'); });
  }

  static Future<void> _append(String msg) async {
    final file = await _resolveFile();
    if (file == null) return;
    try {
      final line = '${DateTime.now().toIso8601String()} $msg\n';
      await file.writeAsString(line, mode: FileMode.append, flush: false);
      await _capIfNeeded(file);
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'DuplicateLog._append');
      // Best-effort: ignore I/O errors (no storage, permission, full disk).
    }
  }

  static Future<File?> _resolveFile() async {
    if (_resolved) return _file;
    _resolved = true;
    try {
      final dir = await getExternalStorageDirectory();
      if (dir == null) return _file = null;
      _file = File('${dir.path}/$_fileName');
    } catch (_) {
      _file = null;
    }
    return _file;
  }

  /// Keeps the file under [_maxBytes] by dropping the oldest half when the cap
  /// is exceeded, so the most recent trace is always preserved.
  static Future<void> _capIfNeeded(File file) async {
    try {
      final len = await file.length();
      if (len <= _maxBytes) return;
      final content = await file.readAsString();
      final keepFrom = content.length - (_maxBytes ~/ 2);
      var trimmed = keepFrom > 0 ? content.substring(keepFrom) : content;
      // Start the truncated file on a clean line boundary.
      final nl = trimmed.indexOf('\n');
      if (nl != -1 && nl + 1 < trimmed.length) {
        trimmed = trimmed.substring(nl + 1);
      }
      await file.writeAsString(trimmed, flush: false);
    } catch (swallowedError, swallowedStack) { logSwallowed(swallowedError, swallowedStack, 'DuplicateLog._capIfNeeded');
      // If trimming fails, leave the file as-is rather than risk losing data.
    }
  }
}

// TEMP — تشخيص تكرار التسليم، يُزال بعد الحسم
/// Appends one delivered data frame to the release-safe log so the UTD Stream
/// duplicate investigation can be closed from a real device.
///
/// Reading (agreed with UTD Stream): same [id] twice = transport duplicate;
/// two different ids for one ordinary gift = expected (app + backend each
/// publish one); three ids on `showLuckyGiftAnimation` = a real repeated send;
/// three ids ~6.15s apart = the retry-after-timeout path.
///
/// [id] and [senderIdentity] come from the kit's `dataFrameStream`. They are
/// null on the audio room until `utd_audio_room_kit` exposes that stream
/// (3.4.0 keeps its room manager private), so that surface logs type+timing
/// only.
void logDuplicate({
  required String surface,
  required Map<String, dynamic> payload,
  String? id,
  String? senderIdentity,
}) {
  DuplicateLog.write('[dup] surface=$surface id=${id ?? '-'} '
      'from=${senderIdentity ?? 'server'} type=${_duplicateType(payload)} '
      'us=${DateTime.now().microsecondsSinceEpoch}');
}

// TEMP — تشخيص تكرار التسليم، يُزال بعد الحسم
/// Pulls the message type out of either envelope the room accepts: the
/// client-published `{messageContent: {message: ...}}`, or the backend's
/// `{Action, MessageContent: <json string | map>}` (capital M) which wraps
/// either the content map itself or another `messageContent` map.
String _duplicateType(Map<String, dynamic> payload) {
  // Literals, not the room's constants: this file is core and must not reach
  // into features for two keys it drops again when the probe is removed.
  final client = payload['messageContent'];
  if (client is Map && client['message'] != null) return '${client['message']}';

  Object? server = payload['MessageContent'];
  if (server is String && server.isNotEmpty) {
    try {
      server = jsonDecode(server);
    } catch (_) {
      return '?';
    }
  }
  if (server is Map) {
    final inner = server['messageContent'];
    if (inner is Map && inner['message'] != null) return '${inner['message']}';
    if (server['message'] != null) return '${server['message']}';
  }
  return '?';
}

import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:utd_media_client/utd_media_client.dart';

/// The host's music player of the room (Android): one song at a time, played into the room through the audio library's own player
/// (`UtdmMusicPlayer`). The song goes into the echo canceller's reference, so it does not echo; "send it to everyone" also mixes it into the
/// audio the room hears (off by default).
///
/// The app supplies the file (`UTDAudioRoomConfig.musicFilePicker`); this class only plays it.
class UTDMusicController {
  UTDMusicController({UtdmMusicPlayer? player}) : player = player ?? UtdmMusicPlayer.instance;

  /// The player of the audio library (a test replaces it with one on a fake channel).
  final UtdmMusicPlayer player;

  /// The name of the loaded song (the last part of its path), or null while nothing is loaded.
  final ValueNotifier<String?> fileName = ValueNotifier(null);

  /// Whether the song is mixed into what everybody in the room hears. Off by default.
  final ValueNotifier<bool> sendToAll = ValueNotifier(false);

  /// The volume of the song on this phone, 0 to 1.
  final ValueNotifier<double> localVolume = ValueNotifier(1);

  /// The volume of the song in the room (used while [sendToAll] is on), 0 to 1.
  final ValueNotifier<double> roomVolume = ValueNotifier(1);

  /// What the player is doing; the screen draws from it.
  ValueListenable<UtdmMusicStatus> get status => player.status;

  /// Whether the player exists here (Android).
  static bool get isAvailable => UtdmMusicPlayer.isAvailable;

  bool _disposed = false;

  /// The last part of a path or URL: the name shown for the song.
  @visibleForTesting
  static String nameOf(String uri) {
    var s = uri;
    final q = s.indexOf('?');
    if (q >= 0) s = s.substring(0, q);
    s = Uri.decodeFull(s);
    final i = s.lastIndexOf('/');
    final name = i >= 0 ? s.substring(i + 1) : s;
    return name.isEmpty ? uri : name;
  }

  /// Asks the app for a file and plays it: loads it, applies the volumes and the room choice, waits until it is ready, then plays. A
  /// refusal (no file picked) changes nothing. Throws `UtdmMusicUnavailableException` where the player does not exist.
  Future<void> pick(Future<String?> Function() picker) async {
    final uri = await picker();
    if (_disposed || uri == null || uri.trim().isEmpty) return;
    await open(uri);
  }

  /// Loads [uri] (a path, a `content://` URI or an `http(s)://` URL) and plays it.
  Future<void> open(String uri) async {
    player.follow();
    fileName.value = nameOf(uri);
    await player.load(uri);
    await player.setLocalVolume(localVolume.value);
    await player.setPublishVolume(roomVolume.value);
    await player.setPublishEnabled(sendToAll.value);
    final ok = await _whenReady();
    if (_disposed) return;
    if (ok) {
      await player.play();
    } else if (status.value.state == UtdmMusicState.error) {
      fileName.value = null;
    }
  }

  /// Waits (up to ten seconds) for the song to be ready; false when it failed or never got ready.
  Future<bool> _whenReady() async {
    bool ready(UtdmMusicState s) => s == UtdmMusicState.ready || s == UtdmMusicState.playing || s == UtdmMusicState.paused || s == UtdmMusicState.stopped;
    if (ready(status.value.state)) return true;
    final done = Completer<bool>();
    void check() {
      final s = status.value.state;
      if (done.isCompleted) return;
      if (ready(s)) done.complete(true);
      if (s == UtdmMusicState.error) done.complete(false);
    }

    status.addListener(check);
    try {
      return await done.future.timeout(const Duration(seconds: 10), onTimeout: () => false);
    } finally {
      status.removeListener(check);
    }
  }

  /// Play when stopped, pause when playing, resume when paused.
  Future<void> togglePlay() {
    switch (status.value.state) {
      case UtdmMusicState.playing:
        return player.pause();
      case UtdmMusicState.paused:
        return player.resume();
      case UtdmMusicState.ready:
      case UtdmMusicState.stopped:
        return player.play();
      case UtdmMusicState.idle:
      case UtdmMusicState.loading:
      case UtdmMusicState.error:
        return Future<void>.value();
    }
  }

  Future<void> stop() => player.stop();

  Future<void> seekTo(int ms) => player.seekTo(ms);

  Future<void> setLocalVolume(double v) {
    localVolume.value = v.clamp(0.0, 1.0);
    return player.setLocalVolume(localVolume.value);
  }

  Future<void> setRoomVolume(double v) {
    roomVolume.value = v.clamp(0.0, 1.0);
    return player.setPublishVolume(roomVolume.value);
  }

  Future<void> setSendToAll(bool on) {
    sendToAll.value = on;
    return player.setPublishEnabled(on);
  }

  /// The user left the room: the song stops, is no longer sent to the room, and the name is forgotten.
  Future<void> reset() async {
    fileName.value = null;
    sendToAll.value = false;
    if (!UtdmMusicPlayer.isAvailable) return;
    await player.stop();
    await player.setPublishEnabled(false);
  }

  void dispose() {
    _disposed = true;
  }
}

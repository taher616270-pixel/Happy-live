import 'package:flutter/foundation.dart';
import 'package:general/src/core/ui/app_voice_player.dart';
import 'package:general/src/core/utils/cache/hive_manager.dart';
import 'package:general/src/core/utils/cache/keys_manager.dart';
import 'package:general/src/features/messages/domain/entities/messages_entity.dart';

/// The speed a voice note plays at (1, then 1.5, then 2, like WhatsApp). One choice for every conversation, kept on the phone.
class VoicePlaybackPrefs {
  VoicePlaybackPrefs._();

  static const String _key = 'voice_playback_speed';

  static ValueNotifier<double>? _speed;

  /// The current speed; listen to it to redraw the speed chip when another note changes it.
  static ValueNotifier<double> get speed => _speed ??= ValueNotifier<double>(_read());

  static double _read() {
    final stored = HiveManager().getData<double>(KeysManager.USER_BOX, _key);
    return AppVoicePlayer.speeds.contains(stored) ? stored! : 1;
  }

  static Future<void> setSpeed(double value) async {
    speed.value = AppVoicePlayer.speeds.contains(value) ? value : 1;
    await HiveManager().saveData(KeysManager.USER_BOX, _key, speed.value);
  }

  /// Forget what was read (a new account, a test).
  @visibleForTesting
  static void reset() => _speed = null;
}

/// The voice note that follows another one in a conversation: what is needed to start it by itself when the first one ends.
class VoiceRef {
  const VoiceRef({required this.url, required this.isLocal, this.seconds});

  final String url;
  final bool isLocal;
  final int? seconds;

  /// The voice note a message is, or null for any other message (so only a voice that comes right after one is chained).
  static VoiceRef? of(MessagesEntity? entity, String Function(String? file) resolve) {
    if (entity == null || entity.type != 'voice') return null;
    final file = entity.albums?.file;
    if (file == null || file.isEmpty) return null;
    final local = entity.albums?.isLocal ?? false;
    return VoiceRef(url: local ? file : resolve(file), isLocal: local, seconds: int.tryParse(entity.albums?.duration ?? ''));
  }
}

import 'package:general/src/core/base/remote_settings_listeners.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/profile_assets.dart';

/// The cover of a person with no cover photo. The picture that ships with the feature is always under it; when the server's settings carry a link
/// (`profile_default_cover`, set by the admin) that picture is drawn over it, so a new one shows with no update of the app. The last link is kept on the
/// device, so the first frame of the next start already has it.
abstract final class ProfileDefaultCover {
  static const String settingKey = 'profile_default_cover';
  static const String _stored = 'profile_default_cover_url';

  static final ValueNotifier<String?> _link = ValueNotifier<String?>(null);

  /// The link the server last sent ('' = none); null until read.
  static ValueListenable<String?> get link => _link;

  /// Starts listening to the settings answer (the module calls it once).
  static void listen() => RemoteSettings.listen(apply);

  static void apply(Map<String, dynamic> json) {
    final raw = json[settingKey];
    final next = raw is String ? raw.trim() : '';
    if (_link.value == next) return;
    _link.value = next;
    if (keepOnDevice) HiveManager().saveData(KeysManager.USER_BOX, _stored, next);
  }

  static String current() {
    final held = _link.value;
    if (held != null) return held;
    try {
      return keepOnDevice ? HiveManager().getData<String>(KeysManager.USER_BOX, _stored) ?? '' : '';
    } catch (_) {
      return '';
    }
  }

  /// Tests turn the device storage and the network picture off.
  @visibleForTesting
  static bool keepOnDevice = true;

  @visibleForTesting
  static Widget Function(String url)? serverImageBuilder;

  @visibleForTesting
  static void reset() {
    _link.value = null;
    keepOnDevice = true;
    serverImageBuilder = null;
  }
}

/// The default cover, filling its box (the one the cover carousel gives it).
class ProfileDefaultCoverView extends StatelessWidget {
  const ProfileDefaultCoverView({super.key});

  static Widget _network(String url) => ImageViewWidget(
        url: url,
        boxFit: BoxFit.cover,
        width: double.infinity,
        height: double.infinity,
        hideStates: true,
        skipLoadingPlaceholder: true,
      );

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String?>(
      valueListenable: ProfileDefaultCover.link,
      builder: (context, _, __) {
        final url = ProfileDefaultCover.current();
        return Stack(
          fit: StackFit.expand,
          children: [
            Image.asset(ProfileAssets.profileDefaultCover, fit: BoxFit.cover),
            if (url.isNotEmpty)
              KeyedSubtree(
                key: const ValueKey('profile_default_cover_server'),
                child: (ProfileDefaultCover.serverImageBuilder ?? _network)(url),
              ),
          ],
        );
      },
    );
  }
}

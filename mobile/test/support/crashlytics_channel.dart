// What real code sends to the Crashlytics plugin, read at the plugin's own channels (no seam in the code under test): a Firebase
// app whose Crashlytics starts (collection on), and the host calls recordError / log / setCustomKey answered and written down.
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_core_platform_interface/test.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

const _host = 'dev.flutter.pigeon.firebase_crashlytics_platform_interface.FirebaseCrashlyticsHostApi.';

/// The core mock of firebase_core, with the constant Crashlytics needs to start (plain `setupFirebaseCoreMocks()` trips an assert
/// that the app swallows, so nothing would ever be sent).
class _App extends MockFirebaseApp {
  static final _constants = <String?, Object?>{
    'plugins.flutter.io/firebase_crashlytics': <String?, Object?>{'isCrashlyticsCollectionEnabled': true},
  };

  @override
  Future<List<CoreInitializeResponse>> initializeCore() async => [
        for (final r in await super.initializeCore()) CoreInitializeResponse(name: r.name, options: r.options, pluginConstants: _constants),
      ];
}

/// Reads the pigeon messages of the plugin without its private codec: a custom value (type 128 and up) is read as the list it was
/// written from.
class _AnyCodec extends StandardMessageCodec {
  const _AnyCodec();

  @override
  Object? readValueOfType(int type, ReadBuffer buffer) => type >= 128 ? readValue(buffer) : super.readValueOfType(type, buffer);
}

abstract final class CrashlyticsChannel {
  /// One `recordError` per issue sent.
  static final issues = <String>[];

  /// The `fatal` flag of each issue, in order.
  static final fatal = <bool>[];

  /// The `log` lines.
  static final logs = <String>[];

  /// The custom keys, last value wins.
  static final keys = <String, String>{};

  static bool _installed = false;

  /// Call in setUpAll, after `TestWidgetsFlutterBinding.ensureInitialized()`.
  static Future<void> install() async {
    clear();
    if (_installed) return;
    _installed = true;
    TestFirebaseCoreHostApi.setUp(_App());
    await Firebase.initializeApp();
    final messenger = TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger;
    final ok = const StandardMessageCodec().encodeMessage(<Object?>[null]);
    messenger.setMockMessageHandler('${_host}recordError', (data) async {
      issues.add('recordError');
      // [RecordErrorRequest] as its field list: exception, information, reason, fatal, ...
      final request = (const _AnyCodec().decodeMessage(data) as List<Object?>).first as List<Object?>;
      fatal.add(request[3] == true);
      return ok;
    });
    messenger.setMockMessageHandler('${_host}log', (data) async {
      final args = const StandardMessageCodec().decodeMessage(data) as List<Object?>;
      logs.add('${args.first}');
      return ok;
    });
    messenger.setMockMessageHandler('${_host}setCustomKey', (data) async {
      final args = const StandardMessageCodec().decodeMessage(data) as List<Object?>;
      keys['${args[0]}'] = '${args[1]}';
      return ok;
    });
  }

  static void clear() {
    issues.clear();
    fatal.clear();
    logs.clear();
    keys.clear();
  }

  /// The plugin calls are not awaited by the app: let them land.
  static Future<void> settle() async {
    for (var i = 0; i < 5; i++) {
      await Future<void>.delayed(Duration.zero);
    }
  }
}

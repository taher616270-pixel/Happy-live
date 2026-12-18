import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/payload_keys.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/data/model/config_model.dart';
import 'package:general/src/features/auth/presentation/splash/config_app/config_app_bloc.dart';

/// What the app-check answer holds about the panel's colours, and what the app keeps of it on the device: the colour flag
/// is read from `cache_update.color_time` by the one field that carries it, and the body theme keeps what the screens read
/// (type, the gradients, the image) and nothing that no screen reads.
void main() {
  late Directory hiveDir;

  setUpAll(() async {
    TestWidgetsFlutterBinding.ensureInitialized();
    hiveDir = await Directory.systemTemp.createTemp('appgo_config_flags_test');
    Hive.init('${hiveDir.path}/hive');
  });

  tearDownAll(() async {
    await Hive.close();
    try {
      hiveDir.deleteSync(recursive: true);
    } on FileSystemException {
      // left for the OS temp cleanup
    }
  });

  setUp(() async {
    PayloadKeys.clear();
    if (Hive.isBoxOpen(KeysManager.USER_BOX)) await Hive.box(KeysManager.USER_BOX).clear();
    await Hive.openBox(KeysManager.USER_BOX);
  });

  tearDown(PayloadKeys.clear);

  Map<String, dynamic> answer({bool colorTime = false, Map<String, dynamic>? bodyTheme}) => {
        'is_auth': false,
        'cache_update': {'color_time': colorTime, 'background': false},
        'is_body_theme_enabled': bodyTheme != null,
        if (bodyTheme != null) 'background_body_theme': bodyTheme,
      };

  test('the colour flag follows cache_update.color_time', () {
    expect(ConfigModel.fromJson(answer(colorTime: true)).isColorUpdated, isTrue);
    expect(ConfigModel.fromJson(answer(colorTime: false)).isColorUpdated, isFalse);
  });

  test('the body theme keeps its type, gradients and image on the device', () async {
    final config = ConfigModel.fromJson(answer(bodyTheme: {
      'type': 'gradient',
      'color': '#123456',
      'gradient_one': '#111111',
      'gradient_two': '#222222',
      'gradient_three': '#333333',
      'image': 'bg/body.png',
    }));

    cacheConfigValues(config);
    await pumpEventQueue(); // the saves are asynchronous: the box holds them after the queue has run

    final box = Hive.box(KeysManager.USER_BOX);
    expect(box.get(KeysManager.BODY_THEME_TYPE_KEY), 'gradient');
    expect(box.get(KeysManager.BODY_THEME_GRADIENT_ONE_KEY), '#111111');
    expect(box.get(KeysManager.BODY_THEME_GRADIENT_TWO_KEY), '#222222');
    expect(box.get(KeysManager.BODY_THEME_GRADIENT_THREE_KEY), '#333333');
    expect(box.get(KeysManager.BODY_THEME_IMAGE_KEY), 'bg/body.png');
  });

  test('the body theme single colour is not written: no screen reads it', () async {
    cacheConfigValues(ConfigModel.fromJson(answer(bodyTheme: {'type': 'color', 'color': '#123456'})));
    await pumpEventQueue();

    expect(Hive.box(KeysManager.USER_BOX).get(KeysManager.BODY_THEME_TYPE_KEY), 'color', reason: 'the saves ran');
    expect(Hive.box(KeysManager.USER_BOX).containsKey('body_theme_color'), isFalse);
  });

  test('the support object of the app-check answer reaches SupportContact, and an answer without it keeps it', () {
    SupportContact.current = null;
    addTearDown(() => SupportContact.current = null);
    ConfigModel.fromJson({...answer(), 'support': const {'email': 'help@example.com', 'phone': '+201001234567', 'whatsapp': null}});
    expect(SupportContact.current?.email, 'help@example.com');
    expect(SupportContact.current?.phone, '+201001234567');
    ConfigModel.fromJson(answer());
    expect(SupportContact.current?.email, 'help@example.com');
  });
}

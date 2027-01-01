import 'dart:convert';
import 'dart:io';

import 'package:easy_localization/src/localization.dart';
import 'package:easy_localization/src/translations.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/vip/domain/entity/vip_bag_item_entity.dart' as bag;
import 'package:general/src/features/vip/domain/entity/vip_center_entity.dart';
import 'package:general/src/features/vip/domain/use_case/buy_vip_use_case.dart';
import 'package:general/src/features/vip/domain/use_case/get_vip_center_use_case.dart';
import 'package:general/src/features/vip/domain/use_case/get_vip_theme_settings_uc.dart';
import 'package:general/src/features/vip/domain/use_case/get_vip_user_bag_uc.dart';
import 'package:general/src/features/vip/domain/use_case/send_vip_uc.dart';
import 'package:general/src/features/vip/domain/use_case/use_vip.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_api.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_cubit.dart';
import 'package:general/src/features/vip/presentation/center/vip_center_models.dart';
import 'package:general/src/features/vip/vip.dart';
import 'package:general/src/features/vip/vip_parameters.dart';

import '../../support/translation_files.dart';

/// What the VIP screens need to be drawn in a test: the blocs they ask for (they never ask the network: every event is dropped and recorded), a
/// signed-in user, levels, a bag, settings and gifts to show, and the wiring `lib/src/core/app.dart` puts around every screen.
class _NoCenter implements GetVipCenterUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _NoUse implements UseVipUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

/// The send use case: records the parameter it was given and answers with [answer] (a Right by default).
class FakeSendVip implements SendVipUc {
  final List<BuyVipParameter> sent = [];
  @override
  dynamic noSuchMethod(Invocation i) => null;
  @override
  ResultFuture<String> call(BuyVipParameter parameter) async {
    sent.add(parameter);
    return const Right('ok');
  }
}

class _NoBag implements GetVipUserBagUc {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _NoTheme implements GetVipThemeSettingsUc {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class _NoBuy implements BuyVipUseCase {
  @override
  dynamic noSuchMethod(Invocation i) => null;
}

class FakeVipCenter extends VipCenterBloc {
  FakeVipCenter()
      : super(
          fetchVipCenterUseCase: _NoCenter(),
          useVipUseCase: _NoUse(),
          sendVips: FakeSendVip(),
          getVipMyBag: _NoBag(),
        );
  final List<VipCenterEvents> events = [];
  void show(VipStates s) => emit(s);
  @override
  void add(VipCenterEvents event) => events.add(event);
}

class _FakeTheme extends GetVipThemeSettingsBloc {
  _FakeTheme() : super(_NoTheme());
  @override
  void add(BaseGetVipThemeSettingsEvent event) {}
}

class FakeBuy extends BuyVipBloc {
  FakeBuy() : super(buyVipUseCase: _NoBuy());
  final List<BuyVipEvent> bought = [];
  @override
  void add(BaseBuyVipEvent event) => bought.add(event as BuyVipEvent);
}

/// The centre's server answers, set by the test; every call is recorded.
class FakeVipCenterApi implements VipCenterApi {
  VipSettingsData settingsAnswer = const VipSettingsData();
  List<VipGiftEntry> giftsAnswer = const [];
  final Map<String, VipRecipient> people = {};
  final List<(int, bool)> switched = [];
  final List<String> looked = [];
  bool refuseSwitch = false;

  @override
  ResultFuture<VipSettingsData> settings() async => Right(settingsAnswer);

  @override
  ResultFuture<VipSettingRow> switchPrivilege(int type, bool on) async {
    switched.add((type, on));
    if (refuseSwitch) return Left(const DefaultError('refused'));
    return Right(settingsAnswer.rows.firstWhere((r) => r.type == type).withOn(on));
  }

  @override
  ResultFuture<List<VipGiftEntry>> gifts() async => Right(giftsAnswer);

  @override
  ResultFuture<VipRecipient> recipient(String number) async {
    looked.add(number);
    final who = people[number];
    return who == null ? Left(const NotFound('no')) : Right(who);
  }
}

/// When set, the sample data carries a picture URL for each file name asked (the shots tool serves real files there); null leaves every picture empty.
String Function(String name)? vipTestPicture;

String _pic(String name) => vipTestPicture?.call(name) ?? '';

/// The six privileges of the sample data, by their `type`, with the file of the design set that draws each.
/// The kinds the OPEN features register with a button of the user's own (`user_switch`): VIP's icon, the store's coloured name, the profile's hide-country
/// and hide-visits, the chat's hidden last seen. No other kind is listed: a feature that is not installed registers nothing.
const _privilegeFiles = {10: 'vip_icon', 18: 'colored_name', 13: 'hide_country', 19: 'spy_mode', 20: 'hide_online_status'};
const _levelPrivilegeTypes = [10, 18, 13, 19, 20];

/// The name each kind has on the phone (the registering feature's own text).
String vipTestPrivilegeName(int type, {bool arabic = false}) => switch (type) {
      10 => arabic ? 'أيقونة VIP' : 'VIP Icon',
      18 => arabic ? 'الاسم الملوّن' : 'Colored Name',
      13 => arabic ? 'إخفاء الدولة' : 'Hide Country',
      19 => arabic ? 'إخفاء الزيارات' : 'Hide profile visits',
      20 => arabic ? 'اخفاء وقت الاتصال' : 'Hidden last seen',
      _ => throw ArgumentError('no such kind in the sample: $type'),
    };

String _privilegePic(int type, bool active) => _pic('' + _privilegeFiles[type]! + (active ? '_active' : '_inactive'));

PrivilegsEntity _privilege(int id, String name, bool active) => PrivilegsEntity(id: id, name: name, title: name, img1: _privilegePic(_levelPrivilegeTypes[id % _levelPrivilegeTypes.length], active), img2: '', active: active);

String _privilegeName(bool arabic, int n) => vipTestPrivilegeName(_levelPrivilegeTypes[n - 1], arabic: arabic);

/// Level 1 and 3 carry no colour (the roles stand in), level 2 carries the colours the server sends with a level.
List<VipCenterEntity> sampleVipLevels({bool arabic = false}) => [
      VipCenterEntity(
        id: 1,
        level: 1,
        name: 'VIP 1',
        img1: _pic('badge_lv1'),
        price: 1000000,
        expire: 30,
        privilgesData: [for (var i = 0; i < 5; i++) _privilege(i, _privilegeName(arabic, i + 1), i < 3)],
      ),
      VipCenterEntity(
        id: 2,
        level: 2,
        name: 'VIP 2',
        img1: _pic('badge_lv2'),
        price: 2500000,
        expire: 30,
        colors: const VipLevelColors(background: '#1B2A49', gold: '#F0C040', goldLight: '#FFE9A0'),
        privilgesData: [for (var i = 0; i < 5; i++) _privilege(i, _privilegeName(arabic, i + 1), i < 4)],
      ),
      VipCenterEntity(
        id: 3,
        level: 3,
        name: 'VIP 3',
        img1: _pic('badge_lv3'),
        price: 30000,
        expire: 30,
        privilgesData: [for (var i = 0; i < 5; i++) _privilege(i, _privilegeName(arabic, i + 1), true)],
      ),
    ];

int _inDays(int days) => DateTime.now().add(Duration(days: days)).millisecondsSinceEpoch ~/ 1000;

/// Five VIPs in the bag: VIP 2 running (12 of 30 days left), VIP 1 stopped, two never started (VIP 1 for 7 days, VIP 3 for 30) and one that has ended.
List<bag.VipBagItemEntity> sampleVipBag({bool arabic = false}) => [
      bag.VipBagItemEntity(targetId: 11, isBuyed: true, isUsed: true, using: true, state: bag.VipBagItemEntity.stateActive, endsAt: _inDays(12), totalDays: 30, vip: bag.VipEntity(id: 2, level: 2, name: 'VIP 2', img: _pic('badge_lv2'))),
      bag.VipBagItemEntity(targetId: 12, isBuyed: true, isUsed: false, using: true, state: bag.VipBagItemEntity.statePaused, endsAt: _inDays(3), totalDays: 5, vip: bag.VipEntity(id: 1, level: 1, name: 'VIP 1', img: _pic('badge_lv1'))),
      bag.VipBagItemEntity(targetId: 13, isBuyed: true, isUsed: false, using: false, state: bag.VipBagItemEntity.stateBag, totalDays: 7, vip: bag.VipEntity(id: 1, level: 1, name: 'VIP 1', img: _pic('badge_lv1'))),
      bag.VipBagItemEntity(targetId: 14, isBuyed: true, isUsed: false, using: false, state: bag.VipBagItemEntity.stateBag, totalDays: 30, vip: bag.VipEntity(id: 3, level: 3, name: 'VIP 3', img: _pic('badge_lv3'))),
      bag.VipBagItemEntity(targetId: 15, isBuyed: true, isUsed: false, using: true, state: bag.VipBagItemEntity.stateEnded, endsAt: _inDays(-4), totalDays: 30, vip: bag.VipEntity(id: 1, level: 1, name: 'VIP 1', img: _pic('badge_lv1'))),
    ];

/// The settings of the sample user: VIP 2 unlocks four privileges (every one has a button), one more opens at VIP 3.
VipSettingsData sampleVipSettings({bool arabic = false}) => VipSettingsData(level: 2, unlocked: 4, total: 5, rows: [
      VipSettingRow(type: 10, name: vipTestPrivilegeName(10, arabic: arabic), title: arabic ? 'تظهر بجانب اسمك' : 'Shown next to your name', unlocked: true, switchable: true, isOn: true, minLevel: 1, minLevelName: 'VIP 1', img1: _privilegePic(10, true)),
      VipSettingRow(type: 18, name: vipTestPrivilegeName(18, arabic: arabic), unlocked: true, switchable: true, isOn: true, minLevel: 1, minLevelName: 'VIP 1', img1: _privilegePic(18, true)),
      VipSettingRow(type: 13, name: vipTestPrivilegeName(13, arabic: arabic), unlocked: true, switchable: true, isOn: false, minLevel: 2, minLevelName: 'VIP 2', img1: _privilegePic(13, true)),
      VipSettingRow(type: 19, name: vipTestPrivilegeName(19, arabic: arabic), unlocked: true, switchable: true, isOn: true, minLevel: 2, minLevelName: 'VIP 2', img1: _privilegePic(19, true)),
      VipSettingRow(type: 20, name: vipTestPrivilegeName(20, arabic: arabic), unlocked: false, switchable: true, isOn: false, minLevel: 3, minLevelName: 'VIP 3', img1: _privilegePic(20, false)),
    ]);

/// What the wallet registers under `wallet.coin_icon` (a round coin mark of the size asked), so a screen that draws the currency shows it as on a phone.
void registerVipTestCoinIcon() {
  Places.register(
    'wallet.coin_icon',
    PlaceEntry(id: 'coin', feature: 'wallet', data: {
      'build': (Map<String, Object?> args) {
        final double size = ((args['size'] ?? args['width'] ?? args['height']) as num?)?.toDouble() ?? 24;
        return Container(
          width: size,
          height: size,
          decoration: const BoxDecoration(shape: BoxShape.circle, gradient: LinearGradient(colors: [Color(0xFFFFD54F), Color(0xFFF59E0B)])),
          alignment: Alignment.center,
          child: Text('C', style: TextStyle(fontSize: size * 0.55, fontWeight: FontWeight.w800, color: const Color(0xFF7A4A00))),
        );
      },
    }),
  );
}

/// Everything the VIP screens ask for, registered in GetIt and filled: [center] is the levels-and-bag bloc, [api] the centre's answers, [buy] and [send]
/// record what the screens do. The caller resets GetIt in a tearDown.
({FakeVipCenter center, FakeVipCenterApi api, FakeBuy buy, FakeSendVip send}) registerVipScreenBlocs({bool arabic = false, bool member = true}) {
  final center = FakeVipCenter();
  final api = FakeVipCenterApi()
    ..settingsAnswer = member ? sampleVipSettings(arabic: arabic) : VipSettingsData(total: 5, rows: [for (final r in sampleVipSettings(arabic: arabic).rows) VipSettingRow(type: r.type, name: r.name, img1: _privilegePic(r.type, true), unlocked: false, switchable: r.switchable, minLevel: r.minLevel, minLevelName: r.minLevelName)])
    ..giftsAnswer = [
      VipGiftEntry(id: 1, sent: true, level: 1, days: 7, userName: arabic ? 'سارة محمود' : 'Sara Mahmoud'),
      VipGiftEntry(id: 2, sent: false, level: 2, days: 30, userName: arabic ? 'منى علي' : 'Mona Ali'),
    ];
  final send = FakeSendVip();
  final buy = FakeBuy();
  GetIt.instance
    ..registerSingleton<VipCenterBloc>(center)
    ..registerSingleton<GetVipThemeSettingsBloc>(_FakeTheme())
    ..registerSingleton<BuyVipBloc>(buy)
    ..registerSingleton<VipCenterApi>(api)
    ..registerSingleton<VipCenterCubit>(VipCenterCubit(api))
    ..registerSingleton<SendVipUc>(send);
  final bagRows = sampleVipBag(arabic: arabic);
  center.show(VipStates(
    requestState: RequestState.loaded,
    requestStateVipBag: RequestState.loaded,
    vip: sampleVipLevels(arabic: arabic),
    vipBag: member ? bagRows : [for (final r in bagRows) if (r.state != bag.VipBagItemEntity.stateActive) r],
  ));
  return (center: center, api: api, buy: buy, send: send);
}

/// The Arabic a phone shows: the app's own Arabic, the server's base words and the VIP module's Arabic (the module delivers it), loaded the
/// way easy_localization does, with Arabic in the Hive language key so `.tr()`, the clock and `AppLanguage.isRtl` all answer as on a phone.
/// [modulesRoot] is the server checkout's `Modules` folder; the Hive box must already be open.
Future<void> useVipArabic(String modulesRoot) async {
  final map = <String, dynamic>{...translationsOf('ar')};
  final base = File('$modulesRoot/../resources/lang/ar.json');
  if (base.existsSync()) map.addAll(jsonDecode(base.readAsStringSync()) as Map<String, dynamic>);
  final vip = File('$modulesRoot/Vip/Resources/i18n/app/ar.json');
  if (!vip.existsSync()) throw StateError('missing ${vip.path}');
  map.addAll(jsonDecode(vip.readAsStringSync()) as Map<String, dynamic>);
  Localization.load(const Locale('ar'), translations: Translations(map));
  await Hive.box(KeysManager.USER_BOX).put(KeysManager.LANG_CODE_KEY, 'ar');
}

/// Hive on a temp folder: the pictures of the screens ask for their cache box. The caller closes Hive and deletes the folder.
Future<Directory> initVipTestHive() async {
  final tmp = Directory.systemTemp.createTempSync('vip_screens');
  Hive.init(tmp.path);
  await Hive.openBox(KeysManager.USER_BOX);
  return tmp;
}

/// Where a route pushed from a screen goes (null: a test that pushes nothing). A test sets it and resets it to null in its tearDown.
Route<dynamic>? Function(RouteSettings)? vipTestOnGenerateRoute;

/// The wiring of `lib/src/core/app.dart` around a screen: ScreenUtilInit at the app's 400x900 and the app's own look (AppLook is what
/// gives the real theme, `LightTheme.theme`; never a plain ThemeData). `ensureScreenSize` is the cold-start wait for a window, which a
/// test view already has.
Widget vipAppAround(Widget home, {bool rtl = false}) => ScreenUtilInit(
      designSize: const Size(400, 900),
      minTextAdapt: true,
      splitScreenMode: true,
      useInheritedMediaQuery: true,
      enableScaleText: () => true,
      builder: (context, _) => AppLook(
        builder: (context, look) => MaterialApp(
          debugShowCheckedModeBanner: false,
          theme: look.theme,
          darkTheme: look.theme,
          themeMode: look.themeMode,
          builder: (context, child) => Directionality(textDirection: rtl ? TextDirection.rtl : TextDirection.ltr, child: child!),
          onGenerateRoute: vipTestOnGenerateRoute,
          home: home,
        ),
      ),
    );

/// A phone's view (400x900 dp at 2.75), the look [dark] or light, and [home] drawn inside the app's wiring.
Future<void> pumpVipScreen(WidgetTester t, Widget home, {required bool dark, bool rtl = false}) async {
  AppThemeMode.setForTest(dark ? ThemeChoice.dark : ThemeChoice.light);
  addTearDown(() => AppThemeMode.setForTest(null));
  // The test font draws every letter a full em wide, so a row of text that fits on a phone overflows here; a layout overflow is not
  // what the tests that use this are about (the shots tool loads the real font, and shows the real layout).
  final reportError = FlutterError.onError;
  FlutterError.onError = (details) {
    if (!details.exceptionAsString().contains('overflowed by')) reportError?.call(details);
  };
  addTearDown(() => FlutterError.onError = reportError);
  ConstantsManager.colorsNotifier.value++;
  t.view.devicePixelRatio = 2.75;
  t.view.physicalSize = const Size(400, 900) * 2.75;
  addTearDown(t.view.reset);
  MyDataModel.fromJson(const {'id': 7, 'name': 'Mona Ali'});
  await t.pumpWidget(vipAppAround(home, rtl: rtl));
  await t.pump(const Duration(milliseconds: 300));
}

/// The screen leaves while the blocs it asks on dispose are still registered.
Future<void> leaveVipScreen(WidgetTester t) => t.pumpWidget(const SizedBox());

/// Draws [home] as [pumpVipScreen] does, runs [then], and takes the screen away again whatever [then] does: a screen left standing by a
/// failed expectation makes the tests after it fail for a reason that is not their own.
Future<void> showVipScreen(WidgetTester t, Widget home, {required bool dark, bool rtl = false, required Future<void> Function() then}) async {
  await pumpVipScreen(t, home, dark: dark, rtl: rtl);
  try {
    await then();
  } finally {
    await leaveVipScreen(t);
  }
}

/// Roles set to values that no fixed white, black or gray can equal (the same values in every test that reads the roles), so a screen that
/// still paints a fixed colour reads another colour than the role.
const vipTestLightRoles = {
  'text': '#112233',
  'on_dark': '#FFEEDD',
  'on_primary': '#EEDD11',
  'primary': '#CC2244',
  'scrim': '#80123456',
  'card': '#FDFCFB',
  'background': '#EFEFF6',
  'background_alt': '#EDEDF5',
};
const vipTestDarkRoles = {
  'text': '#DDEEFF',
  'on_dark': '#EEDDFF',
  'on_primary': '#112211',
  'primary': '#EE7799',
  'scrim': '#80654321',
  'card': '#1A2236',
  'background': '#0A0F1E',
  'background_alt': '#0C1224',
};

/// Puts the roles in force over the bundled colours: a role left out keeps its value, so a test names only the roles it reads.
void installVipRoles({Map<String, String> light = const {}, Map<String, String> dark = const {}, String version = 'vip-test'}) {
  PanelColors.install({'version': version, 'light': light, 'dark': dark});
  ConstantsManager.colorsNotifier.value++;
}

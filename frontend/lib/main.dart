import 'package:flutter/material.dart';
import 'package:happy_live/widgets/happy_network_image.dart';
import 'package:happy_live/widgets/square_country_flag.dart';
import 'pages/home_page.dart';
import 'pages/tgparty_rooms_page.dart';
import 'pages/tgparty_chats_page.dart';
import 'pages/profile_page.dart';
import 'pages/posts_page.dart';
import 'pages/edit_profile_page.dart';
import 'pages/first_info_page.dart';
import 'widgets/centered_notification.dart';
import 'widgets/feature_soon.dart';
import 'dart:ui' show ImageFilter;
import 'pages/wallet_page.dart';
import 'package:flutter/services.dart';
import 'package:country_picker/country_picker.dart';
import 'package:flutter/foundation.dart'
    show defaultTargetPlatform, TargetPlatform, kIsWeb;
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:http/http.dart' as http;
import 'package:google_sign_in/google_sign_in.dart';
import 'dart:convert';
import 'dart:async';
import 'widgets/custom_bottom_nav.dart';
import 'widgets/purple_tech_background.dart';
import 'services/session_token_store.dart';
import 'services/global_gift_events.dart';
import 'widgets/global_gift_banner.dart';
import 'cannon/cannon_config.dart';
import 'cannon/cannon_top_banner.dart';
import 'pages/room_page.dart';
import 'feed/feed_screen.dart';
import 'feed/feed_repository.dart';
import 'theme/app_themes.dart';
import 'appgo/appgo_settings.dart';
import 'pack_assets/pack_asset_bundle.dart';

Future<void> _openGlobalCannonRoom(
    BuildContext context, String targetRoomId) async {
  final id = targetRoomId.trim();
  final token = CannonConfig.authToken();
  if (id.isEmpty || token.isEmpty) return;
  try {
    final response = await http.get(
      Uri.parse(
          'https://happy-live-api.taher616270.workers.dev/api/v1/rooms/${Uri.encodeComponent(id)}/seats'),
      headers: {
        'Authorization': 'Bearer $token',
        'Content-Type': 'application/json'
      },
    ).timeout(const Duration(seconds: 12));
    final payload = jsonDecode(response.body);
    if (response.statusCode != 200 ||
        payload is! Map ||
        payload['room'] is! Map) return;
    final room = Map<String, dynamic>.from(payload['room'] as Map);
    room['id'] ??= id;
    if (!context.mounted) return;
    await Navigator.of(context, rootNavigator: true).push<void>(
      MaterialPageRoute<void>(
          builder: (_) => RoomPage(room: room, accessToken: token)),
    );
  } catch (_) {
    // Keep the banner non-blocking if the target room is temporarily unavailable.
  }
}

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  // Happy Live is a portrait-first social app on Android phones.
  // Keep the web experience and other platforms unchanged.
  if (!kIsWeb && defaultTargetPlatform == TargetPlatform.android) {
    await SystemChrome.setPreferredOrientations(
      const [DeviceOrientation.portraitUp],
    );
    // Android only: use the entire display and hide the status/navigation bars.
    // The bars can be temporarily revealed with a system swipe (immersive sticky).
    await SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);
    SystemChrome.setSystemUIOverlayStyle(
      SystemUiOverlayStyle(
        statusBarColor: Colors.transparent,
        statusBarIconBrightness: Brightness.light,
        systemNavigationBarColor: HL.c(0xFF09080D),
        systemNavigationBarIconBrightness: Brightness.light,
        systemNavigationBarDividerColor: HL.c(0xFF09080D),
      ),
    );
  }

  await HL.load();
  await AppGoPrefs.load();
  runApp(DefaultAssetBundle(
    bundle: PackAssetBundle(),
    child: const HappyLiveApp(),
  ));
}

class HappyLiveApp extends StatelessWidget {
  const HappyLiveApp({super.key});

  static Color get background => const Color(0xFFF6F8FC);
  static Color get surface => Colors.white;
  static Color get gold => const Color(0xFF047857);
  static Color get purple => const Color(0xFF1D4ED8);
  static const muted = Color(0xFF64748B);

  @override
  Widget build(BuildContext context) {
    // App Go base: language + appearance choices repaint the whole app.
    return ValueListenableBuilder<String>(
      valueListenable: AppGoPrefs.language,
      builder: (context, language, _) => ValueListenableBuilder<String>(
        valueListenable: AppGoPrefs.themeChoice,
        builder: (context, themeChoice, _) => _buildApp(language, themeChoice),
      ),
    );
  }

  Widget _buildApp(String language, String themeChoice) {
    final systemDark =
        WidgetsBinding.instance.platformDispatcher.platformBrightness ==
            Brightness.dark;
    final effectiveDark =
        themeChoice == 'dark' || (themeChoice == 'system' && systemDark);
    return MaterialApp(
      title: 'Happy Live',
      debugShowCheckedModeBanner: false,
      locale: Locale(language),
      supportedLocales: const [Locale('ar'), Locale('en')],
      localizationsDelegates: [
        CountryLocalizations.delegate,
        ...GlobalMaterialLocalizations.delegates,
      ],
      builder: (context, child) {
        return SnackBarTheme(
          data: SnackBarThemeData(
            behavior: SnackBarBehavior.floating,
            backgroundColor: const Color(0xFF0B1020),
            contentTextStyle: const TextStyle(
              color: Colors.white,
              fontFamily: 'Tajawal',
              fontSize: 14,
              fontWeight: FontWeight.w700,
            ),
            shape: StadiumBorder(
              side: BorderSide(color: Color(0x66047857), width: 1),
            ),
            elevation: 10,
          ),
          child: CannonGlobalBannerHost(
            accessToken: CannonConfig.authToken(),
            onOpenRoom: (roomId) => _openGlobalCannonRoom(context, roomId),
            child: Stack(
              fit: StackFit.expand,
              children: [
                const Positioned.fill(
                  child: DecoratedBox(
                    decoration: BoxDecoration(
                      gradient: LinearGradient(
                        begin: Alignment.topCenter,
                        end: Alignment.bottomCenter,
                        colors: [Color(0xFFF6F8FC), Color(0xFFEAF1F8)],
                      ),
                    ),
                  ),
                ),
                if (child != null) child,
                Positioned.fill(
                  child:
                      GiftBannerHost(stream: GlobalGiftEvents.instance.events),
                ),
              ],
            ),
          ),
        );
      },
      themeMode: AppGoPrefs.themeMode,
      theme: ThemeData(
        brightness: Brightness.light,
        scaffoldBackgroundColor: Colors.transparent,
        colorScheme: const ColorScheme.light(
          primary: Color(0xFF047857),
          secondary: Color(0xFF1D4ED8),
          surface: Colors.white,
        ),
        useMaterial3: true,
        fontFamily: 'Tajawal',
      ),
      darkTheme: HL.themeData(ThemeData(
        brightness: Brightness.dark,
        scaffoldBackgroundColor: Colors.transparent,
        colorScheme: ColorScheme.dark(
          primary: gold,
          secondary: purple,
          surface: surface,
        ),
        useMaterial3: true,
        fontFamily: 'Tajawal',
      )),
      onGenerateRoute: (settings) {
        const appGoRoutes = {
          AppGoRoutes.splash,
          AppGoRoutes.login,
          AppGoRoutes.banned,
          AppGoRoutes.firstInfo,
          AppGoRoutes.emailLogin,
          AppGoRoutes.emailRegister,
          AppGoRoutes.emailVerify,
          AppGoRoutes.emailForgot,
          AppGoRoutes.emailReset,
          AppGoRoutes.legalTerms,
          AppGoRoutes.legalPrivacy,
          AppGoRoutes.layout,
          AppGoRoutes.searchScreen,
          AppGoRoutes.refreshScreen,
          AppGoRoutes.settingsScreen,
          AppGoRoutes.languageScreen,
          AppGoRoutes.appearance,
          AppGoRoutes.kitLibrary,
          AppGoRoutes.notificationSettings,
          AppGoRoutes.notificationScreen,
          AppGoRoutes.privacy,
          AppGoRoutes.accountSettingPage,
          AppGoRoutes.deleteAccountPage,
          AppGoRoutes.aboutUsPage,
          AppGoRoutes.welcome,
        };
        if (!appGoRoutes.contains(settings.name)) return null;
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => _AppGoRoutePage(routeName: settings.name!),
        );
      },
      home: const Directionality(
        textDirection: TextDirection.rtl,
        child: LoginPage(),
      ),
    );
  }
}


/// Hosts the App Go named routes (same paths as the source Routes class),
/// resolving the stored session token for the account-bound screens.
class _AppGoRoutePage extends StatelessWidget {
  const _AppGoRoutePage({required this.routeName});
  final String routeName;

  Future<void> _logout(BuildContext context, String token) async {
    try {
      await http.post(
        Uri.parse('$appGoApiBase/auth/logout'),
        headers: {'Authorization': 'Bearer $token'},
      ).timeout(const Duration(seconds: 10));
    } catch (_) {}
    await SessionTokenStore.clear();
    await SessionTokenStore.writeUser('');
    await SessionTokenStore.writeTab(0);
    if (!context.mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
        MaterialPageRoute<void>(builder: (_) => const LoginPage()),
        (route) => false);
  }

  @override
  Widget build(BuildContext context) {
    if (routeName == AppGoRoutes.aboutUsPage) return const AppGoAboutPage();
    if (routeName == AppGoRoutes.privacy) {
      return const AppGoLegalPage(slug: 'privacy', title: 'سياسة الخصوصية');
    }
    if (routeName == AppGoRoutes.banned) return const AppGoBannedPage();
    if (routeName == AppGoRoutes.legalTerms) {
      return const AppGoLegalPage(slug: 'terms', title: 'الشروط والأحكام');
    }
    if (routeName == AppGoRoutes.legalPrivacy) {
      return const AppGoLegalPage(slug: 'privacy', title: 'سياسة الخصوصية');
    }
    if (routeName == AppGoRoutes.splash ||
        routeName == AppGoRoutes.login ||
        routeName == AppGoRoutes.welcome ||
        routeName == AppGoRoutes.emailLogin ||
        routeName == AppGoRoutes.emailRegister ||
        routeName == AppGoRoutes.emailVerify ||
        routeName == AppGoRoutes.emailForgot ||
        routeName == AppGoRoutes.emailReset ||
        routeName == AppGoRoutes.refreshScreen) {
      return const LoginPage();
    }
    return FutureBuilder<String?>(
      future: SessionTokenStore.read(),
      builder: (context, snapshot) {
        if (!snapshot.hasData) {
          return const Scaffold(
            backgroundColor: Color(0xFFF6F8FC),
            body: Center(child: CircularProgressIndicator()),
          );
        }
        final token = snapshot.data ?? '';
        switch (routeName) {
          case AppGoRoutes.languageScreen:
            return AppGoLanguagePage(accessToken: token);
          case AppGoRoutes.appearance:
            return AppGoAppearancePage(accessToken: token);
          case AppGoRoutes.notificationSettings:
            return AppGoNotificationSettingsPage(accessToken: token);
          case AppGoRoutes.notificationScreen:
            return AppGoNotificationsPage(accessToken: token);
          case AppGoRoutes.accountSettingPage:
            return AppGoAccountSettingsPage(accessToken: token);
          case AppGoRoutes.deleteAccountPage:
            return AppGoDeleteAccountPage(
              accessToken: token,
              onLogout: () => _logout(context, token),
            );
          case AppGoRoutes.firstInfo:
            return FirstInfoPage(
              apiBase: appGoApiBase,
              accessToken: token,
              next: (name) => SessionHomePage(
                  name: name, email: '', userId: '', accessToken: token),
            );
          case AppGoRoutes.layout:
          case AppGoRoutes.searchScreen:
          case AppGoRoutes.kitLibrary:
            return SessionHomePage(
                name: '', email: '', userId: '', accessToken: token);
          default:
            return AppGoSettingsPage(
              accessToken: token,
              onLogout: () => _logout(context, token),
            );
        }
      },
    );
  }
}

class LoginPage extends StatefulWidget {
  const LoginPage({super.key});

  @override
  State<LoginPage> createState() => _LoginPageState();
}

class _LoginPageState extends State<LoginPage> {
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _confirmPassword = TextEditingController();
  final _phoneNumber = TextEditingController();
  final _phoneCountryCodeInput = TextEditingController();
  String _phoneCountryName = 'جار تحديد الدولة...';
  String _phoneCountryCode = '';
  String _phoneCountryFlag = '🌐';
  bool _isSouthArabiaPhone = false;
  bool _isRegister = false;
  bool _hidePassword = true;
  bool _hideConfirmPassword = true;
  bool _acceptedTerms = false;
  bool _hasRegisteredOnThisDevice = false;
  bool _isSubmitting = false;
  bool _isRestoringSession = true;
  String? _sessionRestoreError;

  static const String _apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1');
  static const String _googleClientId =
      '999298541545-5i0kn2d1emj2rohuvruj4o8ej49ho9kg.apps.googleusercontent.com';
  static const _registeredDeviceKey = 'happy_live_registered_on_device';
  final GoogleSignIn _googleSignIn = GoogleSignIn(
    clientId: kIsWeb ? _googleClientId : null,
    serverClientId: kIsWeb ? null : _googleClientId,
    scopes: const ['email', 'profile'],
  );

  @override
  void initState() {
    super.initState();
    _loadDeviceRegistration();
    _restoreSession();
    _detectPhoneCountryFromIp();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        precacheImage(
          const AssetImage('web/assets/south-arabia-v2.png'),
          context,
        );
      }
    });
  }

  // Detect the visitor's country from public IP. Try two providers so one
  // provider outage or rate limit does not leave every visitor on the same country.
  Future<void> _detectPhoneCountryFromIp() async {
    // Temporary QA override: ?testRegion=aden or ?testRegion=sanaa
    final testRegion =
        Uri.base.queryParameters['testRegion']?.toLowerCase().trim();
    if (testRegion == 'aden') {
      if (!mounted) return;
      setState(() {
        _phoneCountryName = 'الجنوب العربي — عدن (اختبار)';
        _phoneCountryCode = '+969';
        _phoneCountryCodeInput.text = '+969';
        _phoneCountryFlag = '🇾🇪';
        _isSouthArabiaPhone = true;
      });
      return;
    }
    if (testRegion == 'sanaa' || testRegion == 'sana') {
      if (!mounted) return;
      setState(() {
        _phoneCountryName = 'اليمن — صنعاء (اختبار)';
        _phoneCountryCode = '+967';
        _phoneCountryCodeInput.text = '+967';
        _phoneCountryFlag = '🇾🇪';
        _isSouthArabiaPhone = false;
      });
      return;
    }

    // Do not stop at the first provider: it may know the country but omit
    // the governorate. Compare both providers before deciding Yemen's region.
    final results = <Map<String, dynamic>>[];
    final endpoints = <Uri>[
      Uri.https('ipwho.is', ''),
      Uri.https('ipapi.co', 'json/'),
    ];

    for (final endpoint in endpoints) {
      try {
        final response =
            await http.get(endpoint).timeout(const Duration(seconds: 7));
        if (response.statusCode != 200) continue;
        final decoded = jsonDecode(response.body);
        if (decoded is! Map<String, dynamic>) continue;
        if (decoded['success'] == false || decoded['error'] == true) continue;
        final code = (decoded['country_code'] ?? decoded['countryCode'] ?? '')
            .toString()
            .trim()
            .toUpperCase();
        if (code.isNotEmpty) results.add(decoded);
      } catch (_) {
        // Continue to the next independent geolocation provider.
      }
    }

    if (results.isEmpty || !mounted) return;

    final isoCodes = results
        .map((item) => (item['country_code'] ?? item['countryCode'] ?? '')
            .toString()
            .trim()
            .toUpperCase())
        .where((code) => code.isNotEmpty)
        .toList();
    final isoCode = isoCodes.first;

    if (isoCode == 'YE') {
      const southernRegionCodes = <String>{
        'YE-AD',
        'YE-AB',
        'YE-LA',
        'YE-SH',
        'YE-HD',
        'YE-MA',
        'YE-SU',
        'YE-DA',
        'AD',
        'AB',
        'LA',
        'SH',
        'HD',
        'MA',
        'SU',
        'DA',
      };
      const southernRegionNames = <String>[
        'aden',
        'عدن',
        'abyan',
        'أبين',
        'ابين',
        'lahij',
        'lahj',
        'lahij governorate',
        'لحج',
        'shabwah',
        'شبوة',
        'hadramawt',
        'hadramout',
        'حضرموت',
        'al mahrah',
        'al-mahrah',
        'mahra',
        'المهرة',
        'المهره',
        'socotra',
        'سقطرى',
        'al dhale',
        'al dhalea',
        'ad dale',
        'aldhale',
        'الضالع',
      ];

      var isSouthernYemen = false;
      for (final item in results.where((item) =>
          (item['country_code'] ?? item['countryCode'] ?? '')
              .toString()
              .trim()
              .toUpperCase() ==
          'YE')) {
        final region =
            (item['region'] ?? item['region_name'] ?? item['regionName'] ?? '')
                .toString()
                .toLowerCase()
                .trim();
        final regionCode = (item['region_code'] ?? item['regionCode'] ?? '')
            .toString()
            .toUpperCase()
            .trim();
        final city = (item['city'] ?? '').toString().toLowerCase().trim();
        final subdivision = '$region $city';
        final codeParts = regionCode.split('-');
        final shortRegionCode =
            codeParts.isNotEmpty ? codeParts.last : regionCode;

        if (southernRegionCodes.contains(regionCode) ||
            southernRegionCodes.contains(shortRegionCode) ||
            southernRegionNames.any((name) =>
                region.contains(name) || subdivision.contains(name))) {
          isSouthernYemen = true;
          break;
        }
      }

      if (!mounted) return;
      setState(() {
        _phoneCountryName = isSouthernYemen ? 'الجنوب العربي' : 'اليمن';
        _phoneCountryCode = isSouthernYemen ? '+969' : '+967';
        _phoneCountryCodeInput.text = _phoneCountryCode;
        _phoneCountryFlag = '🇾🇪';
        _isSouthArabiaPhone = isSouthernYemen;
      });
      return;
    }

    final country = CountryService().getAll().cast<Country?>().firstWhere(
          (item) => item != null && item.countryCode.toUpperCase() == isoCode,
          orElse: () => null,
        );
    if (country == null || !mounted) return;

    final translatedName = country.getTranslatedName(context) ?? country.name;
    final callingCode = '+${country.phoneCode}';
    setState(() {
      _phoneCountryName = translatedName;
      _phoneCountryCode = callingCode;
      _phoneCountryCodeInput.text = callingCode;
      _phoneCountryFlag = country.flagEmoji;
      _isSouthArabiaPhone = false;
    });
  }

  void _syncPhoneCountryFromCode(String value, StateSetter refreshDialog) {
    // Accept +966, 966, 00966, and values pasted with spaces or punctuation.
    var digits = value.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.startsWith('00')) digits = digits.substring(2);
    if (digits.isEmpty) return;

    if (digits == '969') {
      if (!_isSouthArabiaPhone || _phoneCountryCode != '+969') {
        refreshDialog(() {
          _phoneCountryName = 'الجنوب العربي';
          _phoneCountryCode = '+969';
          _phoneCountryFlag = '🇾🇪';
          _isSouthArabiaPhone = true;
        });
      }
      return;
    }

    final countries = CountryService().getAll();
    final country = countries.cast<Country?>().firstWhere(
          (item) =>
              item != null &&
              item.phoneCode.replaceAll(RegExp(r'[^0-9]'), '') == digits,
          orElse: () => null,
        );
    if (country == null) return;

    final code = '+$digits';
    if (_phoneCountryCode == code && !_isSouthArabiaPhone) return;
    refreshDialog(() {
      _phoneCountryName = country.getTranslatedName(context) ?? country.name;
      _phoneCountryCode = code;
      _phoneCountryFlag = country.flagEmoji;
      _isSouthArabiaPhone = false;
    });
  }

  Future<void> _loadDeviceRegistration() async {
    final prefs = await SharedPreferences.getInstance();
    if (!mounted) return;
    setState(() {
      _hasRegisteredOnThisDevice = prefs.getBool(_registeredDeviceKey) ?? false;
    });
  }

  // Call this only after the server confirms a successful account registration.
  Future<void> _rememberSuccessfulRegistrationOnThisDevice() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(_registeredDeviceKey, true);
    if (mounted) setState(() => _hasRegisteredOnThisDevice = true);
  }

  @override
  void dispose() {
    _name.dispose();
    _email.dispose();
    _password.dispose();
    _confirmPassword.dispose();
    _phoneNumber.dispose();
    _phoneCountryCodeInput.dispose();
    super.dispose();
  }

  Future<bool> _confirmGoogleTerms() async {
    var accepted = false;
    final result = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (dialogContext) => StatefulBuilder(
        builder: (dialogContext, refreshDialog) => AlertDialog(
          backgroundColor: const Color(0xFFFAF6EA),
          title: Text(
            'تأكيد إنشاء الحساب',
            style:
                TextStyle(color: HL.c(0xFF1E2233), fontWeight: FontWeight.w900),
            textAlign: TextAlign.center,
          ),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Text(
                'إذا لم يكن لديك حساب في Happy Live، فسيتم إنشاء حساب جديد باستخدام بريد Google. يجب أن يكون عمرك 18 سنة أو أكثر.',
                style: TextStyle(color: Color(0xFF555568), height: 1.6),
                textAlign: TextAlign.center,
              ),
              CheckboxListTile(
                value: accepted,
                onChanged: (value) =>
                    refreshDialog(() => accepted = value ?? false),
                contentPadding: EdgeInsets.zero,
                controlAffinity: ListTileControlAffinity.leading,
                activeColor: HL.c(0xFFC99B4D),
                title: Text(
                  'أؤكد أن عمري 18 سنة أو أكثر وأوافق على الشروط وسياسة الخصوصية',
                  style: TextStyle(
                      color: HL.c(0xFF1E2233), fontSize: 12, height: 1.4),
                ),
              ),
              Wrap(
                alignment: WrapAlignment.center,
                children: [
                  TextButton(
                    onPressed: () => Navigator.of(dialogContext).push(
                      MaterialPageRoute<void>(
                          builder: (_) =>
                              const LegalDocumentPage(type: 'terms')),
                    ),
                    child: const Text('الشروط والأحكام'),
                  ),
                  TextButton(
                    onPressed: () => Navigator.of(dialogContext).push(
                      MaterialPageRoute<void>(
                          builder: (_) =>
                              const LegalDocumentPage(type: 'privacy')),
                    ),
                    child: const Text('سياسة الخصوصية'),
                  ),
                ],
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext, false),
              child: const Text('إلغاء'),
            ),
            FilledButton(
              onPressed:
                  accepted ? () => Navigator.pop(dialogContext, true) : null,
              style: FilledButton.styleFrom(
                backgroundColor: HL.c(0xFFD9A93C),
                foregroundColor: HL.c(0xFF1E2233),
              ),
              child: const Text('متابعة'),
            ),
          ],
        ),
      ),
    );
    return result == true;
  }

  Future<void> _signInWithGoogle() async {
    if (_isSubmitting) return;
    final acceptedTerms = await _confirmGoogleTerms();
    if (!acceptedTerms || !mounted) return;

    setState(() => _isSubmitting = true);
    try {
      final account = await _googleSignIn.signIn();
      if (account == null) return;

      final authentication = await account.authentication;
      final idToken = authentication.idToken;
      if (idToken == null || idToken.isEmpty) {
        _showValidationNotice('لم نستلم رمز التحقق من Google. حاول مرة أخرى.');
        return;
      }

      final response = await http
          .post(
            Uri.parse('$_apiBase/auth/google'),
            // Use a CORS-safelisted content type to avoid a browser OPTIONS preflight.
            // The Worker parses the JSON body directly and does not depend on this header.
            headers: {'Content-Type': 'text/plain;charset=UTF-8'},
            body: jsonEncode({'idToken': idToken, 'acceptedTerms': true}),
          )
          .timeout(const Duration(seconds: 25));

      Map<String, dynamic> data = {};
      try {
        data = jsonDecode(response.body) as Map<String, dynamic>;
      } catch (_) {}

      if (response.statusCode != 200) {
        _showValidationNotice(
            (data['message'] ?? 'تعذر تسجيل الدخول باستخدام Google')
                .toString());
        return;
      }

      final token = (data['accessToken'] ?? '').toString();
      final user = data['user'] as Map<String, dynamic>? ?? {};
      if (token.isEmpty) {
        _showValidationNotice('استلم التطبيق ردًا غير مكتمل من الخادم');
        return;
      }

      await SessionTokenStore.write(token);
      await SessionTokenStore.writeUser(jsonEncode(user));
      await SessionTokenStore.writeTab(0);
      if (data['isNewUser'] == true)
        await _rememberSuccessfulRegistrationOnThisDevice();
      if (!mounted) return;
      Widget home(String name) => SessionHomePage(
            name: name,
            email: (user['email'] ?? account.email).toString(),
            userId: (user['happy_id'] ?? user['gabo_id'] ?? user['id'] ?? '')
                .toString(),
            accessToken: token,
          );
      final googleName = (user['name'] ?? account.displayName ?? '').toString();
      Navigator.of(context).pushReplacement(
        MaterialPageRoute<void>(
          builder: (_) => data['isNewUser'] == true
              ? FirstInfoPage(
                  apiBase: _apiBase,
                  accessToken: token,
                  initialName: googleName,
                  initialAvatarUrl:
                      (user['avatar_url'] ?? account.photoUrl ?? '').toString(),
                  next: home,
                )
              : home(googleName),
        ),
      );
    } on http.ClientException {
      if (mounted)
        _showValidationNotice('تعذر الاتصال بالخادم، تحقق من الإنترنت');
    } catch (_) {
      if (mounted)
        _showValidationNotice(
            'تعذر إكمال تسجيل الدخول عبر Google. حاول مرة أخرى.');
    } finally {
      if (mounted) setState(() => _isSubmitting = false);
    }
  }

  void _showNotConnected() {
    showCenteredNotification(
      context,
      const SnackBar(
        content: Text('طريقة تسجيل الدخول هذه غير مفعلة بعد'),
        behavior: SnackBarBehavior.floating,
      ),
    );
  }

  void _showPhoneCountryPicker() {
    _phoneNumber.clear();
    showDialog<void>(
      context: context,
      barrierDismissible: true,
      builder: (dialogContext) => Directionality(
        textDirection: TextDirection.rtl,
        child: Dialog(
          backgroundColor: HL.c(0xFF1E2233),
          insetPadding:
              const EdgeInsets.symmetric(horizontal: 24, vertical: 24),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(22),
            side: const BorderSide(color: Color(0xFFE4E4EC)),
          ),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 390),
            child: Padding(
              padding: const EdgeInsets.fromLTRB(20, 22, 20, 20),
              child: StatefulBuilder(
                builder: (context, refreshDialog) => Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      'الدخول برقم الهاتف',
                      textAlign: TextAlign.center,
                      style: TextStyle(
                        color: HappyLiveApp.gold,
                        fontSize: 19,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                    const SizedBox(height: 8),
                    const Text(
                      'اختر رمز الدولة ثم أدخل رقم هاتفك',
                      textAlign: TextAlign.center,
                      style: TextStyle(
                          color: const Color(0xFF8B899A), fontSize: 12),
                    ),
                    const SizedBox(height: 22),
                    InkWell(
                      borderRadius: BorderRadius.circular(12),
                      onTap: () {
                        String searchQuery = '';
                        showModalBottomSheet<void>(
                          context: dialogContext,
                          isScrollControlled: true,
                          backgroundColor: HL.c(0xFF1E2233),
                          shape: const RoundedRectangleBorder(
                              borderRadius: BorderRadius.vertical(
                                  top: Radius.circular(20))),
                          builder: (countryContext) => StatefulBuilder(
                            builder: (countryContext, refreshCountries) {
                              final countries = CountryService().getAll()
                                ..sort((a, b) => (a.getTranslatedName(
                                            countryContext) ??
                                        a.name)
                                    .compareTo(
                                        b.getTranslatedName(countryContext) ??
                                            b.name));
                              final filteredCountries =
                                  countries.where((country) {
                                final translated =
                                    country.getTranslatedName(countryContext) ??
                                        country.name;
                                final query = searchQuery.trim().toLowerCase();
                                return query.isEmpty ||
                                    translated.toLowerCase().contains(query) ||
                                    country.name
                                        .toLowerCase()
                                        .contains(query) ||
                                    country.phoneCode.contains(query);
                              }).toList();
                              return SafeArea(
                                child: SizedBox(
                                  height: MediaQuery.of(countryContext)
                                          .size
                                          .height *
                                      0.78,
                                  child: Column(children: [
                                    const SizedBox(height: 16),
                                    Text('اختر الدولة',
                                        style: TextStyle(
                                            color: HappyLiveApp.gold,
                                            fontSize: 18,
                                            fontWeight: FontWeight.w900)),
                                    Padding(
                                      padding: const EdgeInsets.fromLTRB(
                                          16, 14, 16, 10),
                                      child: TextField(
                                        autofocus: true,
                                        textDirection: TextDirection.rtl,
                                        onChanged: (value) => refreshCountries(
                                            () => searchQuery = value),
                                        style:
                                            TextStyle(color: HL.c(0xFF1E2233)),
                                        decoration: InputDecoration(
                                          hintText:
                                              'ابحث عن اسم الدولة أو رمزها',
                                          hintStyle: const TextStyle(
                                              color: const Color(0xFF8B899A)),
                                          prefixIcon: Icon(Icons.search,
                                              color: HappyLiveApp.gold),
                                          filled: true,
                                          fillColor: const Color(0xFFFAF6EA),
                                          border: OutlineInputBorder(
                                              borderRadius:
                                                  BorderRadius.circular(12)),
                                          enabledBorder: OutlineInputBorder(
                                              borderRadius:
                                                  BorderRadius.circular(12),
                                              borderSide: const BorderSide(
                                                  color: Color(0xFFE4E4EC))),
                                        ),
                                      ),
                                    ),
                                    Expanded(
                                      child: ListView.builder(
                                        itemCount: filteredCountries.length + 1,
                                        itemBuilder: (countryContext, index) {
                                          if (index == 0) {
                                            final query = searchQuery
                                                .trim()
                                                .toLowerCase();
                                            final matchesSouth =
                                                query.isEmpty ||
                                                    'الجنوب العربي'
                                                        .contains(query) ||
                                                    '969'.contains(query);
                                            if (!matchesSouth)
                                              return const SizedBox.shrink();
                                            return ListTile(
                                              leading: SizedBox(
                                                  width: 32,
                                                  height: 32,
                                                  child: Center(
                                                      child: SizedBox(
                                                          width: 24,
                                                          height: 24,
                                                          child:
                                                              SquareCountryFlag(
                                                                  'SOUTH_ARABIA',
                                                                  size: 24)))),
                                              title: Text('الجنوب العربي',
                                                  style: TextStyle(
                                                      color: HL.c(0xFF1E2233),
                                                      fontWeight:
                                                          FontWeight.w800)),
                                              onTap: () {
                                                refreshDialog(() {
                                                  _phoneCountryName =
                                                      'الجنوب العربي';
                                                  _phoneCountryCode = '+969';
                                                  _phoneCountryCodeInput.text =
                                                      '+969';
                                                  _phoneCountryFlag = '🇾🇪';
                                                  _isSouthArabiaPhone = true;
                                                });
                                                Navigator.pop(countryContext);
                                              },
                                            );
                                          }
                                          final country =
                                              filteredCountries[index - 1];
                                          final translatedName =
                                              country.getTranslatedName(
                                                      countryContext) ??
                                                  country.name;
                                          return ListTile(
                                            leading: SizedBox(
                                                width: 32,
                                                height: 32,
                                                child: Center(
                                                    child: SizedBox(
                                                        width: 24,
                                                        height: 24,
                                                        child: Center(
                                                            child: SquareCountryFlag(
                                                                country
                                                                    .flagEmoji,
                                                                size: 24))))),
                                            title: Text(translatedName,
                                                style: TextStyle(
                                                    color: HL.c(0xFF1E2233),
                                                    fontWeight:
                                                        FontWeight.w700)),
                                            onTap: () {
                                              refreshDialog(() {
                                                _phoneCountryName =
                                                    translatedName;
                                                _phoneCountryCode =
                                                    '+' + country.phoneCode;
                                                _phoneCountryCodeInput.text =
                                                    _phoneCountryCode;
                                                _phoneCountryFlag =
                                                    country.flagEmoji;
                                                _isSouthArabiaPhone = false;
                                              });
                                              Navigator.pop(countryContext);
                                            },
                                          );
                                        },
                                      ),
                                    ),
                                  ]),
                                ),
                              );
                            },
                          ),
                        );
                      },
                      child: Container(
                        height: 52,
                        padding: const EdgeInsets.symmetric(horizontal: 13),
                        decoration: BoxDecoration(
                          color: const Color(0xFFFAF6EA),
                          borderRadius: BorderRadius.circular(13),
                          border: Border.all(color: const Color(0xFFE4E4EC)),
                        ),
                        child: Row(
                          children: [
                            SizedBox(
                              width: 24,
                              height: 24,
                              child: Center(
                                child: _isSouthArabiaPhone
                                    ? SquareCountryFlag('SOUTH_ARABIA',
                                        size: 24)
                                    : SquareCountryFlag(_phoneCountryFlag,
                                        size: 24),
                              ),
                            ),
                            const SizedBox(width: 11),
                            Expanded(
                                child: Text(_phoneCountryName,
                                    style: TextStyle(
                                        color: HL.c(0xFF1E2233),
                                        fontWeight: FontWeight.w700))),
                            Icon(Icons.keyboard_arrow_down_rounded,
                                color: HappyLiveApp.gold),
                          ],
                        ),
                      ),
                    ),
                    const SizedBox(height: 10),
                    Directionality(
                      textDirection: TextDirection.ltr,
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.center,
                        children: [
                          SizedBox(
                            width: 112,
                            child: TextField(
                              controller: _phoneCountryCodeInput,
                              keyboardType: TextInputType.number,
                              inputFormatters: [PhoneCodeInputFormatter()],
                              textDirection: TextDirection.ltr,
                              textAlign: TextAlign.center,
                              onChanged: (value) => _syncPhoneCountryFromCode(
                                  value, refreshDialog),
                              style: TextStyle(
                                  color: HappyLiveApp.gold,
                                  fontSize: 16,
                                  fontWeight: FontWeight.w900),
                              decoration: InputDecoration(
                                hintText: '+966',
                                hintStyle: const TextStyle(
                                    color: const Color(0xFF8B899A)),
                                filled: true,
                                fillColor: const Color(0xFFFAF6EA),
                                contentPadding: const EdgeInsets.symmetric(
                                    horizontal: 8, vertical: 13),
                                border: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(12),
                                    borderSide: const BorderSide(
                                        color: Color(0xFFE4E4EC))),
                                enabledBorder: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(12),
                                    borderSide: const BorderSide(
                                        color: Color(0xFFE4E4EC))),
                                focusedBorder: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(12),
                                    borderSide:
                                        BorderSide(color: HappyLiveApp.gold)),
                              ),
                            ),
                          ),
                          const SizedBox(width: 9),
                          Expanded(
                            child: TextField(
                              controller: _phoneNumber,
                              keyboardType: TextInputType.phone,
                              textDirection: TextDirection.ltr,
                              style: TextStyle(
                                  color: HL.c(0xFF1E2233),
                                  fontSize: 17,
                                  letterSpacing: 1),
                              decoration: InputDecoration(
                                hintText: 'رقم الهاتف',
                                hintStyle: const TextStyle(
                                    color: const Color(0xFF8B899A),
                                    fontSize: 14),
                                filled: true,
                                fillColor: const Color(0xFFFAF6EA),
                                prefixIcon: Icon(Icons.phone_rounded,
                                    color: HappyLiveApp.gold, size: 20),
                                contentPadding: const EdgeInsets.symmetric(
                                    horizontal: 12, vertical: 13),
                                border: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(12),
                                    borderSide: const BorderSide(
                                        color: Color(0xFFE4E4EC))),
                                enabledBorder: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(12),
                                    borderSide: const BorderSide(
                                        color: Color(0xFFE4E4EC))),
                                focusedBorder: OutlineInputBorder(
                                    borderRadius: BorderRadius.circular(12),
                                    borderSide:
                                        BorderSide(color: HappyLiveApp.gold)),
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: 20),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton(
                            onPressed: () => Navigator.pop(dialogContext),
                            style: OutlinedButton.styleFrom(
                              foregroundColor: const Color(0xFF8B899A),
                              side: const BorderSide(color: Color(0xFFE4E4EC)),
                              minimumSize: const Size.fromHeight(47),
                              shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(12)),
                            ),
                            child: const Text('إلغاء'),
                          ),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: ElevatedButton(
                            onPressed: () {
                              if (_phoneNumber.text.trim().isEmpty) {
                                _showValidationNotice('أدخل رقم الهاتف أولاً');
                                return;
                              }
                              Navigator.pop(dialogContext);
                              if (_isSouthArabiaPhone) {
                                _showValidationNotice(
                                    'قريباً ستتم إضافة خدمة الاتصال برمز دولة الجنوب العربي');
                              } else {
                                _showValidationNotice(
                                    'تم إدخال الرقم، وسيتم تفعيل تسجيل الدخول بالهاتف عند ربط خدمة التحقق');
                              }
                            },
                            style: ElevatedButton.styleFrom(
                              backgroundColor: HappyLiveApp.gold,
                              foregroundColor: const Color(0xFFFFFFFF),
                              minimumSize: const Size.fromHeight(47),
                              shape: RoundedRectangleBorder(
                                  borderRadius: BorderRadius.circular(12)),
                            ),
                            child: const Text('متابعة',
                                style: TextStyle(fontWeight: FontWeight.w900)),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  void _showValidationNotice(String message) {
    final messenger = ScaffoldMessenger.of(context);
    messenger.hideCurrentSnackBar();
    showCenteredNotification(
      context,
      SnackBar(
        content: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.info_outline_rounded,
                color: HappyLiveApp.gold, size: 21),
            const SizedBox(width: 10),
            Flexible(
              child: Text(
                message,
                textAlign: TextAlign.right,
                style: const TextStyle(
                  color: Colors.white,
                  fontSize: 14,
                  fontWeight: FontWeight.w700,
                  height: 1.4,
                ),
              ),
            ),
          ],
        ),
        behavior: SnackBarBehavior.floating,
        backgroundColor: HL.c(0xFF292B3A),
        elevation: 12,
        duration: const Duration(seconds: 4),
        margin: EdgeInsets.fromLTRB(
          16,
          0,
          16,
          MediaQuery.of(context).padding.bottom + 24,
        ),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: BorderSide(color: HappyLiveApp.gold, width: 0.8),
        ),
      ),
    );
  }

  Future<void> _restoreSession() async {
    if (mounted) {
      setState(() {
        _isRestoringSession = true;
        _sessionRestoreError = null;
      });
    }
    try {
      final token = await SessionTokenStore.read();
      if (token == null || token.isEmpty) {
        if (mounted) setState(() => _isRestoringSession = false);
        return;
      }

      // Open the last screen immediately from the browser's local snapshot.
      // The server still validates the token before any protected operation.
      final cachedUserJson = await SessionTokenStore.readUser();
      if (cachedUserJson != null && cachedUserJson.isNotEmpty) {
        try {
          final user = jsonDecode(cachedUserJson) as Map<String, dynamic>;
          final selectedTab =
              (await SessionTokenStore.readTab()).clamp(0, 4).toInt();
          if (!mounted) return;
          Navigator.of(context).pushReplacement(
            MaterialPageRoute<void>(
              builder: (_) => SessionHomePage(
                name: (user['name'] ?? '').toString(),
                email: (user['email'] ?? '').toString(),
                userId:
                    (user['happy_id'] ?? user['gabo_id'] ?? user['id'] ?? '')
                        .toString(),
                accessToken: token,
                initialIndex: selectedTab,
              ),
            ),
          );
          return;
        } catch (_) {
          // A damaged local snapshot falls back to the server session check.
        }
      }

      // First restoration after this update, or missing cached profile:
      // verify once and save a local snapshot for future instant restores.
      final response = await http.get(
        Uri.parse('$_apiBase/auth/me'),
        headers: {'Authorization': 'Bearer $token'},
      ).timeout(const Duration(seconds: 15));

      if (response.statusCode == 200) {
        final data = jsonDecode(response.body) as Map<String, dynamic>;
        final user = data['user'] as Map<String, dynamic>? ?? {};
        await SessionTokenStore.writeUser(jsonEncode(user));
        final selectedTab =
            (await SessionTokenStore.readTab()).clamp(0, 4).toInt();
        if (!mounted) return;
        Navigator.of(context).pushReplacement(
          MaterialPageRoute<void>(
            builder: (_) => SessionHomePage(
              name: (user['name'] ?? '').toString(),
              email: (user['email'] ?? '').toString(),
              userId: (user['happy_id'] ?? user['gabo_id'] ?? user['id'] ?? '')
                  .toString(),
              accessToken: token,
              initialIndex: selectedTab,
            ),
          ),
        );
        return;
      }

      if (response.statusCode == 401 || response.statusCode == 403) {
        await SessionTokenStore.clear();
        await SessionTokenStore.writeUser('');
        if (mounted) setState(() => _isRestoringSession = false);
        return;
      }

      if (mounted) {
        setState(() {
          _sessionRestoreError = 'تعذر التحقق من جلستك الآن. حاول مرة أخرى.';
          _isRestoringSession = false;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() {
          _sessionRestoreError = 'تعذر الاتصال بالخادم للتحقق من جلستك.';
          _isRestoringSession = false;
        });
      }
    }
  }

  Future<void> _submit() async {
    if (_isSubmitting) return;
    if (!_formKey.currentState!.validate()) return;
    if (_isRegister && !_acceptedTerms) {
      _showValidationNotice(
          'يرجى الموافقة على الشروط والأحكام وسياسة الخصوصية');
      return;
    }

    setState(() => _isSubmitting = true);
    try {
      final isRegistering = _isRegister;
      final endpoint = isRegistering ? 'register' : 'login';
      final payload = <String, dynamic>{
        'email': _email.text.trim(),
        'password': _password.text,
      };
      if (isRegistering) {
        payload.addAll({
          'name': _name.text.trim(),
          'acceptedTerms': _acceptedTerms,
        });
      }

      final response = await http
          .post(
            Uri.parse('$_apiBase/auth/$endpoint'),
            headers: {'Content-Type': 'application/json'},
            body: jsonEncode(payload),
          )
          .timeout(const Duration(seconds: 25));

      Map<String, dynamic> data = {};
      try {
        data = jsonDecode(response.body) as Map<String, dynamic>;
      } catch (_) {}

      if (response.statusCode != 200 && response.statusCode != 201) {
        final message =
            (data['message'] ?? 'تعذر إكمال العملية، حاول مرة أخرى').toString();
        if (mounted) _showValidationNotice(message);
        return;
      }

      final token = (data['accessToken'] ?? '').toString();
      final user = data['user'] as Map<String, dynamic>? ?? {};
      if (token.isEmpty) {
        if (mounted)
          _showValidationNotice('استلم التطبيق ردًا غير مكتمل من الخادم');
        return;
      }

      await SessionTokenStore.write(token);
      await SessionTokenStore.writeUser(jsonEncode(user));
      await SessionTokenStore.writeTab(0);
      if (isRegistering) await _rememberSuccessfulRegistrationOnThisDevice();
      if (!mounted) return;
      Widget home(String name) => SessionHomePage(
            name: name,
            email: (user['email'] ?? _email.text.trim()).toString(),
            userId: (user['happy_id'] ?? user['gabo_id'] ?? user['id'] ?? '')
                .toString(),
            accessToken: token,
          );
      final accountName = (user['name'] ?? _name.text.trim()).toString();
      Navigator.of(context).pushReplacement(
        MaterialPageRoute<void>(
          builder: (_) => isRegistering
              ? FirstInfoPage(
                  apiBase: _apiBase,
                  accessToken: token,
                  initialName: accountName,
                  next: home)
              : home(accountName),
        ),
      );
    } on http.ClientException {
      if (mounted)
        _showValidationNotice('تعذر الاتصال بالخادم، تحقق من الإنترنت');
    } catch (_) {
      if (mounted)
        _showValidationNotice('حدث خطأ أثناء الاتصال، حاول مرة أخرى');
    } finally {
      if (mounted) setState(() => _isSubmitting = false);
    }
  }

  InputDecoration _inputDecoration({
    required String hint,
    required IconData icon,
    Widget? suffix,
  }) {
    // TGParty AppTextField look: a soft dark field with a rounded outline.
    return InputDecoration(
      hintText: hint,
      hintStyle:
          TextStyle(color: Colors.white.withValues(alpha: 0.42), fontSize: 14),
      prefixIcon:
          Icon(icon, color: Colors.white.withValues(alpha: 0.72), size: 20),
      suffixIcon: suffix,
      filled: true,
      fillColor: Colors.white.withValues(alpha: 0.07),
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 17),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: BorderSide(color: Colors.white.withValues(alpha: 0.13)),
      ),
      focusedBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: BorderSide(color: _tgPrimary, width: 1.4),
      ),
      errorBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: const BorderSide(color: Color(0xFFFF6B7A)),
      ),
      focusedErrorBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: const BorderSide(color: Color(0xFFFF6B7A)),
      ),
      errorStyle: const TextStyle(color: Color(0xFFFF8A96)),
    );
  }

  // ---------------------------------------------------------------------------
  //  TGParty sign-in look: a welcome screen (backdrop with three soft glows and a
  //  frosted card at the bottom) and the email form screen it opens.
  // ---------------------------------------------------------------------------
  bool _showEmailForm = false;

  Color get _tgPrimary => HL.palette?.primary ?? HappyLiveApp.gold;
  Color get _tgOnPrimary => HL.palette?.onPrimary ?? const Color(0xFF1E2233);
  Color get _tgInk => HL.palette?.background ?? const Color(0xFF0E0A18);
  Color get _tgDeep => Color.lerp(_tgInk, Colors.black, 0.45)!;
  List<Color> get _tgGlows => [
        _tgPrimary,
        HL.palette?.secondary ?? const Color(0xFFDC67E9),
        HL.palette?.primary ?? const Color(0xFFB79BFF),
      ];

  void _openEmailForm({required bool register}) {
    setState(() {
      _isRegister = register;
      _showEmailForm = true;
      _formKey.currentState?.reset();
    });
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: !_showEmailForm,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop && _showEmailForm) setState(() => _showEmailForm = false);
      },
      child: Scaffold(
        backgroundColor: _tgInk,
        resizeToAvoidBottomInset: false,
        body: AnnotatedRegion<SystemUiOverlayStyle>(
          value: SystemUiOverlayStyle.light,
          child: Stack(
            fit: StackFit.expand,
            children: [
              _tgBackdrop(),
              AnimatedSwitcher(
                duration: const Duration(milliseconds: 260),
                switchInCurve: Curves.easeOutCubic,
                transitionBuilder: (child, anim) => FadeTransition(
                  opacity: anim,
                  child: SlideTransition(
                    position: Tween<Offset>(
                            begin: const Offset(0, 0.04), end: Offset.zero)
                        .animate(anim),
                    child: child,
                  ),
                ),
                child: _showEmailForm
                    ? KeyedSubtree(
                        key: const ValueKey('tg-email'),
                        child: _tgEmailScreen(context))
                    : KeyedSubtree(
                        key: const ValueKey('tg-welcome'),
                        child: _tgWelcomeScreen(context)),
              ),
              if (_isRestoringSession)
                Positioned.fill(
                  child: ColoredBox(
                    color: _tgInk.withValues(alpha: 0.72),
                    child: Center(
                      child: SizedBox(
                        width: 34,
                        height: 34,
                        child: CircularProgressIndicator(
                            strokeWidth: 3, color: _tgPrimary),
                      ),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _tgBackdrop() {
    Widget glow(Color color,
            {double? top, double? bottom, double? left, double? right}) =>
        Positioned(
          top: top,
          bottom: bottom,
          left: left,
          right: right,
          child: IgnorePointer(
            child: ImageFiltered(
              imageFilter: ImageFilter.blur(sigmaX: 80, sigmaY: 80),
              child: Container(
                width: 260,
                height: 260,
                decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: color.withValues(alpha: 0.26)),
              ),
            ),
          ),
        );
    final glows = _tgGlows;
    return DecoratedBox(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [_tgInk, _tgDeep],
        ),
      ),
      child: Stack(
        children: [
          glow(glows[0], top: -60, right: -80),
          glow(glows[1], top: 220, left: -100),
          glow(glows[2], bottom: -40, right: 20),
        ],
      ),
    );
  }

  Widget _tgWelcomeScreen(BuildContext context) {
    return SafeArea(
      child: Stack(
        children: [
          // Language (start) and support (end) icons, as on the TGParty welcome screen.
          Positioned(
            top: 0,
            right: 4,
            child: IconButton(
              tooltip: 'اللغة',
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) => const AppGoLanguagePage(accessToken: ''),
                ),
              ),
              icon: const Icon(Icons.language_rounded,
                  color: Colors.white, size: 28),
            ),
          ),
          Positioned(
            top: 0,
            left: 4,
            child: IconButton(
              tooltip: 'الدعم',
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute<void>(
                  builder: (_) => const AppGoAboutPage(),
                ),
              ),
              icon: const Icon(Icons.support_agent_rounded,
                  color: Colors.white, size: 28),
            ),
          ),
          Align(
            alignment: const Alignment(0, -0.55),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                _tgLogo(110),
                const SizedBox(height: 14),
                Text(
                  _hasRegisteredOnThisDevice ? 'مرحباً بعودتك' : 'HAPPY LIVE',
                  style: const TextStyle(
                      color: Colors.white,
                      fontSize: 24,
                      fontWeight: FontWeight.w900,
                      letterSpacing: 1.6),
                ),
                const SizedBox(height: 6),
                Text(
                  'عالمك الاجتماعي في مكان واحد',
                  style: TextStyle(
                      color: Colors.white.withValues(alpha: 0.66),
                      fontSize: 13),
                ),
              ],
            ),
          ),
          Align(
            alignment: Alignment.bottomCenter,
            child: SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(17.5, 0, 17.5, 28),
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxWidth: 440),
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(24),
                  child: BackdropFilter(
                    filter: ImageFilter.blur(sigmaX: 20, sigmaY: 20),
                    child: Container(
                      padding: const EdgeInsets.fromLTRB(20, 24, 20, 22),
                      decoration: BoxDecoration(
                        color: _tgInk.withValues(alpha: 0.55),
                        borderRadius: BorderRadius.circular(24),
                        border: Border.all(
                            color: Colors.white.withValues(alpha: 0.13)),
                      ),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          _tgButton(
                            label: 'تسجيل الدخول بالبريد الإلكتروني',
                            leading: const Icon(Icons.mail_outline_rounded,
                                size: 24),
                            onTap: () => _openEmailForm(register: false),
                          ),
                          const SizedBox(height: 14),
                          _tgButton(
                            label: 'إنشاء حساب جديد',
                            primary: true,
                            leading: const Icon(Icons.person_add_alt_1_rounded,
                                size: 24),
                            onTap: () => _openEmailForm(register: true),
                          ),
                          const SizedBox(height: 14),
                          _tgButton(
                            label: 'تسجيل الدخول باستخدام Google',
                            leading: const _GoogleMark(),
                            isLoading: _isSubmitting && !_showEmailForm,
                            onTap: _signInWithGoogle,
                          ),
                          const SizedBox(height: 14),
                          _tgButton(
                            label: 'تسجيل الدخول برقم الهاتف',
                            leading: const Icon(Icons.phone_iphone_rounded,
                                size: 24),
                            onTap: _showPhoneCountryPicker,
                          ),
                          const SizedBox(height: 14),
                          _tgButton(
                            label: 'تسجيل الدخول بالـ ID',
                            leading: const Icon(Icons.badge_outlined, size: 24),
                            onTap: () => showFeatureSoon(context,
                                name: 'الدخول بالـ ID'),
                          ),
                          if (defaultTargetPlatform == TargetPlatform.iOS) ...[
                            const SizedBox(height: 14),
                            _tgButton(
                              label: 'تسجيل الدخول باستخدام Apple',
                              leading: const Icon(Icons.apple, size: 26),
                              onTap: () => showFeatureSoon(context,
                                  name: 'الدخول بـ Apple'),
                            ),
                          ],
                          const SizedBox(height: 24),
                          Divider(
                              color: Colors.white.withValues(alpha: 0.14),
                              thickness: 1.25,
                              height: 1),
                          const SizedBox(height: 20),
                          _tgLegalLinks(),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _tgEmailScreen(BuildContext context) {
    final bottomInset = MediaQuery.of(context).viewInsets.bottom;
    final labelStyle = TextStyle(
        color: Colors.white.withValues(alpha: 0.82),
        fontSize: 13,
        fontWeight: FontWeight.w700);
    Widget label(String text) => Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: Text(text, style: labelStyle));
    final eye = Colors.white.withValues(alpha: 0.6);
    return SafeArea(
      bottom: false,
      child: Column(
        children: [
          Align(
            alignment: Alignment.centerRight,
            child: IconButton(
              tooltip: 'رجوع',
              onPressed: () => setState(() => _showEmailForm = false),
              icon: const Icon(Icons.arrow_back_ios_new_rounded,
                  color: Colors.white, size: 22),
            ),
          ),
          Expanded(
            child: SingleChildScrollView(
              padding: EdgeInsets.fromLTRB(20, 0, 20, bottomInset + 28),
              child: Center(
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 440),
                  child: Form(
                    key: _formKey,
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Align(
                            alignment: Alignment.centerRight,
                            child: _tgLogo(
                                MediaQuery.of(context).size.width * 0.23)),
                        const SizedBox(height: 12),
                        Text(
                          _isRegister
                              ? 'إنشاء حساب جديد'
                              : 'تسجيل الدخول بالبريد الإلكتروني',
                          style: const TextStyle(
                              color: Colors.white,
                              fontSize: 25,
                              fontWeight: FontWeight.w600),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          _isRegister
                              ? 'انضم إلى مجتمع Happy Live وابدأ رحلتك'
                              : 'سجّل دخولك وتواصل مع عالمك',
                          style: TextStyle(
                              color: Colors.white.withValues(alpha: 0.72),
                              fontSize: 16),
                        ),
                        const SizedBox(height: 30),
                        if (_isRegister) ...[
                          label('الاسم'),
                          TextFormField(
                            controller: _name,
                            style: const TextStyle(color: Colors.white),
                            textInputAction: TextInputAction.next,
                            decoration: _inputDecoration(
                                hint: 'اكتب اسمك',
                                icon: Icons.person_outline_rounded),
                            validator: (value) =>
                                (value == null || value.trim().isEmpty)
                                    ? 'اكتب اسمك'
                                    : null,
                          ),
                          const SizedBox(height: 18),
                        ],
                        label('البريد الإلكتروني'),
                        TextFormField(
                          controller: _email,
                          style: const TextStyle(color: Colors.white),
                          keyboardType: TextInputType.emailAddress,
                          textInputAction: TextInputAction.next,
                          autofillHints: const [AutofillHints.email],
                          decoration: _inputDecoration(
                              hint: 'example@email.com',
                              icon: Icons.mail_outline_rounded),
                          validator: (value) {
                            final email = value?.trim() ?? '';
                            if (email.isEmpty ||
                                !email.contains('@') ||
                                !email.contains('.')) {
                              return 'أدخل بريدًا إلكترونيًا صحيحًا';
                            }
                            return null;
                          },
                        ),
                        const SizedBox(height: 18),
                        label('كلمة المرور'),
                        TextFormField(
                          controller: _password,
                          style: const TextStyle(color: Colors.white),
                          obscureText: _hidePassword,
                          textInputAction: _isRegister
                              ? TextInputAction.next
                              : TextInputAction.done,
                          onFieldSubmitted:
                              _isRegister ? null : (_) => _submit(),
                          autofillHints: _isRegister
                              ? const [AutofillHints.newPassword]
                              : const [AutofillHints.password],
                          decoration: _inputDecoration(
                            hint: 'أدخل كلمة المرور',
                            icon: Icons.lock_outline_rounded,
                            suffix: IconButton(
                              onPressed: () => setState(
                                  () => _hidePassword = !_hidePassword),
                              icon: Icon(
                                  _hidePassword
                                      ? Icons.visibility_off_outlined
                                      : Icons.visibility_outlined,
                                  color: eye,
                                  size: 20),
                            ),
                          ),
                          validator: (value) {
                            if ((value ?? '').length < 8)
                              return 'كلمة المرور يجب أن تكون 8 أحرف على الأقل';
                            return null;
                          },
                        ),
                        if (_isRegister) ...[
                          const SizedBox(height: 18),
                          label('تأكيد كلمة المرور'),
                          TextFormField(
                            controller: _confirmPassword,
                            style: const TextStyle(color: Colors.white),
                            obscureText: _hideConfirmPassword,
                            textInputAction: TextInputAction.done,
                            decoration: _inputDecoration(
                              hint: 'أعد كتابة كلمة المرور',
                              icon: Icons.lock_reset_rounded,
                              suffix: IconButton(
                                onPressed: () => setState(() =>
                                    _hideConfirmPassword =
                                        !_hideConfirmPassword),
                                icon: Icon(
                                    _hideConfirmPassword
                                        ? Icons.visibility_off_outlined
                                        : Icons.visibility_outlined,
                                    color: eye,
                                    size: 20),
                              ),
                            ),
                            validator: (value) => value != _password.text
                                ? 'كلمتا المرور غير متطابقتين'
                                : null,
                          ),
                          const SizedBox(height: 8),
                          CheckboxListTile(
                            value: _acceptedTerms,
                            onChanged: (value) =>
                                setState(() => _acceptedTerms = value ?? false),
                            contentPadding: EdgeInsets.zero,
                            controlAffinity: ListTileControlAffinity.leading,
                            activeColor: _tgPrimary,
                            checkColor: _tgOnPrimary,
                            side: BorderSide(
                                color: Colors.white.withValues(alpha: 0.5)),
                            title: Wrap(
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: [
                                Text('أوافق على ',
                                    style: TextStyle(
                                        color:
                                            Colors.white.withValues(alpha: 0.7),
                                        fontSize: 12)),
                                InkWell(
                                  onTap: () => _openLegalDocument('terms'),
                                  child: Text('الشروط والأحكام',
                                      style: TextStyle(
                                          color: _tgPrimary,
                                          fontSize: 12,
                                          decoration: TextDecoration.underline,
                                          decorationColor: _tgPrimary)),
                                ),
                                Text(' و',
                                    style: TextStyle(
                                        color:
                                            Colors.white.withValues(alpha: 0.7),
                                        fontSize: 12)),
                                InkWell(
                                  onTap: () => _openLegalDocument('privacy'),
                                  child: Text('سياسة الخصوصية',
                                      style: TextStyle(
                                          color: _tgPrimary,
                                          fontSize: 12,
                                          decoration: TextDecoration.underline,
                                          decorationColor: _tgPrimary)),
                                ),
                              ],
                            ),
                          ),
                        ] else
                          Align(
                            alignment: Alignment.centerRight,
                            child: TextButton(
                              onPressed: () => _showResetDialog(context),
                              child: Text('استعادة كلمة المرور؟',
                                  style: TextStyle(
                                      color:
                                          Colors.white.withValues(alpha: 0.85),
                                      fontSize: 13)),
                            ),
                          ),
                        const SizedBox(height: 26),
                        Center(
                          child: SizedBox(
                            width: 240,
                            child: _tgButton(
                              label:
                                  _isRegister ? 'إنشاء حساب' : 'تسجيل الدخول',
                              primary: true,
                              isLoading: _isSubmitting,
                              onTap: _submit,
                            ),
                          ),
                        ),
                        const SizedBox(height: 18),
                        Center(
                          child: TextButton(
                            onPressed: () => setState(() {
                              _isRegister = !_isRegister;
                              _formKey.currentState?.reset();
                            }),
                            child: Text(
                              _isRegister
                                  ? 'لديك حساب بالفعل؟ تسجيل الدخول'
                                  : 'ليس لديك حساب؟ إنشاء حساب جديد',
                              style: TextStyle(
                                  color: Colors.white.withValues(alpha: 0.85),
                                  fontSize: 13,
                                  fontWeight: FontWeight.w600),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _tgLogo(double size) => ClipRRect(
        borderRadius: BorderRadius.circular(size * 0.28),
        child: Image.asset(
          'assets/images/app_icon2.png.PNG',
          width: size,
          height: size,
          fit: BoxFit.contain,
          errorBuilder: (_, __, ___) =>
              Icon(Icons.live_tv_rounded, color: _tgPrimary, size: size * 0.6),
        ),
      );

  /// TGParty AppButton: a large pill, primary (filled) or secondary (frosted outline).
  Widget _tgButton({
    required String label,
    required VoidCallback onTap,
    Widget? leading,
    bool primary = false,
    bool isLoading = false,
  }) {
    final fg = primary ? _tgOnPrimary : Colors.white;
    final disabled = _isSubmitting && !isLoading;
    return Opacity(
      opacity: disabled ? 0.55 : 1,
      child: Material(
        color: primary ? _tgPrimary : Colors.white.withValues(alpha: 0.08),
        shape: StadiumBorder(
          side: primary
              ? BorderSide.none
              : BorderSide(color: Colors.white.withValues(alpha: 0.22)),
        ),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: (_isSubmitting) ? null : onTap,
          child: SizedBox(
            height: 54,
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 18),
              child: isLoading
                  ? Center(
                      child: SizedBox(
                          width: 22,
                          height: 22,
                          child: CircularProgressIndicator(
                              strokeWidth: 2.5, color: fg)))
                  : Row(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        if (leading != null) ...[
                          IconTheme(
                              data: IconThemeData(color: fg, size: 24),
                              child: leading),
                          const SizedBox(width: 10),
                        ],
                        Flexible(
                          child: Text(
                            label,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                                color: fg,
                                fontSize: 15.5,
                                fontWeight: FontWeight.w700),
                          ),
                        ),
                      ],
                    ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _tgLegalLinks() {
    final text =
        Color.lerp(Colors.white.withValues(alpha: 0.6), Colors.white, 0.3)!;
    Widget link(String label, String type) => InkWell(
          onTap: () => _openLegalDocument(type),
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 4),
            child: Text(
              label,
              softWrap: false,
              style: const TextStyle(
                  color: Colors.white,
                  fontSize: 13,
                  decoration: TextDecoration.underline,
                  decorationColor: Colors.white),
            ),
          ),
        );
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Text('بالتسجيل فإنك توافق على',
            textAlign: TextAlign.center,
            style: TextStyle(color: text, fontSize: 13)),
        const SizedBox(height: 4),
        Wrap(
          alignment: WrapAlignment.center,
          crossAxisAlignment: WrapCrossAlignment.center,
          spacing: 8,
          children: [
            link('شروط الخدمة', 'terms'),
            Text('•', style: TextStyle(color: text)),
            link('سياسة الخصوصية', 'privacy'),
          ],
        ),
      ],
    );
  }

  void _openLegalDocument(String type) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => LegalDocumentPage(type: type),
      ),
    );
  }

  void _showResetDialog(BuildContext context) {
    final emailController = TextEditingController(text: _email.text);
    showDialog<void>(
      context: context,
      barrierDismissible: false,
      builder: (dialogContext) => AlertDialog(
        insetPadding: const EdgeInsets.symmetric(horizontal: 20, vertical: 24),
        contentPadding: const EdgeInsets.fromLTRB(24, 18, 24, 12),
        actionsPadding: const EdgeInsets.fromLTRB(18, 0, 18, 16),
        backgroundColor: HL.c(0xFF1E2233),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(22),
          side: const BorderSide(color: Color(0xFFE4E4EC), width: 1),
        ),
        title: Text(
          'استعادة كلمة المرور',
          textAlign: TextAlign.center,
          style: TextStyle(
              fontSize: 21,
              fontWeight: FontWeight.w800,
              color: HappyLiveApp.gold),
        ),
        content: SizedBox(
          width: 360,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Text(
                'أدخل بريدك الإلكتروني لاستعادة الوصول إلى حسابك',
                textAlign: TextAlign.center,
                style: TextStyle(
                    color: const Color(0xFF8B899A), fontSize: 13, height: 1.5),
              ),
              const SizedBox(height: 18),
              TextField(
                controller: emailController,
                keyboardType: TextInputType.emailAddress,
                decoration: InputDecoration(
                  hintText: 'البريد الإلكتروني',
                  prefixIcon: Icon(Icons.mail_outline_rounded,
                      color: HappyLiveApp.gold),
                  filled: true,
                  fillColor: const Color(0xFFFAF6EA),
                  contentPadding:
                      const EdgeInsets.symmetric(horizontal: 16, vertical: 18),
                  border: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(14),
                    borderSide: const BorderSide(color: Color(0xFFE4E4EC)),
                  ),
                  enabledBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(14),
                    borderSide: const BorderSide(color: Color(0xFFE4E4EC)),
                  ),
                  focusedBorder: OutlineInputBorder(
                    borderRadius: BorderRadius.circular(14),
                    borderSide:
                        BorderSide(color: HappyLiveApp.gold, width: 1.3),
                  ),
                ),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () {
              Navigator.pop(dialogContext);
              _showNotConnected();
            },
            child: const Text('متابعة'),
          ),
        ],
      ),
    ).whenComplete(emailController.dispose);
  }
}

class SessionHomePage extends StatefulWidget {
  const SessionHomePage(
      {super.key,
      required this.name,
      required this.email,
      required this.userId,
      required this.accessToken,
      this.initialIndex = 0});
  final String name;
  final String email;
  final String userId;
  final String accessToken;
  final int initialIndex;
  @override
  State<SessionHomePage> createState() => _SessionHomePageState();
}

class _SessionHomePageState extends State<SessionHomePage> {
  static const String _apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1');
  late String _profileName =
      widget.name.trim().isEmpty ? 'عضو Happy Live' : widget.name.trim();
  late String _profilePublicId = widget.userId;
  String _profileBio = '';
  String _profileBirthDate = '2000-01-01';
  String _profileGender = 'ذكر';
  String _profileCountry = '';
  String? _profileAvatarUrl;
  int _walletBalance = 0;
  late final FeedRepository _feedRepository = HttpFeedRepository();
  bool _isRefreshingProfile = false;
  String get _name => _profileName;
  String get _initial => _name.characters.first.toUpperCase();

  @override
  void initState() {
    super.initState();
    FeedConfig.authToken = () => widget.accessToken;
    FeedConfig.userId = () => widget.userId;
    FeedConfig.myAvatar = () => _profileAvatarUrl ?? '';
    CannonConfig.setAuthToken(widget.accessToken);
    GlobalGiftEvents.instance.connect(widget.accessToken);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      _refreshProfile();
      _refreshWalletBalance();
    });
  }

  @override
  void dispose() {
    GlobalGiftEvents.instance.disconnect();
    FeedConfig.authToken = () => '';
    FeedConfig.userId = () => '';
    FeedConfig.myAvatar = () => '';
    if (_feedRepository is HttpFeedRepository) _feedRepository.close();
    CannonConfig.setAuthToken('');
    super.dispose();
  }

  Future<void> _refreshProfile() async {
    if (_isRefreshingProfile) return;
    _isRefreshingProfile = true;
    try {
      final response = await http.get(
        Uri.parse('$_apiBase/auth/me'),
        headers: {'Authorization': 'Bearer ${widget.accessToken}'},
      ).timeout(const Duration(seconds: 15));
      if (response.statusCode != 200) return;
      final payload = jsonDecode(response.body) as Map<String, dynamic>;
      final user =
          payload['user'] as Map<String, dynamic>? ?? <String, dynamic>{};
      final latestName =
          (user['name'] ?? user['display_name'] ?? '').toString().trim();
      final latestId =
          (user['happy_id'] ?? user['gabo_id'] ?? '').toString().trim();
      await SessionTokenStore.writeUser(jsonEncode(user));
      if (!mounted) return;
      setState(() {
        if (latestName.isNotEmpty) _profileName = latestName;
        if (RegExp(r'^\\d{8}$').hasMatch(latestId)) _profilePublicId = latestId;
        _profileBio = (user['bio'] ?? '').toString();
        _profileBirthDate = (user['birthday'] ?? '2000-01-01').toString();
        _profileGender =
            (user['gender'] ?? 'male') == 'female' ? 'أنثى' : 'ذكر';
        _profileCountry = (user['country_name'] ?? '').toString();
        final avatar =
            (user['avatar_url'] ?? user['avatar_key'] ?? '').toString().trim();
        _profileAvatarUrl = avatar.isEmpty ? null : avatar;
      });
    } catch (_) {
      // Keep the cached profile visible if the network is temporarily unavailable.
    } finally {
      _isRefreshingProfile = false;
    }
  }

  Future<void> _refreshWalletBalance() async {
    try {
      final response = await http.get(
        Uri.parse('$_apiBase/wallet'),
        headers: {'Authorization': 'Bearer ${widget.accessToken}'},
      ).timeout(const Duration(seconds: 12));
      if (response.statusCode != 200) return;
      final payload = jsonDecode(response.body) as Map<String, dynamic>;
      if (payload['ok'] != true) return;
      final balance = (payload['balance'] as num?)?.toInt() ?? 0;
      if (mounted && balance != _walletBalance) {
        setState(() => _walletBalance = balance);
      }
    } catch (_) {
      // Keep the last known balance when the wallet endpoint is temporarily unavailable.
    }
  }

  Future<void> _openEditProfile() async {
    await Navigator.of(context).push<void>(MaterialPageRoute(
        builder: (_) => EditProfilePage(
              apiBase: _apiBase,
              accessToken: widget.accessToken,
              name: _profileName,
              bio: _profileBio,
              avatarUrl: _profileAvatarUrl ?? '',
              birthDate: _profileBirthDate,
              gender: _profileGender,
              country: _profileCountry,
              onSave: _saveEditedProfile,
            )));
  }

  Future<void> _saveEditedProfile(EditProfileData data) async {
    try {
      final genderValue = data.gender == 'أنثى' ? 'female' : 'male';
      final response = await http
          .patch(Uri.parse('$_apiBase/profile'),
              headers: {
                'Authorization': 'Bearer ${widget.accessToken}',
                'Content-Type': 'application/json'
              },
              body: jsonEncode({
                'name': data.name,
                'bio': data.bio,
                'avatarUrl': data.avatarUrl,
                'birthday': data.birthDate,
                'gender': genderValue,
                'countryName': data.country
              }))
          .timeout(const Duration(seconds: 20));
      final payload = jsonDecode(response.body) as Map<String, dynamic>;
      if (response.statusCode != 200 || payload['ok'] != true)
        throw Exception(
            (payload['message'] ?? payload['error'] ?? 'تعذر حفظ التعديلات')
                .toString());
      final user =
          payload['user'] as Map<String, dynamic>? ?? <String, dynamic>{};
      if (!mounted) return;
      setState(() {
        _profileName = (user['name'] ?? data.name).toString();
        _profileBio = (user['bio'] ?? data.bio).toString();
        _profileBirthDate = (user['birthday'] ?? data.birthDate).toString();
        _profileGender =
            (user['gender'] ?? genderValue) == 'female' ? 'أنثى' : 'ذكر';
        _profileCountry = (user['country_name'] ?? data.country).toString();
        final avatar =
            (user['avatar_url'] ?? data.avatarUrl ?? '').toString().trim();
        _profileAvatarUrl = avatar.isEmpty ? null : avatar;
      });
      await SessionTokenStore.writeUser(jsonEncode({
        'name': _profileName,
        'happy_id': _profilePublicId,
        'bio': _profileBio,
        'birthday': _profileBirthDate,
        'gender': genderValue,
        'country_name': _profileCountry,
        'avatar_url': _profileAvatarUrl
      }));
      if (mounted) {
        Navigator.of(context).pop();
        showCenteredNotification(
            context,
            const SnackBar(
                content: Text('تم تحديث الملف الشخصي بنجاح'),
                behavior: SnackBarBehavior.floating));
      }
    } catch (error) {
      if (mounted)
        showCenteredNotification(
            context,
            SnackBar(
                content: Text(error.toString().replaceFirst('Exception: ', '')),
                behavior: SnackBarBehavior.floating));
    }
  }

  void _soon(String feature) {
    showFeatureSoon(context);
  }

  Future<void> _openWallet() async {
    await Navigator.of(context).push<void>(MaterialPageRoute(
      builder: (_) =>
          WalletPage(apiBase: _apiBase, accessToken: widget.accessToken),
    ));
    if (mounted) await _refreshWalletBalance();
  }

  void _openMySidePanel() {
    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => const _HappyMySpacePage()),
    );
  }

  Future<void> _logout() async {
    try {
      await http.post(Uri.parse('$_apiBase/auth/logout'), headers: {
        'Authorization': 'Bearer ' + widget.accessToken
      }).timeout(const Duration(seconds: 10));
    } catch (_) {}
    await SessionTokenStore.clear();
    await SessionTokenStore.writeUser('');
    await SessionTokenStore.writeTab(0);
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
        MaterialPageRoute<void>(builder: (_) => const LoginPage()),
        (route) => false);
  }

  late int _currentIndex = widget.initialIndex.clamp(0, 4).toInt();

  void _selectTab(int index) {
    setState(() => _currentIndex = index);
    SessionTokenStore.writeTab(index);
  }

  @override
  Widget build(BuildContext context) {
    final pages = <Widget>[
      FeedScreen(
        repo: _feedRepository,
        showBottomNav: false,
        isActive: _currentIndex == 0,
        onNavTap: _selectTab,
        onLiveTap: () => _selectTab(1),
      ),
      TGPartyRoomsPage(accessToken: widget.accessToken),
      HappyPostsPage(
        accessToken: widget.accessToken,
        name: _name,
      ),
      TGPartyChatsPage(apiBase: _apiBase, accessToken: widget.accessToken),
      HappyProfilePage(
        name: _name,
        email: widget.email,
        userId: _profilePublicId,
        initial: _initial,
        photoUrl: _profileAvatarUrl,
        bio: _profileBio,
        onEdit: _openEditProfile,
        onLogout: _logout,
        onSoon: _soon,
        onWallet: _openWallet,
        balance: _walletBalance,
        accessToken: widget.accessToken,
      ),
    ];

    return Directionality(
      textDirection: TextDirection.rtl,
      child: Container(
        width: double.infinity,
        height: double.infinity,
        // Keep the full screen painted while Scaffold resizes its body for
        // the keyboard. This prevents the root dark background showing below
        // the page whenever the search field gains or loses focus.
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [
              Color(0xFFF6F8FC),
              Color(0xFFEFF4FA),
              Color(0xFFEAF1F8),
            ],
            stops: [0.0, 0.45, 1.0],
          ),
        ),
        child: Scaffold(
          backgroundColor: Colors.transparent,
          body: SafeArea(
            child: IndexedStack(
              index: _currentIndex,
              children: pages,
            ),
          ),
          bottomNavigationBar: CustomBottomNav(
            currentIndex: _currentIndex,
            onTap: _selectTab,
          ),
        ),
      ),
    );
  }
}

class _HappyMessagesTab extends StatefulWidget {
  const _HappyMessagesTab({required this.apiBase, required this.accessToken});
  final String apiBase;
  final String accessToken;

  @override
  State<_HappyMessagesTab> createState() => _HappyMessagesTabState();
}

class _HappyMessagesTabState extends State<_HappyMessagesTab> {
  final TextEditingController _search = TextEditingController();
  Timer? _debounce;
  Timer? _conversationsRefreshTimer;
  bool _isLoadingConversations = false;
  bool _loading = true;
  bool _searching = false;
  String? _error;
  List<Map<String, dynamic>> _conversations = [];
  List<Map<String, dynamic>> _users = [];
  List<Map<String, dynamic>> _groups = [];

  Map<String, String> get _headers => {
        'Authorization': 'Bearer ${widget.accessToken}',
        'Content-Type': 'application/json',
      };

  @override
  void initState() {
    super.initState();
    _loadConversations();
    // Keep the inbox current while it is visible, without requiring a manual refresh.
    _conversationsRefreshTimer = Timer.periodic(
      const Duration(seconds: 1),
      (_) {
        if (mounted && _search.text.trim().length < 2) {
          _loadConversations(silent: true);
        }
      },
    );
  }

  @override
  void dispose() {
    _conversationsRefreshTimer?.cancel();
    _debounce?.cancel();
    _search.dispose();
    super.dispose();
  }

  Future<Map<String, dynamic>> _request(String path,
      {String method = 'GET', Map<String, dynamic>? body}) async {
    final uri = Uri.parse('${widget.apiBase}$path');
    late http.Response response;
    if (method == 'POST') {
      response = await http
          .post(uri, headers: _headers, body: jsonEncode(body ?? {}))
          .timeout(const Duration(seconds: 20));
    } else {
      response = await http
          .get(uri, headers: _headers)
          .timeout(const Duration(seconds: 20));
    }
    final decoded = jsonDecode(response.body);
    final data =
        decoded is Map<String, dynamic> ? decoded : <String, dynamic>{};
    if (response.statusCode < 200 ||
        response.statusCode >= 300 ||
        data['ok'] != true) {
      throw Exception(
          (data['message'] ?? data['error'] ?? 'تعذر الاتصال بخدمة الرسائل')
              .toString());
    }
    return data;
  }

  Future<void> _loadConversations({bool silent = false}) async {
    if (_isLoadingConversations) return;
    _isLoadingConversations = true;
    if (!silent && mounted)
      setState(() {
        _loading = true;
        _error = null;
      });
    try {
      final data = await _request('/messages/conversations');
      final rows = (data['conversations'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();

      // Legacy direct chats may contain more than one conversation for the
      // same pair of users. Keep the most recently active one in the inbox;
      // retain group conversations independently and do not delete history.
      rows.sort((a, b) {
        DateTime activity(Map<String, dynamic> item) {
          final value = item['lastMessageAt'] ?? item['updatedAt'];
          return DateTime.tryParse((value ?? '').toString()) ??
              DateTime.fromMillisecondsSinceEpoch(0);
        }

        return activity(b).compareTo(activity(a));
      });
      final seen = <String>{};
      final uniqueRows = <Map<String, dynamic>>[];
      for (final row in rows) {
        final kind = (row['kind'] ?? 'direct').toString();
        final conversationId = (row['id'] ?? '').toString();
        final otherUserId = (row['otherUserId'] ?? '').toString();
        final key = kind == 'direct' && otherUserId.isNotEmpty
            ? 'direct:$otherUserId'
            : '$kind:$conversationId';
        if (seen.add(key)) uniqueRows.add(row);
      }
      if (mounted)
        setState(() {
          _conversations = uniqueRows;
          _loading = false;
          _error = null;
        });
    } catch (e) {
      if (mounted && !silent)
        setState(() {
          _error = e.toString().replaceFirst('Exception: ', '');
          _loading = false;
        });
    } finally {
      _isLoadingConversations = false;
    }
  }

  void _onSearchChanged(String value) {
    _debounce?.cancel();
    final q = value.trim();
    if (q.length < 2) {
      setState(() {
        _searching = false;
        _users = [];
        _groups = [];
      });
      return;
    }
    _debounce =
        Timer(const Duration(milliseconds: 350), () => _searchPeople(q));
  }

  Future<void> _searchPeople(String q) async {
    if (mounted) setState(() => _searching = true);
    try {
      final data =
          await _request('/messages/search?q=${Uri.encodeQueryComponent(q)}');
      if (!mounted || _search.text.trim() != q) return;
      setState(() {
        _users = (data['users'] as List? ?? const [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _groups = (data['groups'] as List? ?? const [])
            .whereType<Map>()
            .map((e) => Map<String, dynamic>.from(e))
            .toList();
        _searching = false;
      });
    } catch (e) {
      if (mounted)
        setState(() {
          _searching = false;
          _error = e.toString().replaceFirst('Exception: ', '');
        });
    }
  }

  Future<void> _startDirect(Map<String, dynamic> user) async {
    try {
      final data = await _request('/messages/conversations',
          method: 'POST', body: {'recipientId': user['userId']});
      final id = (data['conversationId'] ?? '').toString();
      if (id.isEmpty || !mounted) return;
      _openConversation({
        'id': id,
        'kind': 'direct',
        'displayName': user['name'],
        'avatarUrl': user['avatarUrl'],
        'otherUserId': user['userId']
      });
      await _loadConversations();
    } catch (e) {
      if (mounted)
        showCenteredNotification(
            context,
            SnackBar(
                content: Text(e.toString().replaceFirst('Exception: ', ''))));
    }
  }

  void _openConversation(Map<String, dynamic> item) {
    Navigator.of(context)
        .push(MaterialPageRoute<void>(
          builder: (_) => _HappyConversationPage(
            apiBase: widget.apiBase,
            accessToken: widget.accessToken,
            conversation: item,
          ),
        ))
        .then((_) => _loadConversations(silent: true));
  }

  Widget _avatar(String? url, {double size = 48}) {
    return HappyNetworkAvatar(
      url: (url ?? '').trim(),
      size: size,
      backgroundColor: HL.c(0xFFFFF2D3),
      fallback: Icon(Icons.person_rounded, color: HL.c(0xFFD0A044)),
    );
  }

  Widget _personTile(Map<String, dynamic> user) => ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
        leading: _avatar(user['avatarUrl']?.toString()),
        title: Text((user['name'] ?? 'مستخدم').toString(),
            style: TextStyle(
                color: HL.c(0xFF1E2233), fontWeight: FontWeight.w800)),
        subtitle: Text('ID: ${user['userCode'] ?? '—'}',
            style: const TextStyle(color: Color(0xFF9291A0), fontSize: 11)),
        trailing:
            Icon(Icons.chat_bubble_outline_rounded, color: HL.c(0xFFD9A93C)),
        onTap: () => _startDirect(user),
      );

  @override
  Widget build(BuildContext context) {
    final hasQuery = _search.text.trim().length >= 2;
    return Container(
      width: double.infinity,
      height: double.infinity,
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [HL.c(0xFF0B0A12), HL.c(0xFF14131F), HL.c(0xFF0E0D16)],
          stops: [0.0, 0.45, 1.0],
        ),
      ),
      child: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(18, 18, 18, 12),
            child:
                Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('الرسائل',
                  style: TextStyle(
                      color: Color(0xFFF5F4FA),
                      fontSize: 25,
                      fontWeight: FontWeight.w900)),
              const SizedBox(height: 5),
              const Text('محادثاتك الخاصة ومجموعاتك في مكان واحد',
                  style: TextStyle(color: Color(0xFFA6A2B8), fontSize: 12)),
              const SizedBox(height: 16),
              TextField(
                controller: _search,
                onChanged: _onSearchChanged,
                textDirection: TextDirection.rtl,
                textInputAction: TextInputAction.search,
                style: const TextStyle(
                    color: Color(0xFFF5F4FA),
                    fontSize: 14,
                    fontWeight: FontWeight.w600),
                decoration: InputDecoration(
                  hintText: 'ابحث عن أصدقاء أو مجموعات الدردشة',
                  hintStyle:
                      const TextStyle(color: Color(0xFF757288), fontSize: 13),
                  prefixIcon:
                      Icon(Icons.search_rounded, color: HL.c(0xFFF0A62B)),
                  filled: true,
                  fillColor: HL.c(0xFF181724),
                  contentPadding:
                      const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
                  enabledBorder: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(17),
                      borderSide: BorderSide(color: HL.c(0xFF262436))),
                  focusedBorder: OutlineInputBorder(
                      borderRadius: BorderRadius.circular(17),
                      borderSide:
                          BorderSide(color: HL.c(0xFFF0A62B), width: 1.3)),
                ),
              ),
            ]),
          ),
          Expanded(
            child: ListView(
              padding: const EdgeInsets.fromLTRB(14, 0, 14, 28),
              children: [
                if (_error != null && !_loading)
                  Padding(
                      padding: const EdgeInsets.all(12),
                      child: Text(_error!,
                          textAlign: TextAlign.center,
                          style: const TextStyle(color: Colors.redAccent))),
                if (hasQuery) ...[
                  if (_searching)
                    Padding(
                        padding: EdgeInsets.all(18),
                        child: Center(
                            child: CircularProgressIndicator(
                                color: HL.c(0xFFD9A93C)))),
                  if (!_searching && _users.isEmpty && _groups.isEmpty)
                    const Padding(
                        padding: EdgeInsets.all(24),
                        child: Text('لا توجد نتائج مطابقة',
                            textAlign: TextAlign.center,
                            style: TextStyle(color: Color(0xFF9291A0)))),
                  if (_users.isNotEmpty) ...[
                    Padding(
                        padding: EdgeInsets.fromLTRB(6, 8, 6, 6),
                        child: Text('الأشخاص',
                            style: TextStyle(
                                color: HL.c(0xFF8D6B2A),
                                fontWeight: FontWeight.w900))),
                    ..._users.map(_personTile),
                  ],
                  if (_groups.isNotEmpty) ...[
                    Padding(
                        padding: EdgeInsets.fromLTRB(6, 14, 6, 6),
                        child: Text('مجموعات أنت عضو فيها',
                            style: TextStyle(
                                color: HL.c(0xFF8D6B2A),
                                fontWeight: FontWeight.w900))),
                    ..._groups.map((group) => ListTile(
                          leading: CircleAvatar(
                              backgroundColor: HL.c(0xFFFFF2D3),
                              child: Icon(Icons.groups_rounded,
                                  color: HL.c(0xFFD0A044))),
                          title: Text((group['title'] ?? 'مجموعة').toString(),
                              style: TextStyle(
                                  color: HL.c(0xFF1E2233),
                                  fontWeight: FontWeight.w800)),
                          subtitle: Text('${group['memberCount'] ?? 0} أعضاء',
                              style: const TextStyle(
                                  color: Color(0xFF9291A0), fontSize: 11)),
                          onTap: () => _openConversation({
                            'id': group['conversationId'],
                            'kind': 'group',
                            'displayName': group['title']
                          }),
                        )),
                  ],
                ] else ...[
                  Padding(
                      padding: EdgeInsets.fromLTRB(6, 8, 6, 8),
                      child: Text('محادثاتك',
                          style: TextStyle(
                              color: HL.c(0xFF8D6B2A),
                              fontWeight: FontWeight.w900))),
                  if (_loading)
                    Padding(
                        padding: EdgeInsets.all(25),
                        child: Center(
                            child: CircularProgressIndicator(
                                color: HL.c(0xFFD9A93C)))),
                  if (!_loading && _conversations.isEmpty)
                    Container(
                      margin: const EdgeInsets.only(top: 12),
                      padding: const EdgeInsets.fromLTRB(20, 28, 20, 28),
                      decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(18),
                          border: Border.all(color: const Color(0xFFE4E4EC))),
                      child: Column(children: [
                        Icon(Icons.forum_outlined,
                            color: HL.c(0xFFD9A93C), size: 34),
                        SizedBox(height: 12),
                        Text('لا توجد محادثات بعد',
                            style: TextStyle(
                                color: HL.c(0xFF1E2233),
                                fontWeight: FontWeight.w900)),
                        SizedBox(height: 6),
                        Text('ابحث عن صديق وابدأ محادثتك الأولى.',
                            textAlign: TextAlign.center,
                            style: TextStyle(
                                color: Color(0xFF9A98AD), fontSize: 12)),
                      ]),
                    ),
                  ..._conversations.map((item) {
                    final group = item['kind'] == 'group';
                    final title = (item['displayName'] ??
                            (group ? item['title'] : 'محادثة'))
                        .toString();
                    return Card(
                      elevation: 0,
                      color: HL.c(0xFF181724),
                      margin: const EdgeInsets.symmetric(vertical: 4),
                      shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(15),
                          side: BorderSide(color: HL.c(0xFF262436))),
                      child: ListTile(
                        leading: group
                            ? CircleAvatar(
                                backgroundColor: HL.c(0x33F0A62B),
                                child: Icon(Icons.groups_rounded,
                                    color: HL.c(0xFFF0A62B)))
                            : _avatar(item['avatarUrl']?.toString()),
                        title: Text(title,
                            style: const TextStyle(
                                color: Color(0xFFF5F4FA),
                                fontWeight: FontWeight.w800)),
                        subtitle: Text(
                            (item['lastMessage'] ?? 'ابدأ المحادثة').toString(),
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                                color: Color(0xFFA6A2B8), fontSize: 11)),
                        trailing: (item['unreadCount'] as num? ?? 0) > 0
                            ? CircleAvatar(
                                radius: 12,
                                backgroundColor: HL.c(0xFFF0A62B),
                                child: Text('${item['unreadCount']}',
                                    style: const TextStyle(
                                        color: Colors.white, fontSize: 10)))
                            : Icon(Icons.chevron_left_rounded,
                                color: HL.c(0xFFF0A62B)),
                        onTap: () =>
                            _openConversation({...item, 'displayName': title}),
                      ),
                    );
                  }),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class _HappyConversationPage extends StatefulWidget {
  const _HappyConversationPage(
      {required this.apiBase,
      required this.accessToken,
      required this.conversation});
  final String apiBase;
  final String accessToken;
  final Map<String, dynamic> conversation;

  @override
  State<_HappyConversationPage> createState() => _HappyConversationPageState();
}

class _HappyConversationPageState extends State<_HappyConversationPage> {
  final TextEditingController _input = TextEditingController();
  final ScrollController _scroll = ScrollController();
  Timer? _refreshTimer;
  bool _loading = true;
  bool _sending = false;
  String? _error;
  String _currentUserId = '';
  List<Map<String, dynamic>> _messages = [];

  Map<String, String> get _headers => {
        'Authorization': 'Bearer ${widget.accessToken}',
        'Content-Type': 'application/json'
      };

  @override
  void initState() {
    super.initState();
    _loadMessages();
    _refreshTimer = Timer.periodic(
        const Duration(seconds: 1), (_) => _loadMessages(silent: true));
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    _input.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _loadMessages({bool silent = false}) async {
    if (!silent && mounted)
      setState(() {
        _loading = true;
        _error = null;
      });
    try {
      final id =
          Uri.encodeComponent((widget.conversation['id'] ?? '').toString());
      final response = await http
          .get(
              Uri.parse(
                  '${widget.apiBase}/messages/conversations/$id/messages?limit=100'),
              headers: _headers)
          .timeout(const Duration(seconds: 20));
      final data = jsonDecode(response.body) as Map<String, dynamic>;
      if (response.statusCode != 200 || data['ok'] != true)
        throw Exception(
            (data['message'] ?? data['error'] ?? 'تعذر تحميل الرسائل')
                .toString());
      final rows = (data['messages'] as List? ?? const [])
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
      if (!mounted) return;
      setState(() {
        _messages = rows;
        _currentUserId = (data['currentUserId'] ?? '').toString();
        _loading = false;
        _error = null;
      });
      await http
          .patch(Uri.parse('${widget.apiBase}/messages/conversations/$id/read'),
              headers: _headers)
          .timeout(const Duration(seconds: 10));
      if (!silent && _scroll.hasClients)
        _scroll.jumpTo(_scroll.position.maxScrollExtent);
    } catch (e) {
      if (mounted && !silent)
        setState(() {
          _loading = false;
          _error = e.toString().replaceFirst('Exception: ', '');
        });
    }
  }

  String _chatTimestamp(Map<String, dynamic> message) {
    final raw = message['createdAt'] ??
        message['created_at'] ??
        message['timestamp'] ??
        message['sentAt'];
    if (raw == null) return '';
    DateTime? date;
    if (raw is num) {
      final value = raw.toInt();
      final milliseconds = value.abs() < 1000000000000 ? value * 1000 : value;
      date = DateTime.fromMillisecondsSinceEpoch(milliseconds, isUtc: true)
          .toLocal();
    } else {
      date = DateTime.tryParse(raw.toString())?.toLocal();
    }
    if (date == null) return '';
    String two(int value) => value.toString().padLeft(2, '0');
    return '${date.year}-${two(date.month)}-${two(date.day)} '
        '${two(date.hour)}:${two(date.minute)}:${two(date.second)}';
  }

  Future<void> _send() async {
    final text = _input.text.trim();
    if (text.isEmpty || _sending) return;
    setState(() => _sending = true);
    try {
      final id =
          Uri.encodeComponent((widget.conversation['id'] ?? '').toString());
      final response = await http
          .post(
              Uri.parse(
                  '${widget.apiBase}/messages/conversations/$id/messages'),
              headers: _headers,
              body: jsonEncode({'text': text}))
          .timeout(const Duration(seconds: 20));
      final data = jsonDecode(response.body) as Map<String, dynamic>;
      if (response.statusCode != 201 || data['ok'] != true)
        throw Exception(
            (data['message'] ?? data['error'] ?? 'تعذر إرسال الرسالة')
                .toString());
      final sent = data['message'] is Map
          ? Map<String, dynamic>.from(data['message'] as Map)
          : <String, dynamic>{
              'senderId': _currentUserId,
              'senderName': 'أنا',
              'text': text,
              'createdAt': DateTime.now().toUtc().toIso8601String(),
            };
      _input.clear();
      if (!mounted) return;
      setState(() {
        _messages.add(sent);
        _error = null;
      });
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (_scroll.hasClients) {
          _scroll.animateTo(
            _scroll.position.maxScrollExtent,
            duration: const Duration(milliseconds: 220),
            curve: Curves.easeOut,
          );
        }
      });
    } catch (e) {
      if (mounted)
        showCenteredNotification(
            context,
            SnackBar(
                content: Text(e.toString().replaceFirst('Exception: ', ''))));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final title = (widget.conversation['displayName'] ??
            widget.conversation['title'] ??
            'المحادثة')
        .toString();
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: const Color(0xFFF8F5EC),
        appBar: AppBar(
          backgroundColor: Colors.white,
          foregroundColor: HL.c(0xFF1E2233),
          elevation: 0.5,
          title: Text(title,
              style:
                  const TextStyle(fontSize: 16, fontWeight: FontWeight.w900)),
        ),
        body: Column(children: [
          Expanded(
              child: _loading
                  ? Center(
                      child: CircularProgressIndicator(color: HL.c(0xFFD9A93C)))
                  : ListView.builder(
                      controller: _scroll,
                      padding: const EdgeInsets.all(14),
                      itemCount: _messages.length + (_error == null ? 0 : 1),
                      itemBuilder: (context, index) {
                        if (_error != null && index == 0)
                          return Padding(
                              padding: const EdgeInsets.all(12),
                              child: Text(_error!,
                                  style: const TextStyle(
                                      color: Colors.redAccent)));
                        final message =
                            _messages[index - (_error == null ? 0 : 1)];
                        final messageIndex = index - (_error == null ? 0 : 1);
                        final mine = message['senderId'] == _currentUserId;
                        final timestamp = _chatTimestamp(message);
                        return Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            if (messageIndex > 0 && timestamp.isNotEmpty)
                              Padding(
                                padding:
                                    const EdgeInsets.symmetric(vertical: 8),
                                child: Center(
                                  child: Text(
                                    timestamp,
                                    textAlign: TextAlign.center,
                                    style: const TextStyle(
                                        color: Color(0xFF9A98AD),
                                        fontSize: 10,
                                        fontWeight: FontWeight.w400),
                                  ),
                                ),
                              ),
                            Align(
                              alignment: mine
                                  ? Alignment.centerLeft
                                  : Alignment.centerRight,
                              child: Container(
                                constraints: BoxConstraints(
                                    maxWidth:
                                        MediaQuery.of(context).size.width *
                                            .78),
                                margin: const EdgeInsets.symmetric(vertical: 4),
                                padding: const EdgeInsets.symmetric(
                                    horizontal: 13, vertical: 10),
                                decoration: BoxDecoration(
                                  color: mine ? HL.c(0xFFFFE8B1) : Colors.white,
                                  borderRadius: BorderRadius.circular(15),
                                  border: Border.all(color: HL.c(0xFFECE3D1)),
                                ),
                                child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      if (widget.conversation['kind'] ==
                                          'group')
                                        Text(
                                            (message['senderName'] ?? 'مستخدم')
                                                .toString(),
                                            style: TextStyle(
                                                color: HL.c(0xFFB0832E),
                                                fontSize: 10,
                                                fontWeight: FontWeight.w900)),
                                      Text((message['text'] ?? '').toString(),
                                          style: TextStyle(
                                              color: HL.c(0xFF1E2233),
                                              fontSize: 14,
                                              height: 1.5)),
                                    ]),
                              ),
                            ),
                          ],
                        );
                      },
                    )),
          SafeArea(
              top: false,
              child: Container(
                padding: const EdgeInsets.fromLTRB(10, 9, 10, 9),
                color: Colors.white,
                child: Row(children: [
                  Expanded(
                      child: TextField(
                    controller: _input,
                    minLines: 1,
                    maxLines: 4,
                    textDirection: TextDirection.rtl,
                    style: TextStyle(color: HL.c(0xFF1E2233), fontSize: 14),
                    decoration: InputDecoration(
                      hintText: 'اكتب رسالتك...',
                      filled: true,
                      fillColor: const Color(0xFFF7F5EF),
                      contentPadding: const EdgeInsets.symmetric(
                          horizontal: 14, vertical: 10),
                      border: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(22),
                          borderSide: BorderSide.none),
                    ),
                    onSubmitted: (_) => _send(),
                  )),
                  const SizedBox(width: 8),
                  IconButton(
                    onPressed: _sending ? null : _send,
                    icon: _sending
                        ? SizedBox(
                            width: 20,
                            height: 20,
                            child: CircularProgressIndicator(
                                strokeWidth: 2, color: HL.c(0xFFD9A93C)))
                        : Icon(Icons.send_rounded, color: HL.c(0xFFD9A93C)),
                  ),
                ]),
              )),
        ]),
      ),
    );
  }
}

class _HappyMySpacePage extends StatefulWidget {
  const _HappyMySpacePage();

  @override
  State<_HappyMySpacePage> createState() => _HappyMySpacePageState();
}

class _HappyMySpacePageState extends State<_HappyMySpacePage> {
  String _countryName = 'جارٍ تحديد الدولة...';

  @override
  void initState() {
    super.initState();
    _loadCountry();
  }

  Future<void> _loadCountry() async {
    try {
      final response = await http
          .get(Uri.https('ipwho.is', ''))
          .timeout(const Duration(seconds: 7));
      if (response.statusCode != 200) throw Exception('Country lookup failed');
      final data = jsonDecode(response.body);
      if (data is! Map<String, dynamic> || data['success'] == false) {
        throw Exception('Country lookup failed');
      }
      final country = (data['country'] ?? '').toString().trim();
      if (mounted && country.isNotEmpty) {
        setState(() => _countryName = country);
      }
    } catch (_) {
      if (mounted) setState(() => _countryName = 'دولتي');
    }
  }

  Widget _roomButton({
    required IconData icon,
    required String label,
    bool isCountry = false,
  }) {
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: HappyLiveApp.surface,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: const Color(0x665F4775)),
      ),
      child: ListTile(
        leading: Icon(icon, color: HappyLiveApp.gold),
        title: Text(label,
            style: const TextStyle(
              color: Colors.white,
              fontWeight: FontWeight.w800,
            )),
        trailing:
            const Icon(Icons.chevron_left_rounded, color: HappyLiveApp.muted),
        onTap: () {},
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: Colors.transparent,
        appBar: AppBar(
          backgroundColor: Colors.transparent,
          foregroundColor: Colors.white,
          elevation: 0,
          title: Text('غرفتي',
              style: TextStyle(
                color: HappyLiveApp.gold,
                fontWeight: FontWeight.w900,
              )),
        ),
        body: SafeArea(
          child: ListView(
            padding: const EdgeInsets.all(18),
            children: [
              _roomButton(icon: Icons.meeting_room_outlined, label: 'غرفتي'),
              _roomButton(icon: Icons.explore_outlined, label: 'استكشف'),
              _roomButton(
                icon: Icons.public_rounded,
                label: _countryName,
                isCountry: true,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _HappyEmptyState extends StatelessWidget {
  const _HappyEmptyState(
      {required this.icon, required this.title, required this.message});
  final IconData icon;
  final String title, message;
  @override
  Widget build(BuildContext context) => Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(20, 25, 20, 25),
      decoration: BoxDecoration(
          color: HappyLiveApp.surface,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: HL.c(0xFF30263A))),
      child: Column(children: [
        Icon(icon, color: HappyLiveApp.purple, size: 34),
        const SizedBox(height: 10),
        Text(title,
            style: const TextStyle(
                color: Colors.white,
                fontWeight: FontWeight.w800,
                fontSize: 13)),
        const SizedBox(height: 6),
        Text(message,
            textAlign: TextAlign.center,
            style: const TextStyle(
                color: HappyLiveApp.muted, fontSize: 11, height: 1.7))
      ]));
}

class _HappyPlaceholderTab extends StatelessWidget {
  const _HappyPlaceholderTab(
      {required this.title,
      required this.subtitle,
      required this.icon,
      this.onSoon});
  final String title, subtitle;
  final IconData icon;
  final ValueChanged<String>? onSoon;

  @override
  Widget build(BuildContext context) {
    // The messages tab follows the same light palette as the home page.
    if (title == 'الرسائل') {
      return Container(
        width: double.infinity,
        height: double.infinity,
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [
              Color(0xFFF6F8FC),
              Color(0xFFEFF4FA),
              Color(0xFFEAF1F8),
            ],
            stops: [0.0, 0.45, 1.0],
          ),
        ),
        child: ListView(
          padding: const EdgeInsets.fromLTRB(18, 18, 18, 28),
          children: [
            Text(
              'الرسائل',
              style: TextStyle(
                color: HL.c(0xFF1E2233),
                fontSize: 25,
                fontWeight: FontWeight.w900,
              ),
            ),
            const SizedBox(height: 5),
            const Text(
              'محادثاتك الخاصة في مكان واحد',
              style: TextStyle(color: Color(0xFF9A98AD), fontSize: 12),
            ),
            const SizedBox(height: 16),
            TextField(
              textDirection: TextDirection.rtl,
              textInputAction: TextInputAction.search,
              style: TextStyle(
                color: HL.c(0xFF1E2233),
                fontSize: 14,
                fontWeight: FontWeight.w600,
              ),
              decoration: InputDecoration(
                hintText: 'ابحث عن أصدقاء أو مجموعات الدردشة',
                hintStyle: const TextStyle(
                  color: Color(0xFF777789),
                  fontSize: 13,
                  fontWeight: FontWeight.w500,
                ),
                prefixIcon: const Icon(
                  Icons.search_rounded,
                  color: Color(0xFF9A98AD),
                  size: 22,
                ),
                filled: true,
                fillColor: Colors.white,
                contentPadding: const EdgeInsets.symmetric(
                  horizontal: 16,
                  vertical: 15,
                ),
                enabledBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(17),
                  borderSide: const BorderSide(color: Color(0xFFE4E4EC)),
                ),
                focusedBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(17),
                  borderSide: BorderSide(
                    color: HL.c(0xFFD9A93C),
                    width: 1.3,
                  ),
                ),
              ),
            ),
            const SizedBox(height: 22),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.fromLTRB(20, 28, 20, 28),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(18),
                border: Border.all(color: const Color(0xFFE4E4EC)),
                boxShadow: [
                  BoxShadow(
                    color: HL.c(0x0D1E2233),
                    blurRadius: 14,
                    offset: Offset(0, 5),
                  ),
                ],
              ),
              child: Column(
                children: [
                  Container(
                    width: 62,
                    height: 62,
                    decoration: BoxDecoration(
                      color: const Color(0xFFFAF6EA),
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: Icon(
                      Icons.forum_outlined,
                      color: HL.c(0xFFD9A93C),
                      size: 31,
                    ),
                  ),
                  const SizedBox(height: 14),
                  Text(
                    'لا توجد محادثات بعد',
                    style: TextStyle(
                      color: HL.c(0xFF1E2233),
                      fontSize: 15,
                      fontWeight: FontWeight.w900,
                    ),
                  ),
                  const SizedBox(height: 7),
                  const Text(
                    'ستظهر محادثاتك هنا عند تفعيل نظام الرسائل الخاصة.',
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      color: Color(0xFF9A98AD),
                      fontSize: 12,
                      height: 1.7,
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      );
    }

    return PurpleTechBackground(
      child: SizedBox.expand(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(18, 18, 18, 28),
          children: [
            Text(title,
                style: const TextStyle(
                    color: Colors.white,
                    fontSize: 25,
                    fontWeight: FontWeight.w900)),
            const SizedBox(height: 5),
            Text(subtitle,
                style:
                    const TextStyle(color: HappyLiveApp.muted, fontSize: 12)),
            const SizedBox(height: 22),
            _HappyEmptyState(
              icon: icon,
              title: 'هذه المساحة قيد التجهيز',
              message: 'نعمل على تجهيز هذه المساحة لتكون جاهزة للاستخدام.',
            ),
            if (onSoon != null) ...[
              const SizedBox(height: 15),
              OutlinedButton(
                onPressed: () => onSoon!(title),
                child: const Text('معرفة المزيد'),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class _BrandHeader extends StatelessWidget {
  const _BrandHeader();

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        Container(
          width: 88,
          height: 88,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(27),
            gradient: LinearGradient(
              begin: Alignment.topRight,
              end: Alignment.bottomLeft,
              colors: [Color(0xFFFFF9EC), HL.c(0xFFFFF2D3)],
            ),
            border: Border.all(color: HL.c(0xFFD9A93C), width: 1.2),
            boxShadow: [
              BoxShadow(
                  color: HL.c(0x22D9A93C), blurRadius: 24, spreadRadius: 1),
            ],
          ),
          child: Center(
            child: Image.asset(
              'assets/images/app_icon2.png.PNG',
              width: 88,
              height: 88,
              fit: BoxFit.contain,
              errorBuilder: (_, __, ___) => Icon(
                Icons.image_not_supported_outlined,
                color: HappyLiveApp.gold,
                size: 42,
              ),
            ),
          ),
        ),
        const SizedBox(height: 15),
        Text(
          'HAPPY LIVE',
          style: TextStyle(
            color: HappyLiveApp.gold,
            fontSize: 21,
            fontWeight: FontWeight.w900,
            letterSpacing: 2.2,
          ),
        ),
        const SizedBox(height: 5),
        const Text(
          'عالمك الاجتماعي في مكان واحد',
          style: TextStyle(color: HappyLiveApp.muted, fontSize: 12),
        ),
      ],
    );
  }
}

class _FieldLabel extends StatelessWidget {
  const _FieldLabel(this.label);
  final String label;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 9),
        child: Text(label,
            style: TextStyle(
                color: HL.c(0xFF30364A),
                fontSize: 13,
                fontWeight: FontWeight.w700)),
      );
}

class _GoogleMark extends StatelessWidget {
  const _GoogleMark();

  @override
  Widget build(BuildContext context) => const Text(
        'G',
        style: TextStyle(
            color: Color(0xFF4285F4),
            fontSize: 21,
            fontWeight: FontWeight.w900),
      );
}

class _GlowOrb extends StatelessWidget {
  const _GlowOrb({required this.color, required this.size});
  final Color color;
  final double size;

  @override
  Widget build(BuildContext context) => IgnorePointer(
        child: Container(
          width: size,
          height: size,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            boxShadow: [
              BoxShadow(color: color, blurRadius: 100, spreadRadius: 30)
            ],
          ),
        ),
      );
}

class LegalDocumentPage extends StatelessWidget {
  const LegalDocumentPage({super.key, required this.type});

  final String type;

  bool get isPrivacy => type == 'privacy';

  static const _terms = <(String, String)>[
    (
      '1. الأهلية والعمر',
      'خدمة Happy Live مخصصة للأشخاص الذين تبلغ أعمارهم 18 سنة أو أكثر. بإنشاء الحساب، تقر وتؤكد أنك بلغت هذا العمر، وتتعهد بتقديم معلومات صحيحة. لا يسمح للقاصرين بإنشاء حساب أو استخدام الخدمة.'
    ),
    (
      '2. الحساب وأمانه',
      'أنت مسؤول عن سرية بيانات الدخول وعن جميع الأنشطة التي تتم عبر حسابك. يجب عدم مشاركة كلمة المرور أو رموز التحقق، وإبلاغ فريق الدعم عند الاشتباه في استخدام غير مصرح به. يحق لنا طلب التحقق من المعلومات أو تعليق الحساب عند وجود مؤشرات معقولة على إساءة الاستخدام.'
    ),
    (
      '3. السلوك والمحتوى',
      'تتعهد بعدم نشر أو إرسال محتوى غير قانوني أو تهديدي أو تشهيري أو مضلل أو ينتهك حقوق الآخرين، أو يتضمن استغلالًا أو تحرشًا أو كراهية أو احتيالًا أو انتهاكًا للخصوصية أو حقوق الملكية الفكرية. كما يمنع انتحال الشخصيات أو استخدام الخدمة للإزعاج أو الإضرار بالآخرين.'
    ),
    (
      '4. المحتوى الذي تنشره',
      'تحتفظ بملكية المحتوى الذي تنشئه، وتمنح Happy Live ترخيصًا محدودًا وغير حصري لاستضافته وعرضه ومعالجته بالقدر اللازم لتشغيل الخدمة وتقديم ميزاتها. أنت مسؤول عن امتلاك الحقوق والأذونات اللازمة لأي محتوى تنشره.'
    ),
    (
      '5. الإشراف والإبلاغ',
      'يمكنك الإبلاغ عن المحتوى أو الحسابات المخالفة. ويجوز لنا مراجعة البلاغات واتخاذ إجراءات مناسبة، مثل إزالة المحتوى أو تقييد بعض الميزات أو تعليق الحساب أو إغلاقه، مع مراعاة الأنظمة المعمول بها. لا نضمن اكتشاف كل مخالفة أو منعها فورًا.'
    ),
    (
      '6. الاستخدامات المحظورة',
      'يمنع استخدام الخدمة لنشر البرمجيات الضارة أو الاحتيال أو التهديد أو المضايقة أو جمع بيانات الآخرين دون إذن أو محاولة اختراق الخدمة أو تعطيلها أو التحايل على أنظمتها أو بيع الحسابات أو إساءة استخدام ميزات البث والتواصل.'
    ),
    (
      '7. توفر الخدمة والتعديلات',
      'قد تتغير الميزات أو تتوقف مؤقتًا لأسباب تقنية أو أمنية أو تشغيلية. ونسعى إلى تحسين الخدمة، لكننا لا نضمن عملها دون انقطاع أو خلوها من الأخطاء. قد نحدّث هذه الشروط عند تطوير الخدمة أو عند الحاجة النظامية.'
    ),
    (
      '8. الإيقاف وإنهاء الحساب',
      'يجوز تقييد الحساب أو تعليقه أو إنهاؤه عند مخالفة هذه الشروط أو الإضرار بالمستخدمين أو بالخدمة أو عند وجود التزام نظامي. ويمكنك التوقف عن استخدام الخدمة وطلب حذف حسابك عبر قنوات الدعم المتاحة عند إطلاقها.'
    ),
    (
      '9. حدود المسؤولية',
      'إلى الحد الذي تسمح به الأنظمة، لا تتحمل Happy Live مسؤولية الأضرار الناتجة عن تصرفات المستخدمين أو المحتوى الذي ينشرونه أو انقطاع خارج عن السيطرة المعقولة. ولا يحد ذلك من أي حقوق أو مسؤوليات لا يجوز استبعادها بموجب النظام.'
    ),
    (
      '10. القانون والتواصل',
      'تخضع هذه الشروط للأنظمة المعمول بها في المملكة العربية السعودية، وتختص الجهات القضائية المختصة بالنظر في النزاعات وفقًا لتلك الأنظمة. عند إطلاق قنوات الدعم الرسمية، سيتم نشر بيانات التواصل داخل التطبيق أو على موقعه.'
    ),
  ];

  static const _privacy = <(String, String)>[
    (
      '1. نطاق السياسة',
      'توضح هذه السياسة كيفية تعامل Happy Live مع المعلومات عند إنشاء الحساب واستخدام ميزات التطبيق. قد تتغير التفاصيل مع إضافة ميزات جديدة أو ربط مزودي خدمات، وسنحدّث هذه الصفحة عند حدوث تغييرات جوهرية.'
    ),
    (
      '2. المعلومات التي قد نجمعها',
      'قد تشمل المعلومات التي تقدمها مباشرة: الاسم والبريد الإلكتروني وتاريخ الميلاد وصورة الملف الشخصي والنبذة والبلد ومعلومات الحساب. وقد تشمل المعلومات التي تنشأ أثناء الاستخدام: المنشورات والتعليقات والرسائل والبلاغات والتفاعلات وسجلات الأمان والدعم.'
    ),
    (
      '3. معلومات تقنية',
      'قد تُعالج معلومات تقنية لازمة لتشغيل الخدمة وحمايتها، مثل نوع الجهاز والمتصفح وعنوان الشبكة وسجلات الأعطال ووقت الدخول ومعلومات الأداء. ويقتصر ذلك على ما يلزم للأغراض الموضحة في هذه السياسة وبما تسمح به الأنظمة.'
    ),
    (
      '4. كيف نستخدم المعلومات',
      'نستخدم المعلومات لإنشاء الحساب وإدارته، وتشغيل ميزات التواصل والمحتوى، وتخصيص التجربة، وتقديم الدعم، والتحقق من الأمان، واكتشاف الاحتيال والإساءة، وتحسين الأداء، والامتثال للمتطلبات النظامية.'
    ),
    (
      '5. ما يراه الآخرون',
      'قد تكون بعض معلومات الملف الشخصي والمنشورات والتعليقات والتفاعلات مرئية للمستخدمين الآخرين بحسب إعدادات وميزات التطبيق. الرسائل الخاصة مخصصة لأطراف المحادثة، لكن لا ينبغي اعتبار أي وسيلة اتصال رقمية ضمانًا مطلقًا للسرية؛ فقد نحتاج إلى معالجة بيانات محدودة لأسباب أمنية أو نظامية.'
    ),
    (
      '6. مشاركة المعلومات',
      'لا نبيع المعلومات الشخصية. وقد تتم مشاركة الحد الأدنى اللازم مع مزودي الاستضافة والتشغيل والتخزين والأمان أو مزودي الخدمات الذين يساعدون في تشغيل Happy Live، أو مع الجهات المختصة عندما يوجب النظام ذلك، أو لحماية حقوق وسلامة المستخدمين والخدمة.'
    ),
    (
      '7. التخزين والحماية',
      'نتخذ تدابير إدارية وتقنية معقولة لحماية المعلومات من الوصول أو الاستخدام أو التغيير غير المصرح به. لا توجد وسيلة نقل أو تخزين آمنة بصورة مطلقة، لذلك لا يمكن ضمان الأمان الكامل. تختلف مدة الاحتفاظ بحسب نوع البيانات والغرض منها والمتطلبات النظامية.'
    ),
    (
      '8. ملفات تعريف الارتباط والتقنيات المشابهة',
      'قد يستخدم إصدار الويب التخزين المحلي أو تقنيات مشابهة لحفظ تفضيلات أساسية وحالة الاستخدام وتحسين الأداء. يمكنك إدارة بيانات الموقع من إعدادات المتصفح، وقد يؤثر حذفها في بعض الوظائف.'
    ),
    (
      '9. حقوقك وطلباتك',
      'يمكنك طلب الوصول إلى معلوماتك أو تصحيحها أو تحديثها أو حذف حسابك، أو تقديم اعتراض أو شكوى، وفق الحقوق والإجراءات التي تقررها الأنظمة المعمول بها. سنوفر قناة تواصل مخصصة لهذه الطلبات عند إطلاق الخدمة رسميًا.'
    ),
    (
      '10. خصوصية من هم دون 18 عامًا',
      'Happy Live غير موجه للقاصرين ولا يسمح باستخدامه لمن هم دون 18 عامًا. إذا علمنا أن حسابًا يعود إلى شخص دون هذا العمر، فقد نتخذ إجراءات لتعطيله وحذف المعلومات المرتبطة به وفق المتطلبات النظامية.'
    ),
    (
      '11. التغييرات والتواصل',
      'قد نحدّث سياسة الخصوصية عند تغير طريقة عمل التطبيق أو المتطلبات النظامية. سنعرض تاريخ آخر تحديث وننبه المستخدمين إلى التغييرات الجوهرية عبر التطبيق متى كان ذلك مناسبًا.'
    ),
  ];

  @override
  Widget build(BuildContext context) {
    final sections = isPrivacy ? _privacy : _terms;
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: Colors.transparent,
        appBar: AppBar(
          backgroundColor: HappyLiveApp.background,
          foregroundColor: HappyLiveApp.gold,
          title: Text(isPrivacy ? 'سياسة الخصوصية' : 'الشروط والأحكام'),
          centerTitle: true,
        ),
        body: SafeArea(
          child: ListView(
            padding: const EdgeInsets.fromLTRB(22, 12, 22, 32),
            children: [
              Container(
                padding: const EdgeInsets.all(18),
                decoration: BoxDecoration(
                  color: HappyLiveApp.surface,
                  borderRadius: BorderRadius.circular(18),
                  border: Border.all(color: const Color(0x66513E65)),
                ),
                child: Column(
                  children: [
                    Icon(Icons.verified_user_outlined,
                        color: HappyLiveApp.gold, size: 30),
                    const SizedBox(height: 10),
                    Text(
                      isPrivacy
                          ? 'خصوصيتك مهمة لنا'
                          : 'مرحبًا بك في Happy Live',
                      style: TextStyle(
                          color: HappyLiveApp.gold,
                          fontSize: 19,
                          fontWeight: FontWeight.w900),
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 7),
                    Text(
                      isPrivacy
                          ? 'اقرأ كيف نتعامل مع معلوماتك عند استخدام التطبيق.'
                          : 'باستخدامك للتطبيق، فإنك توافق على الالتزام بهذه الشروط.',
                      style: const TextStyle(
                          color: HappyLiveApp.muted, fontSize: 13, height: 1.6),
                      textAlign: TextAlign.center,
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 18),
              ...sections.map((section) => Padding(
                    padding: const EdgeInsets.only(bottom: 18),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(section.$1,
                            style: TextStyle(
                                color: HappyLiveApp.gold,
                                fontSize: 16,
                                fontWeight: FontWeight.w800)),
                        const SizedBox(height: 7),
                        Text(section.$2,
                            style: const TextStyle(
                                color: Color(0xFFE2DCE8),
                                fontSize: 14,
                                height: 1.85)),
                      ],
                    ),
                  )),
              const SizedBox(height: 8),
              const Text(
                'هذه صياغة أولية عامة، ويجب مراجعتها قانونيًا قبل الإطلاق الرسمي، خصوصًا بعد تحديد مزودي الخدمة وآليات جمع البيانات الفعلية.',
                style: TextStyle(
                    color: HappyLiveApp.muted, fontSize: 12, height: 1.7),
                textAlign: TextAlign.center,
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Keeps the calling-code field to a '+' prefix and at most three digits.
class PhoneCodeInputFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final digits = newValue.text.replaceAll(RegExp(r'[^0-9]'), '');
    final limitedDigits = digits.length > 3 ? digits.substring(0, 3) : digits;
    if (limitedDigits.isEmpty) {
      return const TextEditingValue(
        text: '',
        selection: TextSelection.collapsed(offset: 0),
      );
    }
    final formatted = '+$limitedDigits';
    return TextEditingValue(
      text: formatted,
      selection: TextSelection.collapsed(offset: formatted.length),
    );
  }
}

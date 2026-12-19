import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';

import '../account_switch/switch_accounts_page.dart';
import '../advanced_login/account_links_section.dart';
import '../theme/app_themes.dart';

/// App Go 1.1.8 base settings surface, rebuilt for the web track with the
/// source's screens, row order and icons: settings list (account settings,
/// clear cache, about, privacy, delete account, log out), account settings
/// (identity + preferences), appearance (system/light/dark), language,
/// notification settings (App/Mail switches), notifications inbox, about,
/// legal pages, delete account, support/feedback and change password.
/// Every row is wired: navigation, local persistence, or the Worker API
/// (backend/worker/src/appgo_api.ts, migration 0075).

abstract final class AppGoRoutes {
  static const String splash = '/';
  static const String login = '/login_page';
  static const String banned = '/account_banned';
  static const String firstInfo = '/first_info';
  static const String emailLogin = '/email_login';
  static const String emailRegister = '/email_register';
  static const String emailVerify = '/email_verify';
  static const String emailForgot = '/email_forgot';
  static const String emailReset = '/email_reset';
  static const String legalTerms = '/legal_terms';
  static const String legalPrivacy = '/legal_privacy';
  static const String layout = '/layout_page';
  static const String searchScreen = '/search_screen';
  static const String refreshScreen = '/refresh_screen';
  static const String settingsScreen = '/settings_screen';
  static const String languageScreen = '/language_screen';
  static const String appearance = '/appearance';
  static const String kitLibrary = '/kit-library';
  static const String notificationSettings = '/notification_settings';
  static const String notificationScreen = '/notification_screen';
  static const String privacy = '/privacy_policy_screen';
  static const String accountSettingPage = '/account_setting_screen';
  static const String deleteAccountPage = '/delete_account_screen';
  static const String aboutUsPage = '/about_us_page';
  static const String welcome = '/welcome';
}

const String appGoApiBase = String.fromEnvironment(
  'HAPPY_LIVE_API_BASE',
  defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
);

/// Language + appearance choices, persisted locally and synced to the
/// account preferences endpoint when a token is available. [HappyLiveApp]
/// listens to these notifiers and repaints locale/direction/theme mode.
abstract final class AppGoPrefs {
  static const String _languageKey = 'appgo_language';
  static const String _themeKey = 'appgo_theme_choice';
  static final ValueNotifier<String> language = ValueNotifier<String>('ar');
  static final ValueNotifier<String> themeChoice =
      ValueNotifier<String>('system');

  static bool get isArabic => language.value == 'ar';
  static TextDirection get direction =>
      isArabic ? TextDirection.rtl : TextDirection.ltr;
  static ThemeMode get themeMode {
    switch (themeChoice.value) {
      case 'light':
        return ThemeMode.light;
      case 'dark':
        return ThemeMode.dark;
      default:
        return ThemeMode.system;
    }
  }

  static Future<void> load() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final savedLanguage = prefs.getString(_languageKey);
      if (savedLanguage != null && savedLanguage.isNotEmpty) {
        language.value = savedLanguage;
      }
      final savedTheme = prefs.getString(_themeKey);
      if (savedTheme == 'light' || savedTheme == 'dark') {
        themeChoice.value = savedTheme!;
      }
    } catch (_) {
      // Defaults (Arabic, follow device) stay.
    }
  }

  static Future<void> setLanguage(String code, {String accessToken = ''}) async {
    language.value = code;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_languageKey, code);
    await sync(accessToken);
  }

  static Future<void> setThemeChoice(String choice,
      {String accessToken = ''}) async {
    themeChoice.value = choice;
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_themeKey, choice);
    await sync(accessToken);
  }

  /// Pushes language/theme/notification switches to the account. Best
  /// effort: local values already applied if the server is unreachable.
  static Future<void> sync(String accessToken) async {
    if (accessToken.isEmpty) return;
    try {
      final prefs = await SharedPreferences.getInstance();
      bool flag(String key, bool fallback) => prefs.getBool(key) ?? fallback;
      await http
          .put(
            Uri.parse('$appGoApiBase/me/preferences'),
            headers: {
              'Authorization': 'Bearer $accessToken',
              'Content-Type': 'application/json',
            },
            body: jsonEncode({
              'language': language.value,
              'theme': themeChoice.value,
              'notif_messages_app': flag('appgo_notif_messages_app', true),
              'notif_messages_email': flag('appgo_notif_messages_email', false),
              'notif_gifts_app': flag('appgo_notif_gifts_app', true),
              'notif_gifts_email': flag('appgo_notif_gifts_email', false),
              'notif_follows_app': flag('appgo_notif_follows_app', true),
              'notif_follows_email': flag('appgo_notif_follows_email', false),
              'notif_system_app': flag('appgo_notif_system_app', true),
              'notif_system_email': flag('appgo_notif_system_email', false),
            }),
          )
          .timeout(const Duration(seconds: 10));
    } catch (_) {
      // Local choice stands; next change retries the sync.
    }
  }
}

abstract final class AppGoApi {
  static Map<String, String> _headers(String token) => {
        if (token.isNotEmpty) 'Authorization': 'Bearer $token',
        'Content-Type': 'application/json',
      };

  static Future<Map<String, dynamic>?> get(String path,
      {String token = ''}) async {
    try {
      final response = await http
          .get(Uri.parse('$appGoApiBase$path'), headers: _headers(token))
          .timeout(const Duration(seconds: 15));
      final decoded = jsonDecode(response.body);
      if (decoded is Map) return Map<String, dynamic>.from(decoded);
    } catch (_) {}
    return null;
  }

  static Future<Map<String, dynamic>?> send(String method, String path,
      {String token = '', Map<String, dynamic>? body}) async {
    try {
      final uri = Uri.parse('$appGoApiBase$path');
      final encoded = jsonEncode(body ?? const <String, dynamic>{});
      final response = method == 'PUT'
          ? await http
              .put(uri, headers: _headers(token), body: encoded)
              .timeout(const Duration(seconds: 15))
          : await http
              .post(uri, headers: _headers(token), body: encoded)
              .timeout(const Duration(seconds: 15));
      final decoded = jsonDecode(response.body);
      if (decoded is Map) {
        final map = Map<String, dynamic>.from(decoded);
        map['_status'] = response.statusCode;
        return map;
      }
    } catch (_) {}
    return null;
  }
}

// App Go palette via HL getters so the dark palette applies too
// (light: #F6F8FC page, #FFFFFF card, #DCE5F0 border, #047857 primary).
Color get _pageBg => HL.background;
Color get _cardBg => HL.card;
Color get _cardBorder => HL.border;
Color get _gold => HL.primary;
const Color _danger = Color(0xFFE53E4D);

void appGoToast(BuildContext context, String message) {
  ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(content: Text(message), behavior: SnackBarBehavior.floating),
  );
}

Future<bool> appGoConfirm(BuildContext context,
    {required String title, required String body, bool danger = false}) async {
  final result = await showDialog<bool>(
    context: context,
    builder: (dialogContext) => Directionality(
      textDirection: AppGoPrefs.direction,
      child: AlertDialog(
        backgroundColor: _cardBg,
        title: Text(title, style: TextStyle(color: HL.text)),
        content: Text(body, style: TextStyle(color: HL.textSecondary)),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('إلغاء'),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: Text('تأكيد',
                style: TextStyle(color: danger ? _danger : _gold)),
          ),
        ],
      ),
    ),
  );
  return result ?? false;
}

class AppGoScaffold extends StatelessWidget {
  const AppGoScaffold({
    super.key,
    required this.title,
    required this.body,
    this.bottomNavigationBar,
    this.actions,
  });

  final String title;
  final Widget body;
  final Widget? bottomNavigationBar;
  final List<Widget>? actions;

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: AppGoPrefs.direction,
      child: Scaffold(
        backgroundColor: _pageBg,
        appBar: AppBar(
          backgroundColor: _pageBg,
          foregroundColor: HL.text,
          elevation: 0,
          title: Text(title, style: const TextStyle(fontWeight: FontWeight.w900)),
          actions: actions,
        ),
        body: SafeArea(child: body),
        bottomNavigationBar: bottomNavigationBar,
      ),
    );
  }
}

/// One settings row (the source's SettingSingleItem / AppListRow).
class AppGoRow extends StatelessWidget {
  const AppGoRow({
    super.key,
    required this.icon,
    required this.title,
    this.subtitle,
    this.value,
    this.trailing,
    this.danger = false,
    this.chevron = true,
    this.onTap,
  });

  final IconData icon;
  final String title;
  final String? subtitle;
  final String? value;
  final Widget? trailing;
  final bool danger;
  final bool chevron;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final color = danger ? _danger : HL.text;
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        child: Row(
          children: [
            Icon(icon, color: danger ? _danger : _gold, size: 24),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title,
                      style: TextStyle(
                          color: color,
                          fontSize: 16,
                          fontWeight: FontWeight.w700)),
                  if (subtitle != null)
                    Text(subtitle!,
                        style: TextStyle(
                            color: HL.textSecondary, fontSize: 12.5)),
                ],
              ),
            ),
            if (value != null)
              Text(value!,
                  style: TextStyle(color: HL.textSecondary, fontSize: 13)),
            if (trailing != null) trailing!,
            if (chevron && onTap != null)
              Icon(
                AppGoPrefs.isArabic
                    ? Icons.chevron_left
                    : Icons.chevron_right,
                color: HL.faint,
                size: 24,
              ),
          ],
        ),
      ),
    );
  }
}

class AppGoSection extends StatelessWidget {
  const AppGoSection({super.key, this.title, required this.children});

  final String? title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final rows = <Widget>[];
    for (var i = 0; i < children.length; i++) {
      if (i > 0) {
        rows.add(Divider(
            height: 1, indent: 54, endIndent: 16, color: _cardBorder));
      }
      rows.add(children[i]);
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (title != null)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
            child: Text(title!,
                style: TextStyle(
                    color: HL.textSecondary,
                    fontSize: 13,
                    fontWeight: FontWeight.w800)),
          ),
        Container(
          margin: const EdgeInsets.symmetric(horizontal: 14),
          decoration: BoxDecoration(
            color: _cardBg,
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: _cardBorder),
          ),
          clipBehavior: Clip.antiAlias,
          child: Column(children: rows),
        ),
      ],
    );
  }
}

void _push(BuildContext context, Widget page) {
  Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => page));
}

/// The source settings screen: account settings, clear cache, about,
/// privacy, then delete account and log out closing the list.
class AppGoSettingsPage extends StatefulWidget {
  const AppGoSettingsPage({
    super.key,
    required this.accessToken,
    required this.onLogout,
    this.onEdit,
    this.onBlocked,
    this.onDecoration,
  });

  final String accessToken;
  final VoidCallback onLogout;
  final VoidCallback? onEdit;
  final VoidCallback? onBlocked;
  final VoidCallback? onDecoration;

  @override
  State<AppGoSettingsPage> createState() => _AppGoSettingsPageState();
}

class _AppGoSettingsPageState extends State<AppGoSettingsPage> {
  int _unread = 0;
  String _cacheSize = '';

  @override
  void initState() {
    super.initState();
    _loadMeta();
  }

  Future<void> _loadMeta() async {
    final data =
        await AppGoApi.get('/me/notifications', token: widget.accessToken);
    final prefs = await SharedPreferences.getInstance();
    var bytes = 0;
    for (final key in prefs.getKeys()) {
      final value = prefs.get(key);
      bytes += key.length + (value?.toString().length ?? 0);
    }
    if (!mounted) return;
    setState(() {
      _unread = (data?['unread'] as num?)?.toInt() ?? 0;
      _cacheSize = bytes < 1024
          ? '$bytes B'
          : '${(bytes / 1024).toStringAsFixed(1)} KB';
    });
  }

  Future<void> _clearCache() async {
    final confirmed = await appGoConfirm(context,
        title: 'مسح ذاكرة التخزين المؤقت',
        body: 'سيتم حذف البيانات المؤقتة والصور المخزنة على هذا الجهاز. '
            'لن يتم تسجيل خروجك.');
    if (!confirmed) return;
    PaintingBinding.instance.imageCache.clear();
    PaintingBinding.instance.imageCache.clearLiveImages();
    final prefs = await SharedPreferences.getInstance();
    const keep = {
      'appgo_language',
      'appgo_theme_choice',
      'happy_app_theme_id',
    };
    for (final key in prefs.getKeys().toList()) {
      if (keep.contains(key) || key.startsWith('appgo_notif_')) continue;
      if (key.contains('cache') || key.contains('snapshot')) {
        await prefs.remove(key);
      }
    }
    if (!mounted) return;
    appGoToast(context, 'تم مسح ذاكرة التخزين المؤقت');
    _loadMeta();
  }

  Future<void> _logout() async {
    final confirmed = await appGoConfirm(context,
        title: 'تسجيل الخروج',
        body: 'هل تريد تسجيل الخروج من حسابك؟',
        danger: true);
    if (confirmed) widget.onLogout();
  }

  @override
  Widget build(BuildContext context) {
    final token = widget.accessToken;
    return AppGoScaffold(
      title: 'الإعدادات',
      body: ListView(
        padding: const EdgeInsets.only(bottom: 24),
        children: [
          const SizedBox(height: 14),
          AppGoSection(children: [
            AppGoRow(
              icon: Icons.swap_horiz_rounded,
              title: 'تبديل الحساب',
              onTap: () => _push(
                  context,
                  SwitchAccountsPage(
                      apiBase: appGoApiBase, accessToken: token)),
            ),
            AppGoRow(
              icon: Icons.manage_accounts_outlined,
              title: 'إعدادات الحساب',
              subtitle: 'الحساب والمظهر واللغة والإشعارات',
              onTap: () =>
                  _push(context, AppGoAccountSettingsPage(accessToken: token)),
            ),
            if (widget.onEdit != null)
              AppGoRow(
                icon: Icons.person_outline_rounded,
                title: 'تعديل الملف الشخصي',
                onTap: widget.onEdit,
              ),
            AppGoRow(
              icon: Icons.notifications_none_rounded,
              title: 'الإشعارات',
              trailing: _unread > 0
                  ? Container(
                      padding: const EdgeInsets.symmetric(
                          horizontal: 8, vertical: 2),
                      decoration: BoxDecoration(
                        color: _danger,
                        borderRadius: BorderRadius.circular(20),
                      ),
                      child: Text('$_unread',
                          style: const TextStyle(
                              color: Colors.white, fontSize: 12)),
                    )
                  : null,
              onTap: () async {
                _push(context, AppGoNotificationsPage(accessToken: token));
              },
            ),
            if (widget.onBlocked != null)
              AppGoRow(
                icon: Icons.block_rounded,
                title: 'المحظورون',
                onTap: widget.onBlocked,
              ),
            if (widget.onDecoration != null)
              AppGoRow(
                icon: Icons.auto_awesome_outlined,
                title: 'الزخرفة',
                subtitle: 'إطارات وشارات ومقتنيات المتجر',
                onTap: widget.onDecoration,
              ),
            AppGoRow(
              icon: Icons.support_agent_rounded,
              title: 'خدمة العملاء',
              onTap: () => _push(
                  context, AppGoSupportPage(accessToken: token, kind: 'support')),
            ),
            AppGoRow(
              icon: Icons.rate_review_outlined,
              title: 'الملاحظات',
              onTap: () => _push(context,
                  AppGoSupportPage(accessToken: token, kind: 'feedback')),
            ),
            AppGoRow(
              icon: Icons.cleaning_services_outlined,
              title: 'مسح ذاكرة التخزين المؤقت',
              value: _cacheSize,
              onTap: _clearCache,
            ),
            AppGoRow(
              icon: Icons.info_outline_rounded,
              title: 'من نحن',
              onTap: () => _push(context, const AppGoAboutPage()),
            ),
            AppGoRow(
              icon: Icons.privacy_tip_outlined,
              title: 'سياسة الخصوصية',
              onTap: () => _push(
                  context,
                  const AppGoLegalPage(
                      slug: 'privacy', title: 'سياسة الخصوصية')),
            ),
            AppGoRow(
              icon: Icons.description_outlined,
              title: 'الشروط والأحكام',
              onTap: () => _push(
                  context,
                  const AppGoLegalPage(
                      slug: 'terms', title: 'الشروط والأحكام')),
            ),
          ]),
          const SizedBox(height: 18),
          AppGoSection(children: [
            AppGoRow(
              icon: Icons.delete_outline_rounded,
              title: 'حذف الحساب',
              danger: true,
              onTap: () => _push(
                  context,
                  AppGoDeleteAccountPage(
                      accessToken: token, onLogout: widget.onLogout)),
            ),
            AppGoRow(
              icon: Icons.logout_rounded,
              title: 'تسجيل الخروج',
              danger: true,
              chevron: false,
              onTap: _logout,
            ),
          ]),
        ],
      ),
    );
  }
}

String appGoThemeLabel(String choice) {
  switch (choice) {
    case 'light':
      return 'فاتح';
    case 'dark':
      return 'داكن';
    default:
      return 'حسب الجهاز';
  }
}

String appGoLanguageLabel(String code) =>
    code == 'en' ? 'English' : (code == 'ar' ? 'العربية' : code);

/// Account settings: identity from the server, sign-in rows, preferences.
class AppGoAccountSettingsPage extends StatefulWidget {
  const AppGoAccountSettingsPage({super.key, required this.accessToken});
  final String accessToken;

  @override
  State<AppGoAccountSettingsPage> createState() =>
      _AppGoAccountSettingsPageState();
}

class _AppGoAccountSettingsPageState extends State<AppGoAccountSettingsPage> {
  Map<String, dynamic>? _user;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final data = await AppGoApi.get('/auth/me', token: widget.accessToken);
    if (!mounted) return;
    setState(() {
      _loading = false;
      final user = data?['user'];
      _user = user is Map ? Map<String, dynamic>.from(user) : null;
    });
  }

  String _masked(String value) {
    if (value.length <= 4) return value;
    return '${value.substring(0, 2)}•••${value.substring(value.length - 2)}';
  }

  @override
  Widget build(BuildContext context) {
    final token = widget.accessToken;
    final email = (_user?['email'] ?? '').toString();
    final name = (_user?['name'] ?? _user?['display_name'] ?? '').toString();
    final happyId =
        (_user?['happy_id'] ?? _user?['gabo_id'] ?? _user?['id'] ?? '')
            .toString();
    return AppGoScaffold(
      title: 'إعدادات الحساب',
      body: ListView(
        padding: const EdgeInsets.only(bottom: 24),
        children: [
          AppGoSection(title: 'الحساب', children: [
            if (_loading)
              Padding(
                padding: EdgeInsets.all(18),
                child: Center(child: CircularProgressIndicator(color: _gold)),
              )
            else if (_user == null)
              AppGoRow(
                icon: Icons.error_outline_rounded,
                title: 'تعذر تحميل بيانات الحساب',
                subtitle: 'اضغط للمحاولة مرة أخرى',
                chevron: false,
                onTap: () {
                  setState(() => _loading = true);
                  _load();
                },
              )
            else ...[
              if (name.isNotEmpty)
                AppGoRow(
                    icon: Icons.person_outline_rounded,
                    title: 'الاسم',
                    value: name,
                    chevron: false),
              if (email.isNotEmpty)
                AppGoRow(
                    icon: Icons.alternate_email_rounded,
                    title: 'البريد الإلكتروني',
                    value: '\u202A${_masked(email)}\u202C',
                    chevron: false),
              if (happyId.isNotEmpty)
                AppGoRow(
                    icon: Icons.badge_outlined,
                    title: 'معرّف Happy Live',
                    value: '\u202A$happyId\u202C',
                    chevron: false),
            ],
          ]),
          const SizedBox(height: 6),
          AppGoSection(title: 'تسجيل الدخول', children: [
            AppGoRow(
              icon: Icons.lock_outline_rounded,
              title: 'تغيير كلمة المرور',
              onTap: () =>
                  _push(context, AppGoChangePasswordPage(accessToken: token)),
            ),
          ]),
          const SizedBox(height: 6),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 14),
            child: AccountLinksSection(
                apiBase: appGoApiBase, accessToken: token),
          ),
          const SizedBox(height: 6),
          ValueListenableBuilder<String>(
            valueListenable: AppGoPrefs.themeChoice,
            builder: (context, theme, _) =>
                ValueListenableBuilder<String>(
              valueListenable: AppGoPrefs.language,
              builder: (context, language, _) => AppGoSection(
                title: 'التفضيلات',
                children: [
                  AppGoRow(
                    icon: Icons.palette_outlined,
                    title: 'المظهر',
                    value: appGoThemeLabel(theme),
                    onTap: () => _push(
                        context, AppGoAppearancePage(accessToken: token)),
                  ),
                  AppGoRow(
                    icon: Icons.language_rounded,
                    title: 'اللغة',
                    value: appGoLanguageLabel(language),
                    onTap: () =>
                        _push(context, AppGoLanguagePage(accessToken: token)),
                  ),
                  AppGoRow(
                    icon: Icons.notifications_none_rounded,
                    title: 'إعدادات الإشعارات',
                    onTap: () => _push(context,
                        AppGoNotificationSettingsPage(accessToken: token)),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Appearance: follow the device (default), light, or dark.
class AppGoAppearancePage extends StatelessWidget {
  const AppGoAppearancePage({super.key, required this.accessToken});
  final String accessToken;

  @override
  Widget build(BuildContext context) {
    return AppGoScaffold(
      title: 'المظهر',
      body: ValueListenableBuilder<String>(
        valueListenable: AppGoPrefs.themeChoice,
        builder: (context, current, _) => ListView(
          padding: const EdgeInsets.only(top: 14),
          children: [
            AppGoSection(children: [
              for (final choice in const ['system', 'light', 'dark'])
                AppGoRow(
                  key: ValueKey('appearance_$choice'),
                  icon: choice == 'dark'
                      ? Icons.dark_mode_outlined
                      : choice == 'light'
                          ? Icons.light_mode_outlined
                          : Icons.phone_iphone_rounded,
                  title: appGoThemeLabel(choice),
                  chevron: false,
                  trailing: Icon(
                    choice == current
                        ? Icons.radio_button_checked
                        : Icons.radio_button_unchecked,
                    color: choice == current ? _gold : HL.faint,
                  ),
                  onTap: () async {
                    await AppGoPrefs.setThemeChoice(choice,
                        accessToken: accessToken);
                    if (context.mounted) {
                      appGoToast(context,
                          'المظهر: ${appGoThemeLabel(choice)}');
                    }
                  },
                ),
            ]),
            Padding(
              padding: EdgeInsets.all(18),
              child: Text(
                'يُحفظ اختيارك على هذا الجهاز وفي حسابك، ويُطبّق فورًا على '
                'واجهة التطبيق. بعض الشاشات المصممة بألوان ثابتة تحتفظ بشكلها.',
                style: TextStyle(color: HL.textSecondary, height: 1.7),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Language list from the panel (fallback Arabic/English), confirmed with
/// the bottom save button exactly like the source screen.
class AppGoLanguagePage extends StatefulWidget {
  const AppGoLanguagePage({super.key, required this.accessToken});
  final String accessToken;

  @override
  State<AppGoLanguagePage> createState() => _AppGoLanguagePageState();
}

class _AppGoLanguagePageState extends State<AppGoLanguagePage> {
  List<Map<String, dynamic>> _languages = const [
    {'code': 'ar', 'native_name': 'العربية'},
    {'code': 'en', 'native_name': 'English'},
  ];
  late String _selected = AppGoPrefs.language.value;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final data = await AppGoApi.get('/app/languages');
    final list = data?['languages'];
    if (!mounted || list is! List || list.isEmpty) return;
    setState(() {
      _languages = list
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList();
    });
  }

  Future<void> _save() async {
    setState(() => _saving = true);
    await AppGoPrefs.setLanguage(_selected, accessToken: widget.accessToken);
    if (!mounted) return;
    setState(() => _saving = false);
    appGoToast(context,
        _selected == 'ar' ? 'تم حفظ اللغة' : 'Language saved');
    Navigator.of(context).pop();
  }

  @override
  Widget build(BuildContext context) {
    return AppGoScaffold(
      title: 'اللغة',
      bottomNavigationBar: Padding(
        padding: const EdgeInsets.fromLTRB(70, 12, 70, 30),
        child: SizedBox(
          height: 52,
          child: ElevatedButton(
            onPressed: _saving ? null : _save,
            style: ElevatedButton.styleFrom(
              backgroundColor: _gold,
              foregroundColor: HL.onPrimary,
              shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(16)),
            ),
            child: Text(_saving ? 'جارٍ الحفظ…' : 'حفظ',
                style:
                    const TextStyle(fontSize: 16, fontWeight: FontWeight.w900)),
          ),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.only(top: 14),
        children: [
          AppGoSection(children: [
            for (final language in _languages)
              AppGoRow(
                icon: Icons.language_rounded,
                title: (language['native_name'] ?? language['code'] ?? '')
                    .toString(),
                chevron: false,
                trailing: Icon(
                  _selected == language['code']
                      ? Icons.radio_button_checked
                      : Icons.radio_button_unchecked,
                  color: _selected == language['code']
                      ? _gold
                      : HL.faint,
                ),
                onTap: () =>
                    setState(() => _selected = language['code'].toString()),
              ),
          ]),
          Padding(
            padding: EdgeInsets.all(18),
            child: Text(
              'تُحفظ اللغة على هذا الجهاز وفي حسابك وتغيّر اتجاه الواجهة. '
              'نصوص الشاشات الحالية بالعربية، وتُدار ترجماتها من لوحة التحكم '
              '(اللغات والترجمات).',
              style: TextStyle(color: HL.textSecondary, height: 1.7),
            ),
          ),
        ],
      ),
    );
  }
}

/// Notification settings table: each kind with App and Mail switches.
class AppGoNotificationSettingsPage extends StatefulWidget {
  const AppGoNotificationSettingsPage({super.key, required this.accessToken});
  final String accessToken;

  @override
  State<AppGoNotificationSettingsPage> createState() =>
      _AppGoNotificationSettingsPageState();
}

class _AppGoNotificationSettingsPageState
    extends State<AppGoNotificationSettingsPage> {
  static const _types = <(String, String, String)>[
    ('messages', 'الرسائل', 'رسائل الشات الخاصة والجماعية'),
    ('gifts', 'الهدايا', 'عند استلام هدية في الغرف'),
    ('follows', 'المتابعة', 'عند متابعة مستخدم جديد لك'),
    ('system', 'النظام', 'إشعارات الإدارة والتحديثات المهمة'),
  ];
  final Map<String, bool> _values = {};
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final prefs = await SharedPreferences.getInstance();
    for (final (key, _, _) in _types) {
      _values['${key}_app'] = prefs.getBool('appgo_notif_${key}_app') ?? true;
      _values['${key}_email'] =
          prefs.getBool('appgo_notif_${key}_email') ?? false;
    }
    final data =
        await AppGoApi.get('/me/preferences', token: widget.accessToken);
    final remote = data?['preferences'];
    if (remote is Map) {
      for (final (key, _, _) in _types) {
        final app = remote['notif_${key}_app'];
        final email = remote['notif_${key}_email'];
        if (app is num) _values['${key}_app'] = app != 0;
        if (email is num) _values['${key}_email'] = email != 0;
      }
    }
    if (mounted) setState(() => _loading = false);
  }

  Future<void> _toggle(String key, bool value) async {
    setState(() => _values[key] = value);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('appgo_notif_$key', value);
    await AppGoPrefs.sync(widget.accessToken);
  }

  @override
  Widget build(BuildContext context) {
    return AppGoScaffold(
      title: 'إعدادات الإشعارات',
      body: _loading
          ? Center(child: CircularProgressIndicator(color: _gold))
          : ListView(
              padding: const EdgeInsets.only(top: 14, bottom: 24),
              children: [
                Padding(
                  padding: EdgeInsets.fromLTRB(18, 0, 18, 12),
                  child: Text(
                    'اختر لكل نوع إشعار: داخل التطبيق، أو بالبريد الإلكتروني، '
                    'أو كليهما. تُحفظ اختياراتك في حسابك.',
                    style: TextStyle(color: HL.textSecondary, height: 1.7),
                  ),
                ),
                AppGoSection(children: [
                  Padding(
                    padding: EdgeInsets.symmetric(horizontal: 16, vertical: 10),
                    child: Row(
                      children: [
                        Expanded(child: SizedBox()),
                        SizedBox(
                            width: 64,
                            child: Text('التطبيق',
                                textAlign: TextAlign.center,
                                style: TextStyle(
                                    color: HL.textSecondary,
                                    fontWeight: FontWeight.w800))),
                        SizedBox(
                            width: 64,
                            child: Text('البريد',
                                textAlign: TextAlign.center,
                                style: TextStyle(
                                    color: HL.textSecondary,
                                    fontWeight: FontWeight.w800))),
                      ],
                    ),
                  ),
                  for (final (key, label, description) in _types)
                    Padding(
                      padding: const EdgeInsets.symmetric(
                          horizontal: 16, vertical: 8),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(label,
                                    style: TextStyle(
                                        color: HL.text,
                                        fontSize: 15.5,
                                        fontWeight: FontWeight.w700)),
                                Text(description,
                                    style: TextStyle(
                                        color: HL.textSecondary, fontSize: 12)),
                              ],
                            ),
                          ),
                          SizedBox(
                            width: 64,
                            child: Switch(
                              value: _values['${key}_app'] ?? true,
                              activeColor: _gold,
                              onChanged: (v) => _toggle('${key}_app', v),
                            ),
                          ),
                          SizedBox(
                            width: 64,
                            child: Switch(
                              value: _values['${key}_email'] ?? false,
                              activeColor: _gold,
                              onChanged: (v) => _toggle('${key}_email', v),
                            ),
                          ),
                        ],
                      ),
                    ),
                ]),
              ],
            ),
    );
  }
}

/// Notifications inbox with mark-all-read, like the source screen.
class AppGoNotificationsPage extends StatefulWidget {
  const AppGoNotificationsPage({super.key, required this.accessToken});
  final String accessToken;

  @override
  State<AppGoNotificationsPage> createState() => _AppGoNotificationsPageState();
}

class _AppGoNotificationsPageState extends State<AppGoNotificationsPage> {
  List<Map<String, dynamic>> _items = const [];
  bool _loading = true;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _failed = false;
    });
    final data =
        await AppGoApi.get('/me/notifications', token: widget.accessToken);
    if (!mounted) return;
    setState(() {
      _loading = false;
      _failed = data == null;
      final list = data?['notifications'];
      _items = list is List
          ? list
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .toList()
          : const [];
    });
  }

  Future<void> _markAllRead() async {
    await AppGoApi.send('POST', '/me/notifications/all/read',
        token: widget.accessToken);
    _load();
  }

  Future<void> _markRead(Map<String, dynamic> item) async {
    if ((item['is_read'] as num?)?.toInt() == 1) return;
    await AppGoApi.send(
        'POST', '/me/notifications/${item['id']}/read',
        token: widget.accessToken);
    if (mounted) setState(() => item['is_read'] = 1);
  }

  @override
  Widget build(BuildContext context) {
    return AppGoScaffold(
      title: 'الإشعارات',
      actions: [
        IconButton(
          tooltip: 'تعليم الكل كمقروء',
          icon: const Icon(Icons.done_all),
          onPressed: _items.isEmpty ? null : _markAllRead,
        ),
      ],
      body: _loading
          ? Center(child: CircularProgressIndicator(color: _gold))
          : _failed
              ? Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.error_outline_rounded,
                          color: HL.faint, size: 56),
                      const SizedBox(height: 12),
                      Text('حدث خطأ ما',
                          style: TextStyle(color: HL.textSecondary)),
                      TextButton(
                          onPressed: _load, child: const Text('حاول مرة أخرى')),
                    ],
                  ),
                )
              : _items.isEmpty
                  ? Center(
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(Icons.notifications_none_rounded,
                              color: HL.faint, size: 56),
                          SizedBox(height: 12),
                          Text('لا توجد إشعارات',
                              style: TextStyle(color: HL.textSecondary)),
                        ],
                      ),
                    )
                  : RefreshIndicator(
                      onRefresh: _load,
                      child: ListView.builder(
                        padding: const EdgeInsets.only(top: 14, bottom: 24),
                        itemCount: _items.length,
                        itemBuilder: (context, index) {
                          final item = _items[index];
                          final read =
                              (item['is_read'] as num?)?.toInt() == 1;
                          return Container(
                            margin: const EdgeInsets.fromLTRB(14, 0, 14, 10),
                            decoration: BoxDecoration(
                              color: _cardBg,
                              borderRadius: BorderRadius.circular(16),
                              border: Border.all(
                                  color: read ? _cardBorder : _gold),
                            ),
                            child: ListTile(
                              leading: Icon(
                                read
                                    ? Icons.notifications_none_rounded
                                    : Icons.notifications_active_rounded,
                                color: read ? HL.faint : _gold,
                              ),
                              title: Text((item['title'] ?? '').toString(),
                                  style: TextStyle(
                                      color: HL.text,
                                      fontWeight: read
                                          ? FontWeight.w600
                                          : FontWeight.w900)),
                              subtitle: Text(
                                '${item['body'] ?? ''}\n${(item['created_at'] ?? '').toString().split('T').first}',
                                style:
                                    TextStyle(color: HL.textSecondary),
                              ),
                              isThreeLine: true,
                              onTap: () => _markRead(item),
                            ),
                          );
                        },
                      ),
                    ),
    );
  }
}

/// About us: app identity, version and the panel-managed page body.
class AppGoAboutPage extends StatefulWidget {
  const AppGoAboutPage({super.key});

  @override
  State<AppGoAboutPage> createState() => _AppGoAboutPageState();
}

class _AppGoAboutPageState extends State<AppGoAboutPage> {
  String _version = '1.1.8';
  String _body = '';
  String _supportEmail = '';

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final settings = await AppGoApi.get('/app/settings/public');
    final page = await AppGoApi.get('/app/pages/about');
    if (!mounted) return;
    setState(() {
      final map = settings?['settings'];
      if (map is Map) {
        _version = (map['app.version'] ?? _version).toString();
        _supportEmail = (map['app.support_email'] ?? '').toString();
      }
      final p = page?['page'];
      if (p is Map) {
        _body = ((AppGoPrefs.isArabic ? p['body_ar'] : p['body_en']) ?? '')
            .toString();
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return AppGoScaffold(
      title: 'من نحن',
      body: ListView(
        padding: const EdgeInsets.only(top: 24, bottom: 24),
        children: [
          Center(
            child: Container(
              width: 84,
              height: 84,
              decoration: BoxDecoration(
                gradient: LinearGradient(
                    colors: [HL.primary, HL.secondary]),
                borderRadius: BorderRadius.circular(24),
              ),
              child: Center(
                child: Text('H',
                    style: TextStyle(
                        fontSize: 44,
                        fontWeight: FontWeight.w900,
                        color: HL.onPrimary)),
              ),
            ),
          ),
          const SizedBox(height: 14),
          Center(
            child: Text('Happy Live',
                style: TextStyle(
                    color: HL.text,
                    fontSize: 22,
                    fontWeight: FontWeight.w900)),
          ),
          Center(
            child: Text('الإصدار $_version',
                style: TextStyle(color: HL.textSecondary)),
          ),
          const SizedBox(height: 20),
          AppGoSection(children: [
            AppGoRow(
              icon: Icons.info_outline,
              title: 'عن التطبيق',
              subtitle: _body.isEmpty
                  ? 'تطبيق تواصل صوتي واجتماعي: غرف صوتية، شات، مستويات ومتجر.'
                  : _body,
              chevron: false,
            ),
            if (_supportEmail.isNotEmpty)
              AppGoRow(
                icon: Icons.mail_outline_rounded,
                title: 'بريد الدعم',
                value: '\u202A$_supportEmail\u202C',
                onTap: () async {
                  final uri = Uri(scheme: 'mailto', path: _supportEmail);
                  if (!await launchUrl(uri) && context.mounted) {
                    await Clipboard.setData(
                        ClipboardData(text: _supportEmail));
                    if (context.mounted) {
                      appGoToast(context, 'تم نسخ بريد الدعم');
                    }
                  }
                },
              ),
          ]),
          const SizedBox(height: 18),
          Center(
            child: Text('© Happy Live — جميع الحقوق محفوظة',
                style: TextStyle(color: HL.faint, fontSize: 12.5)),
          ),
        ],
      ),
    );
  }
}

/// Panel-managed legal page (privacy/terms) with a built-in fallback text.
class AppGoLegalPage extends StatefulWidget {
  const AppGoLegalPage({super.key, required this.slug, required this.title});
  final String slug;
  final String title;

  @override
  State<AppGoLegalPage> createState() => _AppGoLegalPageState();
}

class _AppGoLegalPageState extends State<AppGoLegalPage> {
  String _body = '';
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final data = await AppGoApi.get('/app/pages/${widget.slug}');
    if (!mounted) return;
    setState(() {
      _loading = false;
      final page = data?['page'];
      if (page is Map) {
        _body =
            ((AppGoPrefs.isArabic ? page['body_ar'] : page['body_en']) ?? '')
                .toString();
      }
    });
  }

  String get _fallback => widget.slug == 'privacy'
      ? 'نحترم خصوصيتك. نجمع الحد الأدنى اللازم لتشغيل حسابك وميزات التواصل '
          '(الاسم والبريد والصورة والمنشورات والرسائل وسجلات الأمان)، ولا '
          'نبيع بياناتك. يمكنك طلب الوصول إلى معلوماتك أو حذف حسابك من '
          'الإعدادات أو عبر خدمة العملاء. الخدمة لمن هم فوق 18 سنة.'
      : 'باستخدامك Happy Live فأنت تقر بأن عمرك 18 سنة أو أكثر، وتتعهد '
          'بتقديم معلومات صحيحة وعدم نشر محتوى مخالف أو مسيء أو منتهك '
          'لحقوق الآخرين. يجوز تقييد الحساب أو إيقافه عند المخالفة. يمكنك '
          'طلب حذف حسابك في أي وقت من الإعدادات.';

  @override
  Widget build(BuildContext context) {
    return AppGoScaffold(
      title: widget.title,
      body: _loading
          ? Center(child: CircularProgressIndicator(color: _gold))
          : ListView(
              padding: const EdgeInsets.all(18),
              children: [
                Container(
                  padding: const EdgeInsets.all(18),
                  decoration: BoxDecoration(
                    color: _cardBg,
                    borderRadius: BorderRadius.circular(20),
                    border: Border.all(color: _cardBorder),
                  ),
                  child: Text(_body.isEmpty ? _fallback : _body,
                      style: TextStyle(
                          color: HL.textSecondary, height: 1.9, fontSize: 15)),
                ),
              ],
            ),
    );
  }
}

/// Delete account: warning, reason, acceptance, confirm — then the request
/// goes to the panel (طلبات حذف الحساب) and the user is signed out.
class AppGoDeleteAccountPage extends StatefulWidget {
  const AppGoDeleteAccountPage(
      {super.key, required this.accessToken, required this.onLogout});
  final String accessToken;
  final VoidCallback onLogout;

  @override
  State<AppGoDeleteAccountPage> createState() => _AppGoDeleteAccountPageState();
}

class _AppGoDeleteAccountPageState extends State<AppGoDeleteAccountPage> {
  static const _reasons = [
    'لا أستخدم التطبيق بعد الآن',
    'مشكلة في الخصوصية',
    'تجربة غير مرضية',
    'سبب آخر',
  ];
  String _reason = _reasons.first;
  bool _accepted = false;
  bool _busy = false;

  Future<void> _submit() async {
    if (!_accepted) {
      appGoToast(context, 'يرجى قراءة التحذير والموافقة أولًا');
      return;
    }
    final confirmed = await appGoConfirm(context,
        title: 'حذف الحساب',
        body: 'سيصل طلبك إلى الإدارة، وبعد اعتماده يُحذف حسابك نهائيًا '
            'وتُلغى جلساتك. هل تريد المتابعة؟',
        danger: true);
    if (!confirmed || !mounted) return;
    setState(() => _busy = true);
    final result = await AppGoApi.send('POST', '/me/delete-account',
        token: widget.accessToken, body: {'reason': _reason});
    if (!mounted) return;
    setState(() => _busy = false);
    if (result != null && result['ok'] == true) {
      appGoToast(context, 'تم إرسال طلب حذف الحساب');
      widget.onLogout();
    } else {
      appGoToast(context, 'تعذر إرسال الطلب، حاول مرة أخرى');
    }
  }

  @override
  Widget build(BuildContext context) {
    return AppGoScaffold(
      title: 'حذف الحساب',
      body: ListView(
        padding: const EdgeInsets.all(18),
        children: [
          const Center(
              child: Icon(Icons.error_outline, color: _danger, size: 80)),
          const SizedBox(height: 16),
          Text(
            'حذف حسابك نهائي ولا يمكن التراجع عنه بعد اعتماد الإدارة للطلب.',
            textAlign: TextAlign.center,
            style: TextStyle(
                color: HL.text, fontSize: 16, fontWeight: FontWeight.w800),
          ),
          const SizedBox(height: 10),
          Text(
            'ستفقد ملفك الشخصي وغرفك ورسائلك ومستواك ومقتنيات المتجر. '
            'يمكنك إلغاء الطلب بالتواصل مع خدمة العملاء قبل اعتماده.',
            textAlign: TextAlign.center,
            style: TextStyle(color: HL.textSecondary, height: 1.8),
          ),
          const SizedBox(height: 22),
          Text('اختر سبب الحذف',
              style: TextStyle(
                  color: HL.text, fontWeight: FontWeight.w800)),
          const SizedBox(height: 8),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 14),
            decoration: BoxDecoration(
              color: _cardBg,
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: _cardBorder),
            ),
            child: DropdownButtonHideUnderline(
              child: DropdownButton<String>(
                value: _reason,
                isExpanded: true,
                dropdownColor: _cardBg,
                style: TextStyle(color: HL.text),
                items: [
                  for (final reason in _reasons)
                    DropdownMenuItem(value: reason, child: Text(reason)),
                ],
                onChanged: (value) =>
                    setState(() => _reason = value ?? _reason),
              ),
            ),
          ),
          const SizedBox(height: 14),
          CheckboxListTile(
            value: _accepted,
            onChanged: (v) => setState(() => _accepted = v ?? false),
            activeColor: _danger,
            contentPadding: EdgeInsets.zero,
            title: Text('قرأت التحذير وأوافق على حذف حسابي',
                style: TextStyle(color: HL.textSecondary)),
          ),
          const SizedBox(height: 18),
          SizedBox(
            height: 54,
            child: ElevatedButton.icon(
              onPressed: _busy ? null : _submit,
              icon: const Icon(Icons.delete_outline_rounded),
              label: Text(_busy ? 'جارٍ الإرسال…' : 'حذف الحساب',
                  style: const TextStyle(
                      fontSize: 16, fontWeight: FontWeight.w900)),
              style: ElevatedButton.styleFrom(
                backgroundColor: _danger,
                foregroundColor: HL.text,
                shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(16)),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Support / feedback: send a ticket and see previous tickets + replies.
class AppGoSupportPage extends StatefulWidget {
  const AppGoSupportPage(
      {super.key, required this.accessToken, required this.kind});
  final String accessToken;
  final String kind; // support | feedback

  @override
  State<AppGoSupportPage> createState() => _AppGoSupportPageState();
}

class _AppGoSupportPageState extends State<AppGoSupportPage> {
  final _subject = TextEditingController();
  final _message = TextEditingController();
  List<Map<String, dynamic>> _tickets = const [];
  bool _busy = false;

  bool get _isFeedback => widget.kind == 'feedback';

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _subject.dispose();
    _message.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final data = await AppGoApi.get('/me/support', token: widget.accessToken);
    if (!mounted) return;
    final list = data?['tickets'];
    setState(() {
      _tickets = list is List
          ? list
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .where((t) => t['kind'] == widget.kind)
              .toList()
          : const [];
    });
  }

  Future<void> _send() async {
    if (_message.text.trim().length < 3) {
      appGoToast(context, 'اكتب رسالتك أولًا');
      return;
    }
    setState(() => _busy = true);
    final result = await AppGoApi.send('POST', '/me/support',
        token: widget.accessToken,
        body: {
          'kind': widget.kind,
          'subject': _subject.text.trim(),
          'message': _message.text.trim(),
        });
    if (!mounted) return;
    setState(() => _busy = false);
    if (result != null && result['ok'] == true) {
      _subject.clear();
      _message.clear();
      appGoToast(context, 'تم الإرسال، شكرًا لك');
      _load();
    } else {
      appGoToast(context, 'تعذر الإرسال، حاول مرة أخرى');
    }
  }

  InputDecoration _decoration(String label) => InputDecoration(
        labelText: label,
        labelStyle: TextStyle(color: HL.textSecondary),
        filled: true,
        fillColor: _cardBg,
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: BorderSide(color: _cardBorder),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: BorderSide(color: _cardBorder),
        ),
      );

  @override
  Widget build(BuildContext context) {
    final statusLabel = {
      'open': 'مفتوحة',
      'answered': 'تم الرد',
      'closed': 'مغلقة',
    };
    return AppGoScaffold(
      title: _isFeedback ? 'الملاحظات' : 'خدمة العملاء',
      body: ListView(
        padding: const EdgeInsets.all(18),
        children: [
          TextField(
            controller: _subject,
            style: TextStyle(color: HL.text),
            decoration: _decoration('الموضوع'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _message,
            style: TextStyle(color: HL.text),
            maxLines: 5,
            decoration: _decoration(
                _isFeedback ? 'ملاحظتك أو اقتراحك' : 'كيف يمكننا مساعدتك؟'),
          ),
          const SizedBox(height: 14),
          SizedBox(
            height: 52,
            child: ElevatedButton.icon(
              onPressed: _busy ? null : _send,
              icon: const Icon(Icons.send_rounded),
              label: Text(_busy ? 'جارٍ الإرسال…' : 'إرسال',
                  style: const TextStyle(
                      fontSize: 16, fontWeight: FontWeight.w900)),
              style: ElevatedButton.styleFrom(
                backgroundColor: _gold,
                foregroundColor: HL.onPrimary,
                shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(16)),
              ),
            ),
          ),
          if (_tickets.isNotEmpty) ...[
            const SizedBox(height: 24),
            Text('رسائلك السابقة',
                style: TextStyle(
                    color: HL.text,
                    fontSize: 16,
                    fontWeight: FontWeight.w900)),
            const SizedBox(height: 10),
            for (final ticket in _tickets)
              Container(
                margin: const EdgeInsets.only(bottom: 10),
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: _cardBg,
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(color: _cardBorder),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                              (ticket['subject'] ?? '').toString().isEmpty
                                  ? (ticket['message'] ?? '').toString()
                                  : ticket['subject'].toString(),
                              style: TextStyle(
                                  color: HL.text,
                                  fontWeight: FontWeight.w800)),
                        ),
                        Text(statusLabel[ticket['status']] ?? '',
                            style: TextStyle(
                                color: _gold, fontSize: 12.5)),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text((ticket['message'] ?? '').toString(),
                        style: TextStyle(color: HL.textSecondary)),
                    if ((ticket['reply'] ?? '').toString().isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Text('رد الإدارة: ${ticket['reply']}',
                          style: TextStyle(color: HL.text)),
                    ],
                  ],
                ),
              ),
          ],
        ],
      ),
    );
  }
}

/// Change password (current + new + confirm) against the Worker API.
class AppGoChangePasswordPage extends StatefulWidget {
  const AppGoChangePasswordPage({super.key, required this.accessToken});
  final String accessToken;

  @override
  State<AppGoChangePasswordPage> createState() =>
      _AppGoChangePasswordPageState();
}

class _AppGoChangePasswordPageState extends State<AppGoChangePasswordPage> {
  final _current = TextEditingController();
  final _next = TextEditingController();
  final _confirm = TextEditingController();
  bool _busy = false;

  @override
  void dispose() {
    _current.dispose();
    _next.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (_next.text.length < 8) {
      appGoToast(context, 'كلمة المرور الجديدة 8 أحرف على الأقل');
      return;
    }
    if (_next.text != _confirm.text) {
      appGoToast(context, 'تأكيد كلمة المرور غير مطابق');
      return;
    }
    setState(() => _busy = true);
    final result = await AppGoApi.send('POST', '/me/change-password',
        token: widget.accessToken,
        body: {
          'currentPassword': _current.text,
          'newPassword': _next.text,
        });
    if (!mounted) return;
    setState(() => _busy = false);
    if (result != null && result['ok'] == true) {
      appGoToast(context, 'تم تغيير كلمة المرور');
      Navigator.of(context).pop();
    } else if (result?['error'] == 'current_password_wrong') {
      appGoToast(context, 'كلمة المرور الحالية غير صحيحة');
    } else if (result?['error'] == 'no_password_set') {
      appGoToast(context, 'حسابك بلا كلمة مرور (دخول عبر Google)');
    } else {
      appGoToast(context, 'تعذر تغيير كلمة المرور، حاول مرة أخرى');
    }
  }

  Widget _field(TextEditingController controller, String label) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: TextField(
          controller: controller,
          obscureText: true,
          style: TextStyle(color: HL.text),
          decoration: InputDecoration(
            labelText: label,
            labelStyle: TextStyle(color: HL.textSecondary),
            filled: true,
            fillColor: _cardBg,
            border: OutlineInputBorder(
              borderRadius: BorderRadius.circular(14),
              borderSide: BorderSide(color: _cardBorder),
            ),
            enabledBorder: OutlineInputBorder(
              borderRadius: BorderRadius.circular(14),
              borderSide: BorderSide(color: _cardBorder),
            ),
          ),
        ),
      );

  @override
  Widget build(BuildContext context) {
    return AppGoScaffold(
      title: 'تغيير كلمة المرور',
      body: ListView(
        padding: const EdgeInsets.all(18),
        children: [
          _field(_current, 'كلمة المرور الحالية'),
          _field(_next, 'كلمة المرور الجديدة'),
          _field(_confirm, 'تأكيد كلمة المرور الجديدة'),
          const SizedBox(height: 6),
          SizedBox(
            height: 52,
            child: ElevatedButton(
              onPressed: _busy ? null : _submit,
              style: ElevatedButton.styleFrom(
                backgroundColor: _gold,
                foregroundColor: HL.onPrimary,
                shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(16)),
              ),
              child: Text(_busy ? 'جارٍ الحفظ…' : 'حفظ كلمة المرور',
                  style: const TextStyle(
                      fontSize: 16, fontWeight: FontWeight.w900)),
            ),
          ),
        ],
      ),
    );
  }
}

/// Ban notice (the source's banned screen): reason + support contact.
class AppGoBannedPage extends StatelessWidget {
  const AppGoBannedPage({super.key, this.reason = '', this.supportEmail = ''});
  final String reason;
  final String supportEmail;

  @override
  Widget build(BuildContext context) {
    return AppGoScaffold(
      title: 'الحساب محظور',
      body: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            const Icon(Icons.block_rounded, color: _danger, size: 84),
            const SizedBox(height: 18),
            Text('تم حظر حسابك',
                style: TextStyle(
                    color: HL.text,
                    fontSize: 20,
                    fontWeight: FontWeight.w900)),
            const SizedBox(height: 10),
            Text(
              reason.isEmpty
                  ? 'لا يمكنك استخدام التطبيق حاليًا. تواصل مع الدعم للاستفسار.'
                  : reason,
              textAlign: TextAlign.center,
              style: TextStyle(color: HL.textSecondary, height: 1.8),
            ),
            if (supportEmail.isNotEmpty) ...[
              const SizedBox(height: 22),
              SizedBox(
                width: double.infinity,
                height: 52,
                child: ElevatedButton.icon(
                  onPressed: () async {
                    final uri = Uri(scheme: 'mailto', path: supportEmail);
                    if (!await launchUrl(uri) && context.mounted) {
                      await Clipboard.setData(
                          ClipboardData(text: supportEmail));
                      if (context.mounted) {
                        appGoToast(context, 'تم نسخ بريد الدعم');
                      }
                    }
                  },
                  icon: const Icon(Icons.mail_outline_rounded),
                  label: const Text('تواصل مع الدعم'),
                  style: ElevatedButton.styleFrom(
                    backgroundColor: _gold,
                    foregroundColor: HL.onPrimary,
                    shape: RoundedRectangleBorder(
                        borderRadius: BorderRadius.circular(16)),
                  ),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

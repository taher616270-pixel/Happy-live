import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:google_sign_in/google_sign_in.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../services/session_token_store.dart';
import '../theme/app_themes.dart';
import '../widgets/centered_notification.dart';
import '../widgets/happy_network_image.dart';

/// Account Switch 1.1.20 كما في ملف الحزمة: سهم بجانب الاسم في هيدر
/// البروفايل وصف «تبديل الحساب» في الإعدادات، شاشة /switch_accounts_screen
/// بالنص التعريفي وزر «إضافة حساب آخر» أعلى الشاشة و«الحساب الحالي»
/// و«الحسابات المرتبطة» وزر «تبديل» وملاحظة الجهاز الواحد أسفل.
/// الربط بإضافة الحساب فقط بتوكنه الحي؛ التوكنات محفوظة على هذا
/// الجهاز فقط ولا تظهر في رابط أو سجل.
class AccountSwitchRestart {
  /// Set by main: after a switch the stored session is the new
  /// account's, and the app restarts into it.
  static void Function(BuildContext context)? handler;
}

const String _linkedKey = 'account_switch_linked_tokens';

Future<Map<String, Map<String, String>>> _loadLinked() async {
  try {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(_linkedKey) ?? '{}';
    final decoded = jsonDecode(raw);
    if (decoded is! Map) return {};
    return {
      for (final e in decoded.entries)
        e.key.toString(): {
          for (final v in (e.value as Map).entries)
            v.key.toString(): v.value.toString()
        }
    };
  } catch (_) {
    return {};
  }
}

Future<void> _saveLinked(Map<String, Map<String, String>> linked) async {
  final prefs = await SharedPreferences.getInstance();
  await prefs.setString(_linkedKey, jsonEncode(linked));
}

class SwitchAccountsPage extends StatefulWidget {
  const SwitchAccountsPage({
    super.key,
    required this.apiBase,
    required this.accessToken,
  });
  final String apiBase;
  final String accessToken;

  @override
  State<SwitchAccountsPage> createState() => _SwitchAccountsPageState();
}

class _SwitchAccountsPageState extends State<SwitchAccountsPage> {
  Map<String, dynamic>? _current;
  List<Map<String, dynamic>> _others = const [];
  Map<String, Map<String, String>> _linked = {};
  bool _loading = true;
  String? _busyId;

  Map<String, String> get _headers =>
      {'Authorization': 'Bearer ${widget.accessToken}'};

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      _linked = await _loadLinked();
      final r = await http
          .get(Uri.parse('${widget.apiBase}/my-accounts'), headers: _headers)
          .timeout(const Duration(seconds: 15));
      final d = jsonDecode(r.body);
      final data = d is Map ? d['data'] : null;
      if (data is Map) {
        _current = data['current'] is Map
            ? Map<String, dynamic>.from(data['current'] as Map)
            : null;
        _others = [
          for (final e in (data['other'] as List? ?? const []))
            if (e is Map) Map<String, dynamic>.from(e)
        ];
      }
    } catch (_) {}
    if (mounted) setState(() => _loading = false);
  }

  void _toast(String message) => showCenteredNotification(
      context, SnackBar(content: Text(message)));

  Future<void> _addWithToken(String otherToken, Map<String, dynamic> otherUser) async {
    final r = await http
        .post(Uri.parse('${widget.apiBase}/add-account'),
            headers: {..._headers, 'Content-Type': 'application/json'},
            body: jsonEncode({'token_new_account': otherToken}))
        .timeout(const Duration(seconds: 15));
    final d = jsonDecode(r.body);
    if (r.statusCode != 200) {
      throw Exception(
          'البريد الإلكتروني أو كلمة المرور غير صحيحة، أو هذا هو الحساب الذي تستخدمه حاليًا.');
    }
    final data = d is Map ? d['data'] : null;
    final current = data is Map && data['current'] is Map
        ? Map<String, dynamic>.from(data['current'] as Map)
        : const <String, dynamic>{};
    final others = data is Map && data['other'] is List
        ? [
            for (final e in data['other'] as List)
              if (e is Map) Map<String, dynamic>.from(e)
          ]
        : const <Map<String, dynamic>>[];
    final key = (current['key'] ?? '').toString();
    for (final other in others) {
      final id = (other['id'] ?? '').toString();
      if (id.isNotEmpty) {
        _linked[id] = {
          'token': otherToken,
          'key': (other['key'] ?? key).toString(),
          'name': (other['name'] ?? otherUser['name'] ?? '').toString(),
        };
      }
    }
    await _saveLinked(_linked);
    _toast('تمت إضافة الحساب');
    await _load();
  }

  Future<void> _switchTo(Map<String, dynamic> other) async {
    final id = (other['id'] ?? '').toString();
    final stored = _linked[id];
    final key = (other['key'] ?? stored?['key'] ?? '').toString();
    final token = stored?['token'] ?? '';
    if (key.isEmpty || token.isEmpty) return;
    setState(() => _busyId = id);
    try {
      final r = await http
          .post(Uri.parse('${widget.apiBase}/switch-account'),
              headers: {..._headers, 'Content-Type': 'application/json'},
              body: jsonEncode({'key': key, 'token': token}))
          .timeout(const Duration(seconds: 15));
      final d = jsonDecode(r.body);
      final data = d is Map ? d['data'] : null;
      if (r.statusCode != 200 || data is! Map) {
        throw Exception(
            'البريد الإلكتروني أو كلمة المرور غير صحيحة، أو هذا هو الحساب الذي تستخدمه حاليًا.');
      }
      final newToken = (data['auth_token'] ?? data['accessToken'] ?? '').toString();
      if (newToken.isEmpty) throw Exception('تعذر تبديل الحساب');
      // Keep this account switchable-back on this device.
      final currentId = (_current?['id'] ?? '').toString();
      if (currentId.isNotEmpty) {
        _linked[currentId] = {
          'token': widget.accessToken,
          'key': key,
          'name': (_current?['name'] ?? '').toString(),
        };
      }
      _linked[id] = {'token': newToken, 'key': key, 'name': (other['name'] ?? '').toString()};
      await _saveLinked(_linked);
      final user = data['user'] is Map
          ? Map<String, dynamic>.from(data['user'] as Map)
          : <String, dynamic>{
              'id': id,
              'happy_id': other['uid'] ?? '',
              'name': other['name'] ?? '',
              'avatar_url': other['image'] ?? '',
            };
      await SessionTokenStore.write(newToken);
      await SessionTokenStore.writeUser(jsonEncode(user));
      await SessionTokenStore.writeTab(0);
      if (!mounted) return;
      final restart = AccountSwitchRestart.handler;
      if (restart != null) {
        restart(context);
      } else {
        Navigator.of(context).popUntil((route) => route.isFirst);
      }
    } catch (error) {
      if (mounted) {
        _toast(error.toString().replaceFirst('Exception: ', ''));
      }
    }
    if (mounted) setState(() => _busyId = null);
  }

  Widget _accountCard(Map<String, dynamic> account, {required bool current}) {
    final id = (account['id'] ?? '').toString();
    final stored = _linked[id];
    final canSwitch = !current &&
        (account['key'] ?? stored?['key'] ?? '').toString().isNotEmpty &&
        (stored?['token'] ?? '').isNotEmpty;
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: HL.card,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: HL.border),
      ),
      child: Row(
        children: [
          HappyNetworkAvatar(
            url: (account['image'] ?? '').toString(),
            size: 44,
            backgroundColor: HL.surfaceAlt,
            fallback: Icon(Icons.person, color: HL.textSecondary),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Text((account['name'] ?? '').toString(),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                    color: HL.text, fontSize: 16, fontWeight: FontWeight.w700)),
          ),
          if (!current)
            SizedBox(
              width: 90,
              height: 34,
              child: ElevatedButton(
                onPressed: canSwitch && _busyId == null
                    ? () => _switchTo(account)
                    : null,
                style: ElevatedButton.styleFrom(
                  backgroundColor: HL.primary,
                  foregroundColor: HL.onPrimary,
                  shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(10)),
                ),
                child: _busyId == id
                    ? const SizedBox(
                        width: 16,
                        height: 16,
                        child: CircularProgressIndicator(strokeWidth: 2))
                    : const Text('تبديل'),
              ),
            ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        appBar: AppBar(
          backgroundColor: HL.background,
          foregroundColor: HL.text,
          elevation: 0,
          title: const Text('تبديل الحساب'),
        ),
        body: _loading
            ? const Center(child: CircularProgressIndicator())
            : ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  Text(
                    'سجّل الدخول إلى حساب آخر لربطه هنا. لا تُربط الحسابات إلا عندما تضيفها بنفسك.',
                    style: TextStyle(color: HL.textSecondary, height: 1.5),
                  ),
                  const SizedBox(height: 16),
                  ElevatedButton.icon(
                    onPressed: () => showModalBottomSheet<void>(
                      context: context,
                      isScrollControlled: true,
                      backgroundColor: Colors.transparent,
                      builder: (_) => Directionality(
                        textDirection: TextDirection.rtl,
                        child: _AddAccountSheet(
                          apiBase: widget.apiBase,
                          onToken: _addWithToken,
                        ),
                      ),
                    ),
                    icon: const Icon(Icons.person_add_alt_1_rounded),
                    label: const Text('إضافة حساب آخر'),
                    style: ElevatedButton.styleFrom(
                      backgroundColor: HL.primary,
                      foregroundColor: HL.onPrimary,
                      padding: const EdgeInsets.symmetric(vertical: 14),
                      shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(14)),
                    ),
                  ),
                  const SizedBox(height: 24),
                  Text('الحساب الحالي',
                      style: TextStyle(
                          color: HL.text,
                          fontSize: 15,
                          fontWeight: FontWeight.w800)),
                  const SizedBox(height: 10),
                  if (_current != null) _accountCard(_current!, current: true),
                  const SizedBox(height: 24),
                  Text('الحسابات المرتبطة',
                      style: TextStyle(
                          color: HL.text,
                          fontSize: 15,
                          fontWeight: FontWeight.w800)),
                  const SizedBox(height: 10),
                  if (_others.isEmpty)
                    Text('لا توجد حسابات أخرى مرتبطة بهذا الجهاز بعد',
                        style: TextStyle(color: HL.textSecondary))
                  else
                    for (final other in _others) ...[
                      _accountCard(other, current: false),
                      const SizedBox(height: 10),
                    ],
                  const SizedBox(height: 24),
                  Text(
                    'إذا كان هذا الحساب مسجّل الدخول على جهاز آخر، فسيتم تسجيل خروجه هناك بمجرد إضافته. يعمل الحساب على جهاز واحد في الوقت نفسه.',
                    style: TextStyle(color: HL.faint, fontSize: 12, height: 1.5),
                  ),
                ],
              ),
      ),
    );
  }
}

class _AddAccountSheet extends StatefulWidget {
  const _AddAccountSheet({required this.apiBase, required this.onToken});
  final String apiBase;
  final Future<void> Function(String token, Map<String, dynamic> user) onToken;

  @override
  State<_AddAccountSheet> createState() => _AddAccountSheetState();
}

class _AddAccountSheetState extends State<_AddAccountSheet> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  bool _googleAvailable = false;
  String _googleClientId = '';

  @override
  void initState() {
    super.initState();
    _loadMethods();
  }

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _loadMethods() async {
    try {
      final r = await http
          .get(Uri.parse('${widget.apiBase}/auth/login-methods'))
          .timeout(const Duration(seconds: 10));
      final d = jsonDecode(r.body);
      final google = d is Map ? d['google'] : null;
      if (google is Map && google['enabled'] == true) {
        _googleAvailable = true;
        _googleClientId = (google['clientId'] ?? '').toString();
        if (mounted) setState(() {});
      }
    } catch (_) {}
  }

  void _toast(String message) => showCenteredNotification(
      context, SnackBar(content: Text(message)));

  Future<void> _submitEmail() async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      final r = await http
          .post(Uri.parse('${widget.apiBase}/auth/login'),
              headers: {'Content-Type': 'application/json'},
              body: jsonEncode(
                  {'email': _email.text.trim(), 'password': _password.text}))
          .timeout(const Duration(seconds: 20));
      final d = jsonDecode(r.body);
      final token = d is Map ? (d['accessToken'] ?? '').toString() : '';
      if (r.statusCode != 200 || token.isEmpty) {
        throw Exception(
            'البريد الإلكتروني أو كلمة المرور غير صحيحة، أو هذا هو الحساب الذي تستخدمه حاليًا.');
      }
      final user = d['user'] is Map
          ? Map<String, dynamic>.from(d['user'] as Map)
          : <String, dynamic>{};
      await widget.onToken(token, user);
      if (mounted) Navigator.of(context).maybePop();
    } catch (error) {
      if (mounted) _toast(error.toString().replaceFirst('Exception: ', ''));
    }
    if (mounted) setState(() => _busy = false);
  }

  Future<void> _submitGoogle() async {
    if (_busy || _googleClientId.isEmpty) return;
    setState(() => _busy = true);
    try {
      final signIn = GoogleSignIn(
        clientId: kIsWeb ? _googleClientId : null,
        serverClientId: kIsWeb ? null : _googleClientId,
        scopes: const ['email', 'profile'],
      );
      final account = await signIn.signIn();
      if (account == null) {
        _toast('ألغى المستخدم الدخول بـGoogle.');
        return;
      }
      final auth = await account.authentication;
      final idToken = auth.idToken ?? '';
      if (idToken.isEmpty) throw Exception('فشل الدخول بـGoogle، حاول مرة أخرى.');
      final r = await http
          .post(Uri.parse('${widget.apiBase}/auth/google'),
              headers: {'Content-Type': 'application/json'},
              body: jsonEncode({'idToken': idToken, 'acceptedTerms': false}))
          .timeout(const Duration(seconds: 20));
      final d = jsonDecode(r.body);
      final token = d is Map ? (d['accessToken'] ?? '').toString() : '';
      if (r.statusCode != 200 || token.isEmpty) {
        throw Exception(
            'البريد الإلكتروني أو كلمة المرور غير صحيحة، أو هذا هو الحساب الذي تستخدمه حاليًا.');
      }
      final user = d['user'] is Map
          ? Map<String, dynamic>.from(d['user'] as Map)
          : <String, dynamic>{};
      await widget.onToken(token, user);
      if (mounted) Navigator.of(context).maybePop();
    } catch (error) {
      if (mounted) _toast(error.toString().replaceFirst('Exception: ', ''));
    }
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.of(context).viewInsets.bottom;
    return SafeArea(
      child: Container(
        padding: EdgeInsets.fromLTRB(20, 20, 20, 20 + bottom),
        decoration: BoxDecoration(
          color: HL.card,
          borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text('إضافة حساب آخر',
                style: TextStyle(
                    color: HL.text, fontSize: 18, fontWeight: FontWeight.w800)),
            const SizedBox(height: 8),
            Text(
              'إذا كان هذا الحساب مسجّل الدخول على جهاز آخر، فسيتم تسجيل خروجه هناك بمجرد إضافته. يعمل الحساب على جهاز واحد في الوقت نفسه.',
              style: TextStyle(color: HL.faint, fontSize: 12, height: 1.5),
            ),
            const SizedBox(height: 16),
            TextField(
              controller: _email,
              keyboardType: TextInputType.emailAddress,
              decoration: const InputDecoration(labelText: 'البريد الإلكتروني'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: _password,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'كلمة المرور'),
            ),
            const SizedBox(height: 16),
            ElevatedButton(
              onPressed: _busy ? null : _submitEmail,
              style: ElevatedButton.styleFrom(
                backgroundColor: HL.primary,
                foregroundColor: HL.onPrimary,
                padding: const EdgeInsets.symmetric(vertical: 14),
              ),
              child: const Text('تسجيل الدخول'),
            ),
            if (_googleAvailable) ...[
              const SizedBox(height: 20),
              Text('أو سجّل الدخول عبر',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: HL.textSecondary)),
              const SizedBox(height: 12),
              OutlinedButton.icon(
                onPressed: _busy ? null : _submitGoogle,
                icon: Image.asset('assets/advanced_login/google_intro.png',
                    width: 24, height: 24),
                label: const Text('تسجيل الدخول بـGoogle'),
                style: OutlinedButton.styleFrom(
                  padding: const EdgeInsets.symmetric(vertical: 13),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

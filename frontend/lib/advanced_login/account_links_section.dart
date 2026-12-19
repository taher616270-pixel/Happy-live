import 'dart:convert';

import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter/material.dart';
import 'package:google_sign_in/google_sign_in.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';
import '../widgets/centered_notification.dart';

/// Advanced Login 1.1.19 كما في ملف الحزمة: قسم «حسابك مربوط بـ:»
/// يعرض الإيميل والهاتف مقنّعين، صف ربط «حساب Google» بأيقونة
/// google_account.png، و«ربط طريقة دخول أخرى». Google جزء من الميزة
/// ومفاتيحه من اللوحة؛ الهاتف وApple وHuawei وفيسبوك وتيك توك وX
/// وسناب شات إضافات مستقلة ليست في الحزمة فلا تظهر أزرارها.
class AccountLinksSection extends StatefulWidget {
  const AccountLinksSection({
    super.key,
    required this.apiBase,
    required this.accessToken,
  });
  final String apiBase;
  final String accessToken;

  @override
  State<AccountLinksSection> createState() => _AccountLinksSectionState();
}

class _AccountLinksSectionState extends State<AccountLinksSection> {
  Map<String, dynamic>? _links;
  bool _busy = false;

  Map<String, String> get _headers =>
      {'Authorization': 'Bearer ${widget.accessToken}'};

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final r = await http
          .get(Uri.parse('${widget.apiBase}/account/links'), headers: _headers)
          .timeout(const Duration(seconds: 12));
      final d = jsonDecode(r.body);
      if (r.statusCode == 200 && d is Map && d['data'] is Map) {
        _links = Map<String, dynamic>.from(d['data'] as Map);
      }
    } catch (_) {}
    if (mounted) setState(() {});
  }

  void _toast(String message) => showCenteredNotification(
      context, SnackBar(content: Text(message)));

  Future<void> _bindGoogle() async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      final configResponse = await http
          .get(Uri.parse('${widget.apiBase}/auth/login-methods'))
          .timeout(const Duration(seconds: 10));
      final config = jsonDecode(configResponse.body);
      final google = config is Map ? config['google'] : null;
      final clientId =
          google is Map ? (google['clientId'] ?? '').toString() : '';
      if (google is! Map || google['enabled'] != true || clientId.isEmpty) {
        throw Exception('فشل الدخول بـGoogle، حاول مرة أخرى.');
      }
      final signIn = GoogleSignIn(
        clientId: kIsWeb ? clientId : null,
        serverClientId: kIsWeb ? null : clientId,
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
          .post(Uri.parse('${widget.apiBase}/account/bind'),
              headers: {..._headers, 'Content-Type': 'application/json'},
              body: jsonEncode({'type': 'google', 'id_token': idToken}))
          .timeout(const Duration(seconds: 20));
      final d = jsonDecode(r.body);
      if (r.statusCode != 200) {
        throw Exception(d is Map
            ? (d['message'] ?? 'فشل الدخول بـGoogle، حاول مرة أخرى.')
            : 'فشل الدخول بـGoogle، حاول مرة أخرى.');
      }
      await _load();
    } catch (error) {
      if (mounted) {
        final text = error.toString().replaceFirst('Exception: ', '');
        _toast(text.contains('network') || text.contains('Network')
            ? 'فشل الدخول بـGoogle: خطأ في الشبكة، تحقق من اتصالك بالإنترنت.'
            : text);
      }
    }
    if (mounted) setState(() => _busy = false);
  }

  Widget _row(IconData? icon, String title, String? value,
      {Widget? leading, VoidCallback? onTap}) {
    return ListTile(
      leading: leading ??
          Icon(icon, color: HL.textSecondary, size: 24),
      title: Text(title, style: TextStyle(color: HL.text)),
      subtitle: value == null
          ? null
          : Directionality(
              textDirection: TextDirection.ltr,
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: Text(value, style: TextStyle(color: HL.faint)),
              ),
            ),
      trailing: onTap == null
          ? null
          : Icon(Icons.chevron_left_rounded, color: HL.faint),
      onTap: onTap,
    );
  }

  @override
  Widget build(BuildContext context) {
    final links = _links;
    if (links == null) return const SizedBox.shrink();
    final google = links['google'] is Map
        ? Map<String, dynamic>.from(links['google'] as Map)
        : const <String, dynamic>{};
    final googleLinked = google['linked'] == true;
    final googleAvailable = google['available'] == true;
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Container(
        decoration: BoxDecoration(
          color: HL.card,
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: HL.border),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 4),
              child: Text('حسابك مربوط بـ:',
                  style: TextStyle(
                      color: HL.text,
                      fontSize: 15,
                      fontWeight: FontWeight.w800)),
            ),
            if (links['email'] != null)
              _row(Icons.mail_outline_rounded, 'البريد الإلكتروني',
                  links['email'].toString()),
            if (links['phone'] != null)
              _row(Icons.phone_outlined, 'رقم الهاتف',
                  links['phone'].toString()),
            if (googleAvailable || googleLinked)
              _row(
                null,
                'حساب Google',
                googleLinked ? 'مربوط' : null,
                leading: Image.asset(
                    'assets/advanced_login/google_account.png',
                    width: 24,
                    height: 24),
                onTap: googleLinked || _busy ? null : _bindGoogle,
              ),
            if (googleAvailable && !googleLinked)
              _row(Icons.link_rounded, 'ربط طريقة دخول أخرى', null,
                  onTap: _busy ? null : _bindGoogle),
          ],
        ),
      ),
    );
  }
}

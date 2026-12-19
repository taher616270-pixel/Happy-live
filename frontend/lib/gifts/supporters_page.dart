import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';
import '../widgets/happy_network_image.dart';

/// Gifts 1.3.11 — «الداعمون» (منصة TOP3 بأيقونات podium الحزمة ثم
/// القائمة) و«الهدايا المرسلة» من سجل gift_logs، بنصوص الحزمة:
/// «لم يتم العثور على اهداء !!». userId فارغ = حسابي.
class SupportersPage extends StatefulWidget {
  const SupportersPage(
      {super.key,
      required this.accessToken,
      this.userId = '',
      this.sentOnly = false,
      this.apiBase = const String.fromEnvironment('HAPPY_LIVE_API_BASE',
          defaultValue:
              'https://happy-live-api.taher616270.workers.dev/api/v1')});
  final String accessToken;
  final String userId;
  final bool sentOnly;
  final String apiBase;
  @override
  State<SupportersPage> createState() => _SupportersPageState();
}

class _SupportersPageState extends State<SupportersPage> {
  List<Map<String, dynamic>> _supporters = const [];
  List<Map<String, dynamic>> _logs = const [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final headers = {'Authorization': 'Bearer ${widget.accessToken}'};
    final q = widget.userId.isEmpty ? '' : '?user_id=${widget.userId}';
    try {
      final results = await Future.wait([
        http
            .get(Uri.parse('${widget.apiBase}/get-users-support$q'),
                headers: headers)
            .timeout(const Duration(seconds: 15)),
        http
            .get(Uri.parse('${widget.apiBase}/my_gifts$q'), headers: headers)
            .timeout(const Duration(seconds: 15)),
      ]);
      List<Map<String, dynamic>> rows(http.Response r) {
        final d = jsonDecode(r.body);
        final list = d is Map ? d['data'] : null;
        return [
          for (final e in (list as List? ?? const []))
            Map<String, dynamic>.from(e as Map)
        ];
      }

      if (mounted) {
        setState(() {
          _supporters = rows(results[0]);
          _logs = rows(results[1]);
        });
      }
    } catch (_) {/* تبقى القائمة كما هي */}
    if (mounted) setState(() => _loading = false);
  }

  Widget _avatar(String url, double size) => ClipOval(
        child: url.isEmpty
            ? Container(
                width: size,
                height: size,
                color: HL.surfaceAlt,
                child: Icon(Icons.person, size: size * .6, color: HL.faint))
            : HappyNetworkImage(
                url,
                width: size,
                height: size,
                fit: BoxFit.cover,
                errorBuilder: (_, __, ___) => Container(
                    width: size,
                    height: size,
                    color: HL.surfaceAlt,
                    child:
                        Icon(Icons.person, size: size * .6, color: HL.faint))),
      );

  Widget _podium() {
    if (_supporters.isEmpty) return const SizedBox.shrink();
    final order = [1, 0, 2].where((i) => i < _supporters.length);
    const assets = [
      'assets/gifts/podium_first.png',
      'assets/gifts/podium_second.png',
      'assets/gifts/podium_third.png'
    ];
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 16),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          for (final i in order)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 10),
              child: Column(children: [
                _avatar((_supporters[i]['avatar'] ?? '').toString(),
                    i == 0 ? 72 : 56),
                const SizedBox(height: 6),
                Text((_supporters[i]['name'] ?? '').toString(),
                    style: TextStyle(
                        color: HL.text, fontWeight: FontWeight.w800)),
                Text('${_supporters[i]['total'] ?? 0}',
                    style: TextStyle(color: HL.primary)),
                Image.asset(assets[i], height: i == 0 ? 64 : 48),
              ]),
            ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final sent = _logs
        .where((l) => widget.userId.isEmpty
            ? true
            : l['sender_id'].toString() == widget.userId)
        .toList();
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        appBar: AppBar(
          backgroundColor: HL.header,
          foregroundColor: HL.onHeader,
          title: Text(widget.sentOnly ? 'الهدايا المرسلة' : 'الداعمون'),
        ),
        body: _loading
            ? const Center(child: CircularProgressIndicator())
            : ListView(
                children: [
                  if (!widget.sentOnly) ...[
                    _podium(),
                    if (_supporters.isEmpty)
                      Padding(
                        padding: const EdgeInsets.all(24),
                        child: Text('لم يتم العثور على اهداء !!',
                            textAlign: TextAlign.center,
                            style: TextStyle(color: HL.textSecondary)),
                      ),
                    for (var i = 0; i < _supporters.length; i++)
                      ListTile(
                        leading: Row(mainAxisSize: MainAxisSize.min, children: [
                          Text('${i + 1}',
                              style: TextStyle(
                                  color: HL.primary,
                                  fontWeight: FontWeight.w900)),
                          const SizedBox(width: 10),
                          _avatar(
                              (_supporters[i]['avatar'] ?? '').toString(), 44),
                        ]),
                        title: Text((_supporters[i]['name'] ?? '').toString(),
                            style: TextStyle(color: HL.text)),
                        trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                          Image.asset('assets/gifts/tiger_coin_icon.png',
                              width: 18, height: 18),
                          const SizedBox(width: 4),
                          Text('${_supporters[i]['total'] ?? 0}',
                              style: TextStyle(color: HL.text)),
                        ]),
                      ),
                  ] else ...[
                    if (sent.isEmpty)
                      Padding(
                        padding: const EdgeInsets.all(24),
                        child: Text('لم يتم العثور على اهداء !!',
                            textAlign: TextAlign.center,
                            style: TextStyle(color: HL.textSecondary)),
                      ),
                    for (final log in sent)
                      ListTile(
                        leading: const Icon(Icons.card_giftcard),
                        title: Text(
                            '${log['gift_num'] ?? 1} x أرسل هدية قيمتها ${log['total'] ?? 0} إلى ${log['receiver_name'] ?? ''}',
                            style: TextStyle(color: HL.text)),
                        subtitle: Text((log['gift_name'] ?? '').toString(),
                            style: TextStyle(color: HL.textSecondary)),
                      ),
                  ],
                ],
              ),
      ),
    );
  }
}

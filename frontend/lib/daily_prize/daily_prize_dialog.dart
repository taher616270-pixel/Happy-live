import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';
import '../widgets/centered_notification.dart';

/// Daily Prize 1.4.9 — نافذة «تسجيل الدخول اليومي» كما في ملف
/// الحزمة: «جائزة تسجيل الدخول اليومي»، «سجّلت دخولك {day} يومًا»،
/// شبكة أيام الأسبوع بجائزة كل يوم والمستلَم معلَّم، وزر
/// «استلم جائزة اليوم». تُفتح من قائمة البروفايل وتلقائيًا عند
/// ظهور الرئيسية إن لم تُستلم اليوم.
class DailyPrize {
  static const String menuIcon = '../mobile/lib/src/features/daily_prize/assets/icons/daily_prize.webp';

  static Future<Map<String, dynamic>?> fetch(String apiBase, String accessToken) async {
    try {
      final r = await http.get(Uri.parse('$apiBase/current-day'),
          headers: {'Authorization': 'Bearer $accessToken'}).timeout(const Duration(seconds: 10));
      if (r.statusCode != 200) return null;
      final d = jsonDecode(r.body);
      return d is Map ? Map<String, dynamic>.from(d) : null;
    } catch (_) { return null; }
  }

  static Future<void> show(BuildContext context, {required String apiBase, required String accessToken}) async {
    final data = await fetch(apiBase, accessToken);
    if (data == null || !context.mounted) return;
    await showDialog<void>(context: context,
        builder: (_) => _DailyPrizeDialog(apiBase: apiBase, accessToken: accessToken, data: data));
  }
}

class _DailyPrizeDialog extends StatefulWidget {
  const _DailyPrizeDialog({required this.apiBase, required this.accessToken, required this.data});
  final String apiBase, accessToken;
  final Map<String, dynamic> data;
  @override
  State<_DailyPrizeDialog> createState() => _DailyPrizeDialogState();
}

class _DailyPrizeDialogState extends State<_DailyPrizeDialog> {
  late bool _received = widget.data['is_received'] == true;
  bool _busy = false;

  Future<void> _claim() async {
    setState(() => _busy = true);
    try {
      final r = await http.post(Uri.parse('${widget.apiBase}/receive-daily-prize'),
          headers: {'Authorization': 'Bearer ${widget.accessToken}'}).timeout(const Duration(seconds: 15));
      final d = jsonDecode(r.body);
      if (!mounted) return;
      if (r.statusCode == 200) {
        setState(() => _received = true);
        showCenteredNotification(context,
            const SnackBar(content: Text('لقد حصلت على جائزتك بنجاح')));
      } else {
        showCenteredNotification(context, SnackBar(content: Text(
            '${d is Map ? (d['message'] ?? 'لا توجد هدية متاحة الآن، جرّب مرة أخرى لاحقًا.') : 'لا توجد هدية متاحة الآن، جرّب مرة أخرى لاحقًا.'}')));
      }
    } catch (_) {
      if (mounted) {
        showCenteredNotification(context,
            const SnackBar(content: Text('لا توجد هدية متاحة الآن، جرّب مرة أخرى لاحقًا.')));
      }
    }
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) {
    final gifts = [for (final e in (widget.data['gift'] as List? ?? const [])) Map<String, dynamic>.from(e as Map)];
    final currentDay = (widget.data['current_day'] as num?)?.toInt() ?? 1;
    final todayOrder = ((currentDay - 1) % 7) + 1;
    return Directionality(
      textDirection: TextDirection.rtl,
      child: AlertDialog(
        backgroundColor: HL.card,
        title: Column(children: [
          Image.asset(DailyPrize.menuIcon, width: 56, height: 56,
              errorBuilder: (_, __, ___) => Icon(Icons.card_giftcard_rounded, size: 48, color: HL.primary)),
          const SizedBox(height: 8),
          Text('جائزة تسجيل الدخول اليومي',
              style: TextStyle(color: HL.text, fontWeight: FontWeight.w900, fontSize: 17)),
          const SizedBox(height: 4),
          Text('سجّلت دخولك $currentDay يومًا',
              style: TextStyle(color: HL.textSecondary, fontSize: 13)),
        ]),
        content: gifts.isEmpty
            ? Text('لا توجد هدية متاحة الآن، جرّب مرة أخرى لاحقًا.',
                style: TextStyle(color: HL.textSecondary))
            : Wrap(spacing: 8, runSpacing: 8, alignment: WrapAlignment.center, children: [
                for (final g in gifts)
                  Container(
                    width: 72, padding: const EdgeInsets.symmetric(vertical: 10),
                    decoration: BoxDecoration(
                      color: (g['order'] as num).toInt() == todayOrder ? HL.surfaceAlt : HL.background,
                      borderRadius: BorderRadius.circular(14),
                      border: Border.all(color: (g['order'] as num).toInt() == todayOrder ? HL.primary : HL.border),
                    ),
                    child: Column(children: [
                      Icon(
                        _received && (g['order'] as num).toInt() <= todayOrder
                            ? Icons.check_circle_rounded : Icons.monetization_on_rounded,
                        color: HL.primary, size: 26),
                      const SizedBox(height: 4),
                      Text('${g['dayLabel'] ?? ''}', style: TextStyle(color: HL.textSecondary, fontSize: 11)),
                      Text('${g['amount']} كوينز',
                          style: TextStyle(color: HL.text, fontWeight: FontWeight.w800, fontSize: 12)),
                    ]),
                  ),
              ]),
        actions: [
          TextButton(onPressed: () => Navigator.of(context).pop(),
              child: Text('إغلاق', style: TextStyle(color: HL.textSecondary))),
          FilledButton(
            onPressed: _received || _busy || gifts.isEmpty ? null : _claim,
            child: Text(_received ? 'استلمت الهدية بالفعل، جرّب في يوم آخر.' : 'استلم جائزة اليوم'),
          ),
        ],
      ),
    );
  }
}

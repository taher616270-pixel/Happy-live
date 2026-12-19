import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';
import '../widgets/happy_network_image.dart';

/// Ranking 1.8.0 — صفحة «تصنيف» كما في ملف الحزمة: تابات
/// جاذبية/ثراء/هدايا الحظ/الألعاب، فترات كل ساعة/يومى/اسبوعي/شهري،
/// منصة TOP1/TOP2/TOP3 بإطارات الحزمة (أو المرفوعة من اللوحة)، ثم
/// الصفوف وصف «مجموعي». أشكال الثيم ranking.board: كلاسيكي/موحّد/
/// نادي ستار (naddy بأصوله). الدرجة لصاحبها فقط كما في الحزمة.
class RankScreen extends StatefulWidget {
  const RankScreen({super.key, required this.accessToken, this.initialClass = 1, this.apiBase = const String.fromEnvironment('HAPPY_LIVE_API_BASE', defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1')});
  final String accessToken;
  final int initialClass;
  final String apiBase;
  @override
  State<RankScreen> createState() => _RankScreenState();
}

class _RankScreenState extends State<RankScreen> {
  static const _sections = [(1, 'جاذبية'), (2, 'ثراء'), (4, 'هدايا الحظ'), (6, 'الألعاب')];
  static const _periods = [(0, 'كل ساعة'), (1, 'يومى'), (2, 'اسبوعي'), (3, 'شهري')];
  late int _cls = widget.initialClass;
  int _type = 1;
  List<Map<String, dynamic>> _rows = const [];
  Map<String, dynamic> _frames = const {};
  int? _myRank;
  int _myScore = 0;
  bool _loading = true;

  String get _sectionId => switch (_cls) { 2 => 'wealth', 4 => 'lucky', 6 => 'games', _ => 'charm' };

  @override
  void initState() { super.initState(); _load(); }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final r = await http.post(Uri.parse('${widget.apiBase}/ranking'),
          headers: {'Authorization': 'Bearer ${widget.accessToken}', 'Content-Type': 'application/json'},
          body: jsonEncode({'class': _cls, 'type': _type})).timeout(const Duration(seconds: 15));
      final d = jsonDecode(r.body);
      if (d is Map && mounted) {
        setState(() {
          _rows = [for (final e in (d['rows'] as List? ?? const [])) Map<String, dynamic>.from(e as Map)];
          _frames = Map<String, dynamic>.from(d['frames'] as Map? ?? const {});
          _myRank = (d['myRank'] as num?)?.toInt();
          _myScore = (d['myScore'] as num?)?.toInt() ?? 0;
        });
      }
    } catch (_) { /* تبقى القائمة كما هي */ }
    if (mounted) setState(() => _loading = false);
  }

  String get _emptyText => switch (_type) {
        0 => 'لا يوجد متصدرون لهذه الساعة حتى الآن!',
        2 => 'لا يوجد مستخدمون متصدرون هذا الأسبوع حتى الآن!',
        3 => 'لا يوجد مستخدمون متصدرون هذا الشهر حتى الآن!',
        _ => 'لا يوجد مستخدمون متصدرون اليوم حتى الآن!',
      };

  Widget _frameArt(int rank, double size) {
    final uploaded = '${_frames['$_sectionId.frame$rank'] ?? ''}';
    if (uploaded.isNotEmpty) return HappyNetworkImage(uploaded, width: size, height: size, fit: BoxFit.contain);
    final look = HL.look('ranking.board');
    final asset = look == 'naddy'
        ? '../mobile/lib/src/features/ranking/assets/images/naddy_frame_$rank.webp'
        : '../mobile/lib/src/features/ranking/assets/images/frame (${rank == 1 ? 9 : rank == 2 ? 10 : 11}).webp';
    return Image.asset(asset, width: size, height: size, fit: BoxFit.contain,
        errorBuilder: (_, __, ___) => Icon(Icons.emoji_events_rounded, size: size * .6, color: HL.primary));
  }

  Widget _podium() {
    if (_rows.isEmpty) return const SizedBox.shrink();
    final order = [if (_rows.length > 1) 1, 0, if (_rows.length > 2) 2];
    final bg = '${_frames['$_sectionId.bg'] ?? ''}';
    return Container(
      margin: const EdgeInsets.symmetric(horizontal: 14),
      padding: const EdgeInsets.symmetric(vertical: 16),
      decoration: BoxDecoration(borderRadius: BorderRadius.circular(20), color: HL.card, border: Border.all(color: HL.border),
          image: bg.isEmpty ? null : DecorationImage(image: NetworkImage(bg), fit: BoxFit.cover, opacity: .35)),
      child: Row(mainAxisAlignment: MainAxisAlignment.spaceEvenly, crossAxisAlignment: CrossAxisAlignment.end, children: [
        for (final i in order)
          Column(mainAxisSize: MainAxisSize.min, children: [
            _frameArt(i + 1, i == 0 ? 92 : 72),
            const SizedBox(height: 6),
            HappyNetworkAvatar(url: '${_rows[i]['avatarUrl'] ?? ''}', size: i == 0 ? 56 : 44,
                backgroundColor: HL.secondary,
                fallback: Text('${_rows[i]['name']}'.characters.first, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w900))),
            const SizedBox(height: 4),
            SizedBox(width: 92, child: Text('${_rows[i]['name']}', maxLines: 1, overflow: TextOverflow.ellipsis,
                textAlign: TextAlign.center, style: TextStyle(color: HL.text, fontWeight: FontWeight.w800, fontSize: 13))),
            Text('TOP${i + 1}', style: TextStyle(color: HL.primary, fontWeight: FontWeight.w900, fontSize: 12)),
          ]),
      ]),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        appBar: AppBar(backgroundColor: HL.background, elevation: 0,
            title: Text('تصنيف', style: TextStyle(color: HL.text, fontWeight: FontWeight.w900)),
            iconTheme: IconThemeData(color: HL.text)),
        body: Column(children: [
          SingleChildScrollView(scrollDirection: Axis.horizontal, padding: const EdgeInsets.symmetric(horizontal: 14),
            child: Row(children: [
              for (final (cls, label) in _sections)
                Padding(padding: const EdgeInsetsDirectional.only(end: 8),
                  child: ChoiceChip(label: Text(label), selected: _cls == cls,
                      onSelected: (_) { _cls = cls; _load(); })),
            ])),
          const SizedBox(height: 8),
          Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            for (final (type, label) in _periods)
              Padding(padding: const EdgeInsets.symmetric(horizontal: 4),
                child: ChoiceChip(label: Text(label), selected: _type == type,
                    onSelected: (_) { _type = type; _load(); })),
          ]),
          const SizedBox(height: 12),
          Expanded(child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _rows.isEmpty
                  ? Center(child: Padding(padding: const EdgeInsets.all(24),
                      child: Column(mainAxisSize: MainAxisSize.min, children: [
                        Text(_emptyText, textAlign: TextAlign.center,
                            style: TextStyle(color: HL.text, fontWeight: FontWeight.w800)),
                        const SizedBox(height: 6),
                        Text('ستظهر الأسماء هنا حالما تبدأ المنافسة.',
                            style: TextStyle(color: HL.textSecondary)),
                      ])))
                  : ListView(padding: const EdgeInsets.only(bottom: 16), children: [
                      _podium(),
                      const SizedBox(height: 12),
                      if (_rows.length <= 3)
                        Padding(padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                            child: Text('لا يوجد غيرهم بعد', style: TextStyle(color: HL.textSecondary))),
                      for (var i = 3; i < _rows.length; i++)
                        ListTile(
                          leading: Text('${i + 1}', style: TextStyle(color: HL.text, fontWeight: FontWeight.w900)),
                          title: Text('${_rows[i]['name']}', style: TextStyle(color: HL.text, fontWeight: FontWeight.w700)),
                          subtitle: (_rows[i]['gapToAbove'] as num? ?? 0) > 0
                              ? Text('للتجاوز: ${_rows[i]['gapToAbove']}', style: TextStyle(color: HL.textSecondary, fontSize: 12))
                              : null,
                          trailing: _rows[i]['score'] == null ? null
                              : Text('${_rows[i]['score']}', style: TextStyle(color: HL.primary, fontWeight: FontWeight.w900)),
                        ),
                    ])),
          Container(
            margin: const EdgeInsets.fromLTRB(14, 0, 14, 14),
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
            decoration: BoxDecoration(color: HL.card, borderRadius: BorderRadius.circular(16), border: Border.all(color: HL.border)),
            child: Row(children: [
              Text('مجموعي', style: TextStyle(color: HL.text, fontWeight: FontWeight.w900)),
              const Spacer(),
              Text(_myRank == null ? 'لم يتم ترتيبك بعد' : '#$_myRank · $_myScore',
                  style: TextStyle(color: HL.primary, fontWeight: FontWeight.w800)),
            ]),
          ),
        ]),
      ),
    );
  }
}

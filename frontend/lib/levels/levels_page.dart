import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';
import '../widgets/happy_network_image.dart';
import 'level_badges_art.dart';

/// شاشة المستوى بشكل حزمة levels 2.22.1 الأصلية تمامًا (level_page.dart):
/// عنوان «المستوى»، تبويبا الثراء/الجاذبية داخل
/// الترويسة، بطاقة المستوى بلون التطبيق مع الصورة وشريط التقدم ورقمي
/// الخبرة، ثم وصف السلم وجدول أيقونات المستوى (المستوى | أيقونات
/// المستوى) بصفوف النطاقات. الثراء خبرة الإرسال والجاذبية خبرة الاستلام
/// منفصلتين كما في المصدر، وكل الأرقام من قاعدة البيانات — لا بيانات
/// وهمية عند تأخر الخادم: تظهر حالة «لا توجد مستويات متاحة» الأصلية.
/// المسار الأصلي: /level_screen (levels_routes.dart).
class LevelsPage extends StatefulWidget {
  const LevelsPage({
    super.key,
    required this.accessToken,
    this.name = '',
    this.avatarUrl = '',
    this.initialTab = 0,
    this.apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
    ),
  });

  final String accessToken;
  final String name;
  final String avatarUrl;
  final int initialTab;
  final String apiBase;

  @override
  State<LevelsPage> createState() => _LevelsPageState();
}

class _LevelsPageState extends State<LevelsPage>
    with SingleTickerProviderStateMixin {
  late final TabController _tabs = TabController(
      length: 3, vsync: this, initialIndex: widget.initialTab.clamp(0, 2));
  bool _loading = true;
  String? _error;
  Map<String, dynamic> _level = {};
  List<Map<String, dynamic>> _senderBadges = const [];
  List<Map<String, dynamic>> _receiverBadges = const [];
  List<Map<String, dynamic>> _chargeBadges = const [];

  Map<String, String> get _headers => {
        'Authorization': 'Bearer ${widget.accessToken}',
        'Content-Type': 'application/json',
      };

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _tabs.dispose();
    super.dispose();
  }

  Future<Map<String, dynamic>> _get(String path) async {
    final response = await http
        .get(Uri.parse('${widget.apiBase}$path'), headers: _headers)
        .timeout(const Duration(seconds: 15));
    final decoded = jsonDecode(response.body);
    if (response.statusCode != 200 || decoded is! Map || decoded['ok'] != true) {
      throw Exception(decoded is Map
          ? (decoded['message'] ?? decoded['error'] ?? 'لا توجد مستويات متاحة')
              .toString()
          : 'لا توجد مستويات متاحة');
    }
    return Map<String, dynamic>.from(decoded);
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      // Original endpoints: user-levels + levels/badges (levels_end_points.dart).
      final me = await _get('/user-levels');
      final badges = await _get('/levels/badges');
      List<Map<String, dynamic>> rows(dynamic value) =>
          (value as List? ?? const [])
              .whereType<Map>()
              .map((e) => Map<String, dynamic>.from(e))
              .toList(growable: false);
      if (!mounted) return;
      setState(() {
        _level = me['level'] is Map
            ? Map<String, dynamic>.from(me['level'] as Map)
            : {};
        _senderBadges = rows(badges['sender']);
        _receiverBadges = rows(badges['reciver'] ?? badges['receiver']);
        _chargeBadges = rows(badges['charge']);
        _loading = false;
      });
    } catch (e) {
      if (mounted) {
        setState(() {
          _loading = false;
          _error = e.toString().replaceFirst('Exception: ', '');
        });
      }
    }
  }

  int _num(String key) => (_level[key] as num?)?.toInt() ?? 0;
  double _dbl(String key) => (_level[key] as num?)?.toDouble() ?? 0;

  /// formatExp of the source: whole numbers without ".0".
  String _formatExp(num value) =>
      value == value.truncate() ? value.truncate().toString() : '$value';

  Widget _card({
    required String title,
    required int level,
    required int nextLevel,
    required int exp,
    required int remaining,
    required double progress,
  }) {
    final card = HL.primary;
    final ink = HL.onPrimary;
    return Padding(
      padding: const EdgeInsets.all(25),
      child: Container(
        key: const ValueKey('level_card'),
        clipBehavior: Clip.antiAlias,
        width: double.infinity,
        constraints: const BoxConstraints(minHeight: 180),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(10),
          border: Border.all(color: ink.withOpacity(.3)),
          color: card,
        ),
        child: Stack(
          children: [
            PositionedDirectional(
              top: 0,
              end: 5,
              child: ColorFiltered(
                colorFilter:
                    ColorFilter.mode(ink.withOpacity(.1), BlendMode.srcIn),
                child: Image.asset(
                    '../mobile/lib/src/features/levels/assets/icons/levels.webp',
                    width: 130,
                    fit: BoxFit.fill),
              ),
            ),
            Padding(
              padding: const EdgeInsets.all(8),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Container(
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          border: Border.all(color: ink, width: 2),
                        ),
                        child: HappyNetworkAvatar(
                          url: widget.avatarUrl,
                          size: 55,
                          fallback: Text(
                            widget.name.isEmpty
                                ? '؟'
                                : widget.name.characters.first,
                            style: TextStyle(
                                color: ink,
                                fontSize: 22,
                                fontWeight: FontWeight.w900),
                          ),
                        ),
                      ),
                      const SizedBox(width: 5),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('$title $level',
                                style: TextStyle(
                                    color: ink,
                                    fontSize: 18,
                                    fontWeight: FontWeight.w800)),
                            const SizedBox(height: 7),
                            SizedBox(
                              width: 250,
                              child: ClipRRect(
                                borderRadius: BorderRadius.circular(6),
                                child: LinearProgressIndicator(
                                  key: const ValueKey('level_card_bar'),
                                  value: progress.clamp(0, 1).toDouble(),
                                  minHeight: 6,
                                  color: ink,
                                  backgroundColor: ink.withOpacity(.3),
                                ),
                              ),
                            ),
                            SizedBox(
                              width: 250,
                              child: Row(
                                mainAxisAlignment:
                                    MainAxisAlignment.spaceBetween,
                                children: [
                                  Text('المستوى $level',
                                      style:
                                          TextStyle(color: ink, fontSize: 15)),
                                  Text('المستوى $nextLevel',
                                      style:
                                          TextStyle(color: ink, fontSize: 15)),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 10),
                  Container(
                    key: const ValueKey('level_card_panel'),
                    constraints: const BoxConstraints(minHeight: 80),
                    alignment: Alignment.center,
                    padding: const EdgeInsets.all(10),
                    decoration: BoxDecoration(
                      color:
                          Color.alphaBlend(Colors.black.withOpacity(.1), card),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Expanded(
                            child: _figure(
                                ink, _formatExp(exp), 'الخبرة الحالية')),
                        Container(
                          height: 40,
                          width: 1,
                          decoration: BoxDecoration(
                            color: ink.withOpacity(.6),
                            borderRadius: BorderRadius.circular(5),
                          ),
                        ),
                        Expanded(
                            child: _figure(ink, _formatExp(remaining),
                                'الخبرة للمستوى التالي')),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _figure(Color ink, String value, String caption) {
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Text(value,
            textAlign: TextAlign.center,
            style: TextStyle(
                color: ink, fontSize: 15, fontWeight: FontWeight.w800)),
        const SizedBox(height: 8),
        Text(caption,
            textAlign: TextAlign.center,
            style: TextStyle(color: ink, fontSize: 12)),
      ],
    );
  }

  /// LevelIconsTable of the source: header row (المستوى | أيقونات المستوى),
  /// then a striped row per range with its icon (70x25).
  Widget _iconsTable(List<Map<String, dynamic>> rows, String side) {
    final ink = HL.text;
    return Container(
      margin: const EdgeInsets.symmetric(horizontal: 16),
      decoration: BoxDecoration(
        color: HL.card,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: HL.border),
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            padding: const EdgeInsets.symmetric(vertical: 16),
            color: HL.surfaceAlt,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceAround,
              children: [
                Text('المستوى',
                    style: TextStyle(color: ink, fontWeight: FontWeight.w600)),
                Text('أيقونات المستوى',
                    style: TextStyle(color: ink, fontWeight: FontWeight.w600)),
              ],
            ),
          ),
          for (final (index, row) in rows.indexed)
            Container(
              padding:
                  const EdgeInsets.symmetric(vertical: 12, horizontal: 20),
              color: index.isEven ? HL.card : HL.surfaceAlt,
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceAround,
                children: [
                  Text(
                      row['minlevel'] == row['maxlevel']
                          ? '${row['minlevel'] ?? ''}'
                          : '${row['minlevel'] ?? ''}-${row['maxlevel'] ?? ''}',
                      style: TextStyle(color: ink, fontSize: 16)),
                  _badgeImage(row, side),
                ],
              ),
            ),
        ],
      ),
    );
  }

  Widget _badgeImage(Map<String, dynamic> badge, String side) {
    final icon = (badge['badge'] ?? badge['icon'] ?? '').toString();
    // badge:<decade> in level_tiers.img: Taher's badge plates
    // (Lv.10..Lv.90) extracted from his «أيقونات المستوى» image.
    if (icon.startsWith('badge:')) {
      final parts = icon.split(':');
      final decade = int.tryParse(parts.last) ?? 0;
      final badgeSide = parts.length > 2 ? parts[1] : side;
      return LevelBadgeArt(level: decade, side: badgeSide);
    }
    if (icon.startsWith('http')) {
      return Image.network(icon,
          width: 70,
          height: 25,
          fit: BoxFit.contain,
          errorBuilder: (_, __, ___) =>
              const SizedBox(width: 70, height: 25));
    }
    // No picture uploaded for this tier: Taher's decade plate for
    // the range (Lv.10..Lv.90), empty below Lv.10.
    final maxLevel = (badge['maxlevel'] as num?)?.toInt() ?? 0;
    return LevelBadgeArt(level: maxLevel, side: side);
  }

  /// LevelLadderView of the source: card, description, icons table.
  Widget _ladderView({
    required Widget card,
    required String descriptionTitle,
    required String description,
    required List<Map<String, dynamic>> rows,
    required String side,
  }) {
    return RefreshIndicator(
      onRefresh: _load,
      child: SingleChildScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        child: Column(
          children: [
            card,
            Padding(
              padding: const EdgeInsets.all(10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(descriptionTitle,
                      style: TextStyle(
                          color: HL.text,
                          fontSize: 15,
                          fontWeight: FontWeight.w600)),
                  const SizedBox(height: 10),
                  Text(description,
                      style: TextStyle(color: HL.textSecondary, fontSize: 15)),
                ],
              ),
            ),
            const SizedBox(height: 20),
            _iconsTable(rows, side),
            const SizedBox(height: 20),
          ],
        ),
      ),
    );
  }

  Widget _tabBody(int index) {
    // sender = wealth (الثراء, type 2), reciever = charm (الجاذبية,
    // type 1). The charge ladder is the levels_charge addon, not in
    // this file, so it has no tab here. Ladders start at level 0 with
    // zero exp; level 1 is a step above zero (500 until the admin
    // changes the tiers in the dashboard).
    final wealth = index == 0;
    final charge = index == 2;
    final prefix = wealth ? 'sender' : charge ? 'charge' : 'receiver';
    final level = _num('${prefix}Level');
    final nextLevel = _num('${prefix}NextLevel');
    final exp = _num('${prefix}Exp');
    final remaining = _num('${prefix}Remaining');
    final progress = _dbl('${prefix}Progress');
    final rows = wealth ? _senderBadges : charge ? _chargeBadges : _receiverBadges;
    if (rows.isEmpty) {
      // Installed empty: no ladder yet, level 0 and an empty badge.
      return RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: [
            _card(
              title: wealth ? 'مستوى الثراء' : charge ? 'مستوى الشحن' : 'مستوى الجاذبية',
              level: level,
              nextLevel: nextLevel,
              exp: exp,
              remaining: remaining,
              progress: progress,
            ),
            Padding(
              padding: const EdgeInsets.all(24),
              child: Column(
                children: [
                  Text('لا توجد مستويات متاحة',
                      style: TextStyle(
                          color: HL.text,
                          fontSize: 17,
                          fontWeight: FontWeight.w800)),
                  const SizedBox(height: 6),
                  Text(
                      'لم نتمكن من العثور على أي مستويات. يرجى المحاولة مرة أخرى لاحقًا.',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: HL.textSecondary)),
                ],
              ),
            ),
          ],
        ),
      );
    }
    return _ladderView(
      card: _card(
        title: wealth ? 'مستوى الثراء' : charge ? 'مستوى الشحن' : 'مستوى الجاذبية',
        level: level,
        nextLevel: nextLevel,
        exp: exp,
        remaining: remaining,
        progress: progress,
      ),
      descriptionTitle: wealth ? 'وصف مستوى الثراء' : charge ? 'وصف مستوى الشحن' : 'وصف مستوى الجاذبية',
      description: wealth
          ? 'إرسال الهدايا يزيد خبرة الثراء. ومع ترقية مستواك، سيتغير لون أيقونة مستواك وفقًا لذلك.'
          : charge
              ? 'الشحن يزيد خبرة الشحن. ومع ترقية مستواك، سيتغير لون أيقونة مستواك وفقًا لذلك.'
              : 'استلام الهدايا يزيد خبرة الجاذبية. ومع ترقية مستواك، سيتغير لون أيقونة مستواك وفقًا لذلك.',
      rows: rows,
      side: wealth ? 'sender' : charge ? 'charge' : 'receiver',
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
          title: const Text('المستوى',
              style: TextStyle(fontWeight: FontWeight.w900)),
          bottom: TabBar(
            controller: _tabs,
            labelColor: HL.primary,
            unselectedLabelColor: HL.textSecondary,
            indicatorColor: HL.primary,
            tabs: const [
              Tab(text: 'الثراء'),
              Tab(text: 'الجاذبية'),
              Tab(text: 'الشحن'),
            ],
          ),
        ),
        body: _loading
            ? const Center(child: CircularProgressIndicator())
            : _error != null
                ? Center(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Image.asset(
                              '../mobile/lib/src/features/levels/assets/icons/levels.webp',
                              width: 72,
                              height: 54),
                          const SizedBox(height: 14),
                          Text('لا توجد مستويات متاحة',
                              style: TextStyle(
                                  color: HL.text,
                                  fontSize: 17,
                                  fontWeight: FontWeight.w800)),
                          const SizedBox(height: 6),
                          Text(
                              'لم نتمكن من العثور على أي مستويات. يرجى المحاولة مرة أخرى لاحقًا.',
                              textAlign: TextAlign.center,
                              style: TextStyle(color: HL.textSecondary)),
                          const SizedBox(height: 12),
                          OutlinedButton(
                              onPressed: _load,
                              child: const Text('حاول مرة أخرى')),
                        ],
                      ),
                    ),
                  )
                : TabBarView(
                    controller: _tabs,
                    children: [_tabBody(0), _tabBody(1), _tabBody(2)],
                  ),
      ),
    );
  }
}

/// شارة مستوى صغيرة كما في الحزمة (Lv.{level}).
class LevelChip extends StatelessWidget {
  const LevelChip({super.key, required this.level, this.color, this.side = 'sender'});
  final int level;
  final String side;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    // Beside the name the badge plate itself shows (Lv.10..Lv.90).
    if (levelBadgeDecade(level) != null) {
      return LevelBadgeArt(level: level, side: side, width: 56, height: 20);
    }
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
      decoration: BoxDecoration(
        gradient: LinearGradient(colors: [
          color ?? HL.primary,
          (color ?? HL.primary).withOpacity(.75)
        ]),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Image.asset(
              '../mobile/lib/src/features/levels/assets/icons/levels.webp',
              width: 16,
              height: 12),
          const SizedBox(width: 4),
          Text('Lv.$level',
              style: TextStyle(
                  color: HL.onPrimary,
                  fontSize: 11,
                  fontWeight: FontWeight.w900)),
        ],
      ),
    );
  }
}

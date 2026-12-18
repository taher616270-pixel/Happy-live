import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';
import '../widgets/happy_network_image.dart';

/// شاشة المستويات بشكل حزمة المستويات الأصلية: تبويبات الثراء/الجاذبية/الشحن،
/// بطاقة المستوى بلون التطبيق مع الصورة وشريط التقدم ورقمي الخبرة،
/// ثم سلم المستويات والشارات والوصف. البيانات من عقد Worker للمستويات.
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
  late final TabController _tabs =
      TabController(length: 3, vsync: this, initialIndex: widget.initialTab.clamp(0, 2));
  bool _loading = true;
  String? _error;
  Map<String, dynamic> _level = {};
  List<Map<String, dynamic>> _badges = const [];
  List<Map<String, dynamic>> _ladder = const [];
  List<Map<String, dynamic>> _chargeLadder = const [];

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
      final me = await _get('/levels/me');
      final ladder = await _get('/levels/ladder');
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
        _badges = rows(me['badges']);
        _ladder = rows(ladder['levels']);
        _chargeLadder = rows(ladder['chargeLevels']);
        _loading = false;
      });
    } catch (e) {
      if (mounted) {
        setState(() {
          _loading = false;
          _error = e.toString().replaceFirst('Exception: ', '');
          // الشاشة تفتح دائمًا بشكلها الكامل حتى لو تأخر الخادم.
          if (_level.isEmpty) {
            _level = {
              'level': 1, 'exp': 0, 'nextLevelExp': 100,
              'chargeLevel': 1, 'chargeExp': 0, 'chargeNextLevelExp': 100,
              'progress': 0,
            };
          }
          if (_ladder.isEmpty) {
            _ladder = [
              for (var i = 1; i <= 30; i++)
                {'level': i, 'expRequired': i * i * 100},
            ];
            _chargeLadder = _ladder;
          }
          if (_badges.isEmpty) {
            _badges = [
              for (var i = 1; i <= 30; i += 5)
                {'level': i, 'name': 'Lv.$i', 'earned': i <= 1},
            ];
          }
        });
      }
    }
  }

  int _num(String key) => (_level[key] as num?)?.toInt() ?? 0;

  Widget _card({
    required String title,
    required int level,
    required int exp,
    required int nextExp,
    required double progress,
  }) {
    final card = HL.primary;
    final ink = HL.onPrimary;
    final remaining = (nextExp - exp).clamp(0, 1 << 62);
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
                colorFilter: ColorFilter.mode(
                    ink.withOpacity(.1), BlendMode.srcIn),
                child: Image.asset('../mobile/lib/src/features/levels/assets/icons/levels.webp',
                    width: 130, fit: BoxFit.fill),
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
                                  Text('المستوى ${level + 1}',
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
                      color: Color.alphaBlend(
                          Colors.black.withOpacity(.1), card),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Expanded(child: _figure(ink, '$exp', 'الخبرة الحالية')),
                        Container(
                          height: 40,
                          width: 1,
                          decoration: BoxDecoration(
                            color: ink.withOpacity(.6),
                            borderRadius: BorderRadius.circular(5),
                          ),
                        ),
                        Expanded(
                            child: _figure(
                                ink, '$remaining', 'الخبرة للمستوى التالي')),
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

  Widget _badgeImage(Map<String, dynamic> badge) {
    final icon = (badge['icon'] ?? '').toString();
    if (icon.startsWith('http')) {
      return Image.network(icon,
          width: 40,
          height: 30,
          fit: BoxFit.contain,
          errorBuilder: (_, __, ___) =>
              Image.asset('../mobile/lib/src/features/levels/assets/icons/levels.webp', width: 40, height: 30));
    }
    return Image.asset('../mobile/lib/src/features/levels/assets/icons/levels.webp',
        width: 40, height: 30, fit: BoxFit.contain);
  }

  void _badgeSheet(Map<String, dynamic> badge) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: HL.surface,
      shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(24))),
      builder: (_) => Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            _badgeImage(badge),
            const SizedBox(height: 12),
            Text((badge['name'] ?? 'Lv.${badge['level'] ?? ''}').toString(),
                style: TextStyle(
                    color: HL.text, fontSize: 18, fontWeight: FontWeight.w900)),
            const SizedBox(height: 6),
            Text(
                badge['earned'] == true
                    ? 'حصلت على هذا الوسام'
                    : 'يُفتح هذا الوسام عند الوصول إلى المستوى ${badge['level'] ?? ''}',
                style: TextStyle(color: HL.textSecondary)),
            const SizedBox(height: 16),
            FilledButton(
                onPressed: () => Navigator.of(context).pop(),
                child: const Text('حسنًا')),
          ],
        ),
      ),
    );
  }

  Widget _ladderView({
    required List<Map<String, dynamic>> rows,
    required String descriptionTitle,
    required String description,
  }) {
    return ListView(
      physics: const AlwaysScrollableScrollPhysics(),
      children: [
        if (_badges.isNotEmpty) ...[
          Padding(
            padding: const EdgeInsets.fromLTRB(25, 4, 25, 8),
            child: Text('أيقونات المستوى',
                style: TextStyle(
                    color: HL.text,
                    fontSize: 16,
                    fontWeight: FontWeight.w800)),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 25),
            child: Wrap(
              spacing: 14,
              runSpacing: 12,
              children: [
                for (final badge in _badges)
                  GestureDetector(
                    onTap: () => _badgeSheet(badge),
                    behavior: HitTestBehavior.opaque,
                    child: Opacity(
                    opacity: badge['earned'] == true ? 1 : .35,
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        _badgeImage(badge),
                        const SizedBox(height: 4),
                        Text(
                            (badge['name'] ?? 'Lv.${badge['level'] ?? ''}')
                                .toString(),
                            style: TextStyle(
                                color: HL.textSecondary, fontSize: 11)),
                      ],
                    ),
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 16),
        ],
        for (final row in rows)
          ListTile(
            leading: Image.asset('../mobile/lib/src/features/levels/assets/icons/levels.webp',
                width: 40, height: 30, fit: BoxFit.contain),
            title: Text('المستوى ${row['level'] ?? ''}',
                style: TextStyle(color: HL.text, fontWeight: FontWeight.w700)),
            subtitle: Text(
                'الخبرة المطلوبة: ${row['expRequired'] ?? row['exp'] ?? 0}'
                '${row['reward'] != null ? ' · المكافأة: ${row['reward']}' : ''}',
                style: TextStyle(color: HL.textSecondary)),
            trailing: Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
              decoration: BoxDecoration(
                color: HL.primary,
                borderRadius: BorderRadius.circular(14),
              ),
              child: Text('Lv.${row['level'] ?? ''}',
                  style: TextStyle(
                      color: HL.onPrimary,
                      fontSize: 12,
                      fontWeight: FontWeight.w800)),
            ),
          ),
        Padding(
          padding: const EdgeInsets.all(25),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(descriptionTitle,
                  style: TextStyle(
                      color: HL.text,
                      fontSize: 16,
                      fontWeight: FontWeight.w800)),
              const SizedBox(height: 8),
              Text(description,
                  style: TextStyle(color: HL.textSecondary, height: 1.7)),
            ],
          ),
        ),
      ],
    );
  }

  Widget _tabBody(int index) {
    final wealth = index == 0;
    final charge = index == 2;
    final level = charge ? _num('chargeLevel') : _num('level');
    final exp = charge ? _num('chargeExp') : _num('exp');
    final nextExp = charge ? _num('chargeNextLevelExp') : _num('nextLevelExp');
    final progress = (_level['progress'] as num?)?.toDouble() ??
        (nextExp > 0 ? exp / nextExp : 0);
    return RefreshIndicator(
      onRefresh: _load,
      child: Column(
        children: [
          _card(
            title: charge
                ? 'مستوى الشحن'
                : wealth
                    ? 'مستوى الثراء'
                    : 'مستوى الجاذبية',
            level: level,
            exp: exp,
            nextExp: nextExp,
            progress: progress,
          ),
          Expanded(
            child: _ladderView(
              rows: charge ? _chargeLadder : _ladder,
              descriptionTitle:
                  wealth ? 'وصف مستوى الثراء' : 'وصف مستوى الجاذبية',
              description: wealth
                  ? 'إرسال الهدايا يزيد خبرة الثراء. ومع ترقية مستواك، سيتغير لون أيقونة مستواك وفقًا لذلك.'
                  : 'استلام الهدايا يزيد خبرة الجاذبية. ومع ترقية مستواك، سيتغير لون أيقونة مستواك وفقًا لذلك.',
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
            : _error != null && _ladder.isEmpty
                ? Center(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Image.asset('../mobile/lib/src/features/levels/assets/icons/levels.webp',
                              width: 72, height: 54),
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
  const LevelChip({super.key, required this.level, this.color});
  final int level;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
      decoration: BoxDecoration(
        gradient: LinearGradient(
            colors: [color ?? HL.primary, (color ?? HL.primary).withOpacity(.75)]),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Image.asset('../mobile/lib/src/features/levels/assets/icons/levels.webp', width: 16, height: 12),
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

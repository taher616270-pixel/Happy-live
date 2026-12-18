import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';
import '../widgets/happy_network_image.dart';

/// شاشتا المتجر وحقيبتي بشكل حزمة mall 2.1.136 الأصلية تمامًا: التبويبات
/// الخمسة بترتيبها وأسمائها (فقاعات الدردشة/إطارات/دخول/إطار الملف
/// الشخصي/الوابل)، شبكة منتجات بعمودين، بطاقة بالمدة وأيقونة المعاينة
/// والصورة والاسم والسعر، شريط سفلي بالرصيد وزرّي الإرسال والشراء، وفي
/// حقيبتي زرّا الإرسال والاستخدام/إلغاء الاستخدام. البيانات من قاعدة
/// البيانات عبر عقد Worker للمول (mall/wares وmall/buy وmall/send).
const _mallIcon = '../mobile/lib/src/features/mall/assets/icons/mall.webp';
const _coinIcon = '../mobile/lib/src/features/mall/assets/icons/coin_payment.png';
const _playIcon = '../mobile/lib/src/features/mall/assets/icons/play_circle.png';
const _decorationIcon =
    '../mobile/lib/src/features/mall/assets/icons/ui_icons/ic_decoration.webp';

class _StoreTab {
  const _StoreTab(this.type, this.label, this.emptyTitle, this.emptySub);
  final int type;
  final String label;
  final String emptyTitle;
  final String emptySub;
}

// StoreTab order/names/empty texts exactly as mall 2.1.136 (store_tabs.dart
// + mall_strings.dart + ar.json): bubble 5, frame 4, intro 6, profileFrame
// 28, wabble 12. Routes: /mall_screen and /bag_screen (mall_routes.dart).
const _tabs = <_StoreTab>[
  _StoreTab(5, 'فقاعات الدردشة', 'لا يوجد فقاعات متاحه ',
      'أضف فقاعات إلى مجموعتك، وستظهر هنا.'),
  _StoreTab(4, 'إطارات', 'لا توجد إطارات متاحة',
      'أضف إطارات إلى مجموعتك، وستظهر هنا.'),
  _StoreTab(6, 'دخول', 'لا توجد تأثيرات دخول متاحة',
      'أضف تأثيرات دخول إلى مجموعتك، وستظهر هنا.'),
  _StoreTab(28, 'إطار الملف الشخصي', 'لا توجد إطارات للملف الشخصي الآن',
      'أضف إطارات الملف الشخصي إلى مجموعتك، وستظهر هنا.'),
  _StoreTab(12, 'الوابل', 'لا توجد وابلات متاحة',
      'أضف وابلات إلى مجموعتك وستظهر هنا.'),
];

class _MallApi {
  _MallApi(this.accessToken, this.apiBase);
  final String accessToken;
  final String apiBase;

  Map<String, String> get _headers => {
        'Authorization': 'Bearer $accessToken',
        'Content-Type': 'application/json',
      };

  Future<Map<String, dynamic>> call(String path,
      {String method = 'GET', Map<String, dynamic>? body}) async {
    final uri = Uri.parse('$apiBase$path');
    final response = method == 'POST'
        ? await http
            .post(uri, headers: _headers, body: jsonEncode(body ?? {}))
            .timeout(const Duration(seconds: 15))
        : await http.get(uri, headers: _headers).timeout(
              const Duration(seconds: 15),
            );
    final decoded = jsonDecode(response.body);
    if (response.statusCode < 200 ||
        response.statusCode >= 300 ||
        decoded is! Map ||
        decoded['ok'] != true) {
      throw Exception(decoded is Map
          ? (decoded['message'] ?? decoded['error'] ?? 'تعذر تنفيذ الطلب')
              .toString()
          : 'تعذر تنفيذ الطلب');
    }
    return Map<String, dynamic>.from(decoded);
  }
}

List<Map<String, dynamic>> _rows(dynamic value) =>
    (value as List? ?? const [])
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList(growable: false);

void _toast(BuildContext context, String message) {
  ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(content: Text(message), behavior: SnackBarBehavior.floating),
  );
}

Widget _wareImage(Map<String, dynamic> item, double size) {
  final image = (item['image'] ?? '').toString();
  if (image.startsWith('http')) {
    return HappyNetworkImage(image, width: size, height: size, fit: BoxFit.contain);
  }
  return Image.asset(_decorationIcon, width: size, height: size, fit: BoxFit.contain);
}

String _daysLabel(Map<String, dynamic> item) {
  final days = (item['expire'] as num?)?.toInt() ?? 0;
  if (days <= 0) return 'دائم';
  return '$days يوم';
}

String _bagDurationLabel(Map<String, dynamic> item) {
  final expiresAt = item['expiresAt']?.toString();
  if (expiresAt == null || expiresAt.isEmpty) {
    final days = (item['days'] as num?)?.toInt() ?? 0;
    return days <= 0 ? 'دائم' : 'تبدأ المدة عند أول استخدام ($days يوم)';
  }
  final end = DateTime.tryParse(expiresAt);
  if (end == null) return '';
  final left = end.difference(DateTime.now());
  if (left.inDays >= 30) return '${left.inDays ~/ 30} شهر';
  if (left.inDays >= 1) return '${left.inDays} يوم';
  if (left.inHours >= 1) return '${left.inHours} ساعة';
  return '${left.inMinutes.clamp(0, 59)} دقيقة';
}

Future<void> _preview(
  BuildContext context,
  Map<String, dynamic> item, {
  VoidCallback? onBuy,
}) async {
  final bought = await showGeneralDialog<bool>(
    context: context,
    barrierLabel: '',
    barrierDismissible: true,
    barrierColor: Colors.black.withOpacity(.6),
    transitionDuration: const Duration(milliseconds: 250),
    pageBuilder: (context, _, __) => Material(
      color: Colors.black.withOpacity(.92),
      child: SafeArea(
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              child: Row(
                children: [
                  IconButton(
                    icon: const Icon(Icons.close_rounded, color: Colors.white),
                    onPressed: () => Navigator.of(context).pop(false),
                  ),
                  const Expanded(
                    child: Text(
                      'معاينة قبل الشراء',
                      textAlign: TextAlign.center,
                      style: TextStyle(
                          color: Colors.white,
                          fontSize: 17,
                          fontWeight: FontWeight.w700),
                    ),
                  ),
                  const SizedBox(width: 48),
                ],
              ),
            ),
            const Spacer(),
            _wareImage(item, 220),
            const Spacer(),
            Padding(
              padding: const EdgeInsets.all(20),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Flexible(
                        child: Text(
                          (item['name'] ?? '').toString(),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                              color: Colors.white,
                              fontSize: 17,
                              fontWeight: FontWeight.w700),
                        ),
                      ),
                      if (((item['vipLevel'] as num?)?.toInt() ?? 0) > 0) ...[
                        const SizedBox(width: 8),
                        _VipBadge(level: (item['vipLevel'] as num).toInt()),
                      ],
                    ],
                  ),
                  if (onBuy != null) ...[
                    const SizedBox(height: 12),
                    SizedBox(
                      width: double.infinity,
                      height: 44,
                      child: FilledButton(
                        onPressed: () => Navigator.of(context).pop(true),
                        child: const Text('شراء'),
                      ),
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    ),
  );
  if (bought == true) onBuy?.call();
}

class _VipBadge extends StatelessWidget {
  const _VipBadge({required this.level});
  final int level;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
      decoration: BoxDecoration(
        color: HL.primary,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        'VIP $level',
        style: TextStyle(
            color: HL.onPrimary, fontSize: 11, fontWeight: FontWeight.w800),
      ),
    );
  }
}

/// ورقة اختيار شخص للإرسال، بشكل ورقة الإرسال في الحزمة: بحث في الأعلى
/// وقائمة مستخدمين وزر إرسال لكل مستخدم.
Future<void> _sendSheet(
  BuildContext context,
  _MallApi api,
  Future<void> Function(Map<String, dynamic> user) onSend,
) async {
  await showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: HL.card,
    builder: (sheetContext) {
      final controller = TextEditingController();
      var users = <Map<String, dynamic>>[];
      var searched = false;
      return StatefulBuilder(
        builder: (context, setSheetState) {
          Future<void> search(String value) async {
            final q = value.trim();
            if (q.isEmpty) {
              setSheetState(() {
                users = [];
                searched = false;
              });
              return;
            }
            try {
              final data =
                  await api.call('/mall/users?q=${Uri.encodeQueryComponent(q)}');
              setSheetState(() {
                users = _rows(data['users']);
                searched = true;
              });
            } catch (e) {
              if (context.mounted) {
                _toast(context, e.toString().replaceFirst('Exception: ', ''));
              }
            }
          }

          return SizedBox(
            height: MediaQuery.of(context).size.height * .92,
            child: SafeArea(
              child: Column(
                children: [
                  Padding(
                    padding: const EdgeInsets.all(16),
                    child: TextField(
                      controller: controller,
                      autofocus: true,
                      onChanged: search,
                      onSubmitted: search,
                      decoration: const InputDecoration(
                        hintText: 'ابحث بالاسم أو المعرّف',
                        prefixIcon: Icon(Icons.search),
                        border: OutlineInputBorder(),
                      ),
                    ),
                  ),
                  Expanded(
                    child: users.isEmpty
                        ? Center(
                            child: Column(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Text(
                                  searched
                                      ? 'لا يوجد أحد بهذا المعرّف'
                                      : 'ابحث عن مستخدم للإرسال إليه',
                                  style: TextStyle(
                                      color: HL.text,
                                      fontSize: 16,
                                      fontWeight: FontWeight.w700),
                                ),
                                if (searched)
                                  Padding(
                                    padding: const EdgeInsets.only(top: 6),
                                    child: Text(
                                      'لا يوجد أحد بهذا المعرّف، حاول مرة أخرى لاحقًا',
                                      style: TextStyle(color: HL.textSecondary),
                                    ),
                                  ),
                              ],
                            ),
                          )
                        : ListView.separated(
                            padding: const EdgeInsets.symmetric(vertical: 8),
                            itemCount: users.length,
                            separatorBuilder: (_, __) =>
                                const SizedBox(height: 8),
                            itemBuilder: (context, index) {
                              final user = users[index];
                              return ListTile(
                                leading: HappyNetworkAvatar(
                                  url: (user['avatarUrl'] ?? '').toString(),
                                  size: 44,
                                  fallback: Text(
                                    (user['name'] ?? '؟').toString().isEmpty
                                        ? '؟'
                                        : (user['name'] ?? '؟')
                                            .toString()
                                            .characters
                                            .first,
                                  ),
                                ),
                                title: Text((user['name'] ?? '').toString()),
                                subtitle:
                                    Text('ID: ${user['happyId'] ?? ''}'),
                                trailing: SizedBox(
                                  width: 90,
                                  height: 34,
                                  child: OutlinedButton(
                                    onPressed: () async {
                                      await onSend(user);
                                      if (sheetContext.mounted) {
                                        Navigator.of(sheetContext).pop();
                                      }
                                    },
                                    child: const Text('إرسال'),
                                  ),
                                ),
                              );
                            },
                          ),
                  ),
                ],
              ),
            ),
          );
        },
      );
    },
  );
}

class MallPage extends StatefulWidget {
  const MallPage({
    super.key,
    required this.accessToken,
    this.initialTab = 0,
    this.apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
    ),
  });

  final String accessToken;
  final int initialTab;
  final String apiBase;

  @override
  State<MallPage> createState() => _MallPageState();
}

class _MallPageState extends State<MallPage>
    with SingleTickerProviderStateMixin {
  late final TabController _controller = TabController(
    length: _tabs.length,
    vsync: this,
    initialIndex: widget.initialTab.clamp(0, _tabs.length - 1),
  );
  late final _MallApi _api = _MallApi(widget.accessToken, widget.apiBase);
  final Map<int, List<Map<String, dynamic>>> _wares = {};
  final Map<int, String?> _selected = {};
  int _balance = 0;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _controller.addListener(() {
      if (!_controller.indexIsChanging) _load(_tabs[_controller.index].type);
    });
    _load(_tabs[_controller.index].type);
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _load(int type) async {
    try {
      final data = await _api.call('/mall/wares?type=$type');
      if (!mounted) return;
      setState(() {
        _wares[type] = _rows(data['wares']);
        _balance = (data['balance'] as num?)?.toInt() ?? _balance;
        _selected[type] ??=
            _wares[type]!.isEmpty ? null : _wares[type]!.first['id'].toString();
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _wares[type] ??= const []);
      _toast(context, e.toString().replaceFirst('Exception: ', ''));
    }
  }

  Map<String, dynamic>? _selectedWare(int type) {
    final list = _wares[type] ?? const [];
    for (final ware in list) {
      if (ware['id'].toString() == _selected[type]) return ware;
    }
    return list.isEmpty ? null : list.first;
  }

  Future<void> _buy(Map<String, dynamic> ware) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      final data = await _api.call('/mall/buy', method: 'POST', body: {
        'wareId': ware['id'],
        'idempotencyKey':
            'buy-${ware['id']}-${DateTime.now().millisecondsSinceEpoch}',
      });
      if (!mounted) return;
      setState(() => _balance = (data['balance'] as num?)?.toInt() ?? _balance);
      _toast(context, (data['message'] ?? 'تم الشراء بنجاح').toString());
    } catch (e) {
      if (mounted) _toast(context, e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _send(Map<String, dynamic> ware) async {
    await _sendSheet(context, _api, (user) async {
      try {
        final data = await _api.call('/mall/send', method: 'POST', body: {
          'wareId': ware['id'],
          'recipientId': user['id'],
          'idempotencyKey':
              'send-${ware['id']}-${DateTime.now().millisecondsSinceEpoch}',
        });
        if (!mounted) return;
        setState(
            () => _balance = (data['balance'] as num?)?.toInt() ?? _balance);
        _toast(context, (data['message'] ?? 'تم الإرسال بنجاح').toString());
      } catch (e) {
        if (mounted) {
          _toast(context, e.toString().replaceFirst('Exception: ', ''));
        }
      }
    });
  }

  Widget _productCard(Map<String, dynamic> ware, int type) {
    final selected = _selected[type] == ware['id'].toString();
    final vip = (ware['vipLevel'] as num?)?.toInt() ?? 0;
    return InkWell(
      onTap: () => setState(() => _selected[type] = ware['id'].toString()),
      child: Container(
        margin: const EdgeInsets.all(4),
        decoration: BoxDecoration(
          border: Border.all(
            color: selected ? HL.primary : Colors.transparent,
            width: 2,
          ),
          borderRadius: BorderRadius.circular(14),
          color: HL.card,
        ),
        child: Padding(
          padding: const EdgeInsets.all(8),
          child: Column(
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    _daysLabel(ware),
                    style: TextStyle(color: HL.textSecondary, fontSize: 11),
                  ),
                  if (vip > 0) Flexible(child: _VipBadge(level: vip)),
                  GestureDetector(
                    onTap: () =>
                        _preview(context, ware, onBuy: () => _buy(ware)),
                    child: Image.asset(_playIcon, width: 25),
                  ),
                ],
              ),
              Expanded(child: Center(child: _wareImage(ware, 100))),
              FittedBox(
                child: Text(
                  (ware['name'] ?? '').toString(),
                  style: TextStyle(
                      color: HL.textSecondary,
                      fontSize: 15,
                      fontWeight: FontWeight.w600),
                ),
              ),
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Image.asset(_coinIcon, width: 23, height: 23),
                  const SizedBox(width: 4),
                  Text(
                    '${ware['price'] ?? 0}',
                    style: TextStyle(
                        color: HL.text,
                        fontSize: 15,
                        fontWeight: FontWeight.w700),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _tabBody(_StoreTab tab) {
    final list = _wares[tab.type];
    if (list == null) {
      return const Center(child: CircularProgressIndicator());
    }
    if (list.isEmpty) {
      return RefreshIndicator(
        onRefresh: () => _load(tab.type),
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: [
            SizedBox(height: MediaQuery.of(context).size.height * .22),
            Image.asset(_mallIcon, width: 72, height: 72),
            const SizedBox(height: 14),
            Text(
              tab.emptyTitle,
              textAlign: TextAlign.center,
              style: TextStyle(
                  color: HL.text, fontSize: 17, fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: 6),
            Text(
              'لا يوجد شيء للبيع هنا الآن. تحقق لاحقًا.',
              textAlign: TextAlign.center,
              style: TextStyle(color: HL.textSecondary),
            ),
          ],
        ),
      );
    }
    final selected = _selectedWare(tab.type);
    return Column(
      children: [
        Expanded(
          child: RefreshIndicator(
            onRefresh: () => _load(tab.type),
            child: GridView.builder(
              padding: const EdgeInsets.symmetric(horizontal: 8),
              itemCount: list.length,
              gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                crossAxisCount: 2,
                childAspectRatio: .88,
                mainAxisSpacing: 8,
                crossAxisSpacing: 8,
              ),
              itemBuilder: (context, index) =>
                  _productCard(list[index], tab.type),
            ),
          ),
        ),
        Container(
          width: double.infinity,
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(10),
            color: HL.card,
          ),
          child: Row(
            children: [
              Image.asset(_coinIcon, width: 20, height: 20),
              const SizedBox(width: 6),
              Text(
                '$_balance',
                style: TextStyle(
                    color: HL.text, fontSize: 15, fontWeight: FontWeight.w600),
              ),
              const Spacer(),
              Expanded(
                child: SizedBox(
                  height: 36,
                  child: OutlinedButton(
                    onPressed:
                        selected == null || _busy ? null : () => _send(selected),
                    child: const Text('إرسال'),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: SizedBox(
                  height: 36,
                  child: FilledButton(
                    onPressed:
                        selected == null || _busy ? null : () => _buy(selected),
                    child: _busy
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : const Text('شراء'),
                  ),
                ),
              ),
            ],
          ),
        ),
      ],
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
          title: const Text('المتجر'),
          actions: [
            TextButton(
              onPressed: () {
                Navigator.of(context).push(MaterialPageRoute<void>(
                  builder: (_) => BagPage(
                    accessToken: widget.accessToken,
                    apiBase: widget.apiBase,
                  ),
                ));
              },
              child: const Text('حقيبتي'),
            ),
          ],
        ),
        body: Column(
          children: [
            TabBar(
              controller: _controller,
              isScrollable: true,
              tabs: [
                for (final tab in _tabs)
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 8),
                    child: Text(tab.label),
                  ),
              ],
            ),
            const SizedBox(height: 4),
            Expanded(
              child: TabBarView(
                controller: _controller,
                children: [for (final tab in _tabs) _tabBody(tab)],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class BagPage extends StatefulWidget {
  const BagPage({
    super.key,
    required this.accessToken,
    this.apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
    ),
  });

  final String accessToken;
  final String apiBase;

  @override
  State<BagPage> createState() => _BagPageState();
}

class _BagPageState extends State<BagPage>
    with SingleTickerProviderStateMixin {
  late final TabController _controller =
      TabController(length: _tabs.length, vsync: this);
  late final _MallApi _api = _MallApi(widget.accessToken, widget.apiBase);
  final Map<int, List<Map<String, dynamic>>> _packs = {};
  final Map<int, String?> _selected = {};
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    _controller.addListener(() {
      if (!_controller.indexIsChanging) _load(_tabs[_controller.index].type);
    });
    _load(_tabs.first.type);
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _load(int type) async {
    try {
      final data = await _api.call('/mall/bag?type=$type');
      if (!mounted) return;
      setState(() => _packs[type] = _rows(data['packs']));
    } catch (e) {
      if (!mounted) return;
      setState(() => _packs[type] ??= const []);
      _toast(context, e.toString().replaceFirst('Exception: ', ''));
    }
  }

  Map<String, dynamic>? _target(int type) {
    final list = _packs[type] ?? const [];
    for (final pack in list) {
      if (pack['id'].toString() == _selected[type]) return pack;
    }
    for (final pack in list) {
      if (pack['isUsed'] == true) return pack;
    }
    return null;
  }

  Future<void> _useUnuse(Map<String, dynamic> pack, int type) async {
    final isUsed = pack['isUsed'] == true;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('حقيبتي'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            _wareImage(pack, 90),
            const SizedBox(height: 10),
            Text(isUsed ? 'إلغاء الاستخدام' : 'استخدام'),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('إلغاء'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: Text(isUsed ? 'إلغاء الاستخدام' : 'استخدام'),
          ),
        ],
      ),
    );
    if (confirmed != true || _busy) return;
    setState(() => _busy = true);
    try {
      final data = await _api.call(
        isUsed ? '/mall/takeoff' : '/mall/use',
        method: 'POST',
        body: {'packId': pack['id']},
      );
      if (!mounted) return;
      _toast(context, (data['message'] ?? 'تم').toString());
      await _load(type);
    } catch (e) {
      if (mounted) _toast(context, e.toString().replaceFirst('Exception: ', ''));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _sendPack(Map<String, dynamic> pack, int type) async {
    await _sendSheet(context, _api, (user) async {
      try {
        final data = await _api.call('/mall/bag/send', method: 'POST', body: {
          'packId': pack['id'],
          'recipientId': user['id'],
        });
        if (!mounted) return;
        _toast(context, (data['message'] ?? 'تم الإرسال بنجاح').toString());
        await _load(type);
      } catch (e) {
        if (mounted) {
          _toast(context, e.toString().replaceFirst('Exception: ', ''));
        }
      }
    });
  }

  Widget _bagCard(Map<String, dynamic> pack, int type) {
    final selected = _selected[type] == pack['id'].toString() ||
        (_selected[type] == null && pack['isUsed'] == true);
    return InkWell(
      onTap: () => setState(() => _selected[type] = pack['id'].toString()),
      child: Container(
        decoration: BoxDecoration(
          border: Border.all(
            color: selected ? HL.primary : Colors.transparent,
            width: 2,
          ),
          borderRadius: BorderRadius.circular(14),
          color: HL.card,
        ),
        child: Padding(
          padding: const EdgeInsets.all(8),
          child: Column(
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  GestureDetector(
                    onTap: () => _preview(context, pack),
                    child: Image.asset(_playIcon, width: 20),
                  ),
                ],
              ),
              Expanded(child: Center(child: _wareImage(pack, 100))),
              Text(
                (pack['name'] ?? '').toString(),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                    color: HL.text, fontSize: 15, fontWeight: FontWeight.w600),
              ),
              Text(
                _bagDurationLabel(pack),
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(color: HL.textSecondary, fontSize: 12),
              ),
              if (pack['isUsed'] == true)
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    'قيد الاستخدام',
                    style: TextStyle(
                        color: HL.primary,
                        fontSize: 12,
                        fontWeight: FontWeight.w700),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _tabBody(_StoreTab tab) {
    final list = _packs[tab.type];
    if (list == null) {
      return const Center(child: CircularProgressIndicator());
    }
    if (list.isEmpty) {
      return RefreshIndicator(
        onRefresh: () => _load(tab.type),
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: [
            SizedBox(height: MediaQuery.of(context).size.height * .22),
            Image.asset(_mallIcon, width: 72, height: 72),
            const SizedBox(height: 14),
            Text(
              tab.emptyTitle,
              textAlign: TextAlign.center,
              style: TextStyle(
                  color: HL.text, fontSize: 17, fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: 6),
            Text(
              tab.emptySub,
              textAlign: TextAlign.center,
              style: TextStyle(color: HL.textSecondary),
            ),
          ],
        ),
      );
    }
    final target = _target(tab.type);
    return Column(
      children: [
        Expanded(
          child: RefreshIndicator(
            onRefresh: () => _load(tab.type),
            child: GridView.builder(
              padding: const EdgeInsets.symmetric(horizontal: 8),
              itemCount: list.length,
              gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                crossAxisCount: 2,
                childAspectRatio: .74,
                crossAxisSpacing: 8,
                mainAxisSpacing: 8,
              ),
              itemBuilder: (context, index) => _bagCard(list[index], tab.type),
            ),
          ),
        ),
        if (target != null)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(10),
              color: HL.card,
            ),
            child: Row(
              children: [
                const Spacer(),
                Expanded(
                  flex: 2,
                  child: Row(
                    children: [
                      if (target['sendable'] == true) ...[
                        Expanded(
                          child: SizedBox(
                            height: 36,
                            child: OutlinedButton(
                              onPressed: _busy
                                  ? null
                                  : () => _sendPack(target, tab.type),
                              child: const Text('إرسال'),
                            ),
                          ),
                        ),
                        const SizedBox(width: 12),
                      ],
                      Expanded(
                        child: SizedBox(
                          height: 36,
                          child: FilledButton(
                            onPressed: _busy
                                ? null
                                : () => _useUnuse(target, tab.type),
                            child: Text(target['isUsed'] == true
                                ? 'إلغاء الاستخدام'
                                : 'استخدام'),
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
      ],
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
          title: const Text('حقيبتي'),
        ),
        body: Column(
          children: [
            TabBar(
              controller: _controller,
              isScrollable: true,
              tabs: [
                for (final tab in _tabs)
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 8),
                    child: Text(tab.label),
                  ),
              ],
            ),
            const SizedBox(height: 4),
            Expanded(
              child: TabBarView(
                controller: _controller,
                children: [for (final tab in _tabs) _tabBody(tab)],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

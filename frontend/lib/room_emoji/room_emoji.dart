import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_svga/flutter_svga.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import '../theme/app_themes.dart';
import '../widgets/centered_notification.dart';

/// Emoji 1.1.38 (room_emoji) كما في ملف الحزمة: زر إيموجي في الشريط
/// السفلي قبل الميكروفون، ورقة بتبويب «الأكثر استخدامًا» أولًا ثم
/// تبويبات التصنيفات بترتيب sort، والعرض فوق مقعد المرسل بحجم
/// الأفاتار لمدة t_length. الرسالة showEmojie تحمل id_user ولا تُعرض
/// باسم غير المرسل. أنواع vap/alpha/mp4 ترث فجوة animated_media على
/// الويب: تُعرض الصورة/البوستر إن وُجدت ولا يُخترع مشغّل.
class RoomEmojiData {
  const RoomEmojiData({
    required this.id,
    required this.emoji,
    required this.tLength,
    required this.type,
    this.name = '',
  });
  final int id;
  final String emoji;
  final int tLength;
  final String type;
  final String name;

  Map<String, dynamic> toJson() =>
      {'id': id, 'emoji': emoji, 't_length': tLength, 'type': type, 'name': name};
  factory RoomEmojiData.fromJson(Map<String, dynamic> j) => RoomEmojiData(
        id: (j['id'] as num?)?.toInt() ?? 0,
        emoji: (j['emoji'] ?? '').toString(),
        tLength: (j['t_length'] as num?)?.toInt() ?? 0,
        type: (j['type'] ?? 'webp').toString(),
        name: (j['name'] ?? '').toString(),
      );
}

class EmojieController {
  static const String showEmojie = 'showEmojie';
  static final ValueNotifier<Map<String, RoomEmojiData>> emojies =
      ValueNotifier({});
  static final ValueNotifier<int> updateEmojie = ValueNotifier(0);
  static final Map<String, Timer> _timers = {};

  static void reset() {
    for (final t in _timers.values) {
      t.cancel();
    }
    _timers.clear();
    emojies.value = {};
    updateEmojie.value = 0;
  }

  /// Shows [data] over [userId]'s seat. Package timing: 1500ms per
  /// show (t_length is carried on the wire for animated types).
  static void showingEmojie(String userId, RoomEmojiData data) {
    if (userId.isEmpty || data.emoji.isEmpty) return;
    _timers[userId]?.cancel();
    emojies.value = {...emojies.value, userId: data};
    updateEmojie.value = DateTime.now().millisecondsSinceEpoch;
    final seconds = data.tLength > 0 ? data.tLength : 1;
    _timers[userId] = Timer(
      Duration(milliseconds: seconds > 3 ? 1500 : seconds * 1500),
      () {
        final next = {...emojies.value}..remove(userId);
        emojies.value = next;
        updateEmojie.value = DateTime.now().millisecondsSinceEpoch;
      },
    );
  }
}

/// The emoji shown over a seat avatar (roomSeatOverlaySlot, order 10).
class RoomEmojiSeatOverlay extends StatelessWidget {
  const RoomEmojiSeatOverlay({super.key, required this.userId, required this.size});
  final String userId;
  final double size;

  @override
  Widget build(BuildContext context) {
    if (userId.isEmpty) return const SizedBox.shrink();
    return ValueListenableBuilder<Map<String, RoomEmojiData>>(
      valueListenable: EmojieController.emojies,
      builder: (context, map, _) {
        final data = map[userId];
        if (data == null) return const SizedBox.shrink();
        return IgnorePointer(
          child: SizedBox(
            width: size,
            height: size,
            child: data.type == 'svga' && data.emoji.startsWith('http')
                ? SVGAEasyPlayer(
                    key: ValueKey('room-emoji-${data.id}-$userId'),
                    resUrl: data.emoji,
                    fit: BoxFit.contain,
                    loops: false,
                    volume: 0,
                    muted: true,
                  )
                : ClipOval(
                    child: Image.network(
                      data.emoji,
                      width: size,
                      height: size,
                      fit: BoxFit.scaleDown,
                      errorBuilder: (_, __, ___) => const SizedBox.shrink(),
                    ),
                  ),
          ),
        );
      },
    );
  }
}

const String _mostUsedKey = 'room_emoji_most_used';

Future<List<RoomEmojiData>> _loadMostUsed() async {
  try {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(_mostUsedKey) ?? '[]';
    final list = jsonDecode(raw);
    if (list is! List) return const [];
    return [
      for (final e in list)
        if (e is Map) RoomEmojiData.fromJson(Map<String, dynamic>.from(e))
    ];
  } catch (_) {
    return const [];
  }
}

Future<void> _rememberMostUsed(RoomEmojiData data) async {
  try {
    final current = await _loadMostUsed();
    final next = [data, ...current.where((e) => e.id != data.id)].take(24).toList();
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_mostUsedKey, jsonEncode([for (final e in next) e.toJson()]));
  } catch (_) {}
}

/// Opens the emoji sheet (EmojieWidget). [onSend] carries the chosen
/// emoji to the room wire; the sheet itself only renders the catalog.
Future<void> showRoomEmojiSheet(
  BuildContext context, {
  required String apiBase,
  required String accessToken,
  required bool isOnSeat,
  required void Function(RoomEmojiData data) onSend,
}) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (_) => Directionality(
      textDirection: TextDirection.rtl,
      child: _EmojieWidget(
        apiBase: apiBase,
        accessToken: accessToken,
        isOnSeat: isOnSeat,
        onSend: onSend,
      ),
    ),
  );
}

class _EmojieWidget extends StatefulWidget {
  const _EmojieWidget({
    required this.apiBase,
    required this.accessToken,
    required this.isOnSeat,
    required this.onSend,
  });
  final String apiBase;
  final String accessToken;
  final bool isOnSeat;
  final void Function(RoomEmojiData data) onSend;

  @override
  State<_EmojieWidget> createState() => _EmojieWidgetState();
}

class _EmojieWidgetState extends State<_EmojieWidget>
    with SingleTickerProviderStateMixin {
  TabController? _tabs;
  List<Map<String, dynamic>> _categories = const [];
  final Map<int, List<RoomEmojiData>> _byCategory = {};
  List<RoomEmojiData> _mostUsed = const [];
  bool _loading = true;
  bool _error = false;

  Map<String, String> get _headers =>
      {'Authorization': 'Bearer ${widget.accessToken}'};

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _tabs?.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = false;
    });
    try {
      _mostUsed = await _loadMostUsed();
      final r = await http
          .get(Uri.parse('${widget.apiBase}/v2/emojis/categories'), headers: _headers)
          .timeout(const Duration(seconds: 12));
      final d = jsonDecode(r.body);
      final data = d is Map ? d['data'] : null;
      if (r.statusCode != 200 || data is! List) throw Exception('categories');
      _categories = [
        for (final e in data)
          if (e is Map) Map<String, dynamic>.from(e)
      ];
      _tabs?.dispose();
      _tabs = TabController(length: _categories.length + 1, vsync: this);
      _tabs!.addListener(() {
        final index = _tabs!.index - 1;
        if (index >= 0 && index < _categories.length) {
          _loadCategory((_categories[index]['id'] as num).toInt());
        }
      });
      if (_categories.isNotEmpty) {
        await _loadCategory((_categories.first['id'] as num).toInt());
      }
    } catch (_) {
      _error = true;
    }
    if (mounted) setState(() => _loading = false);
  }

  Future<void> _loadCategory(int categoryId) async {
    if (_byCategory.containsKey(categoryId)) return;
    try {
      final r = await http
          .get(Uri.parse('${widget.apiBase}/v2/emojis/?emoji_category_id=$categoryId'),
              headers: _headers)
          .timeout(const Duration(seconds: 12));
      final d = jsonDecode(r.body);
      final data = d is Map ? d['data'] : null;
      if (r.statusCode == 200 && data is List) {
        _byCategory[categoryId] = [
          for (final e in data)
            if (e is Map) RoomEmojiData.fromJson(Map<String, dynamic>.from(e))
        ];
        if (mounted) setState(() {});
      }
    } catch (_) {}
  }

  void _pick(RoomEmojiData data) {
    if (!widget.isOnSeat) {
      showCenteredNotification(
        context,
        const SnackBar(content: Text('لا توجد إيموجي متاحة')),
      );
      return;
    }
    unawaited(_rememberMostUsed(data));
    widget.onSend(data);
    Navigator.of(context).maybePop();
  }

  Widget _grid(List<RoomEmojiData> items, {required String emptyText}) {
    if (items.isEmpty) {
      return Center(
        child: Text(emptyText,
            style: const TextStyle(color: Colors.white70, fontSize: 14)),
      );
    }
    return GridView.builder(
      padding: const EdgeInsets.all(16),
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: 6,
        mainAxisSpacing: 12,
        crossAxisSpacing: 12,
      ),
      itemCount: items.length,
      itemBuilder: (context, i) {
        final data = items[i];
        return InkWell(
          onTap: () => _pick(data),
          borderRadius: BorderRadius.circular(12),
          child: data.type == 'svga' && data.emoji.startsWith('http')
              ? SVGAEasyPlayer(
                  key: ValueKey('emoji-cell-${data.id}'),
                  resUrl: data.emoji,
                  fit: BoxFit.contain,
                  loops: true,
                  volume: 0,
                  muted: true,
                )
              : Image.network(
                  data.emoji,
                  fit: BoxFit.contain,
                  errorBuilder: (_, __, ___) =>
                      const Icon(Icons.emoji_emotions, color: Colors.white38),
                ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final sheet = Container(
      height: 345,
      decoration: const BoxDecoration(
        color: Colors.black,
        borderRadius: BorderRadius.only(
          topRight: Radius.circular(20),
          topLeft: Radius.circular(20),
        ),
      ),
      child: _loading
          ? const Center(child: CircularProgressIndicator())
          : (_error || _categories.isEmpty || !widget.isOnSeat)
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Text('لا توجد إيموجي متاحة',
                            style: TextStyle(
                                color: Colors.white,
                                fontSize: 16,
                                fontWeight: FontWeight.w700)),
                        const SizedBox(height: 8),
                        const Text(
                            'لم نعثر على أي إيموجي. حاول مرة أخرى لاحقًا.',
                            textAlign: TextAlign.center,
                            style: TextStyle(color: Colors.white70)),
                        const SizedBox(height: 16),
                        TextButton(
                          onPressed: _load,
                          child: Text('يرجى التحقق من اتصالك بالإنترنت',
                              style: TextStyle(color: HL.primary)),
                        ),
                      ],
                    ),
                  ),
                )
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Padding(
                      padding: const EdgeInsets.only(right: 20, top: 20, bottom: 10),
                      child: TabBar(
                        controller: _tabs,
                        isScrollable: true,
                        labelColor: Colors.black,
                        unselectedLabelColor: Colors.white70,
                        indicator: BoxDecoration(
                          color: HL.c(0xFFD6B65F),
                          borderRadius: BorderRadius.circular(10),
                        ),
                        tabs: [
                          const Tab(text: 'الأكثر استخدامًا'),
                          for (final c in _categories)
                            Tab(text: (c['title'] ?? '').toString()),
                        ],
                      ),
                    ),
                    Expanded(
                      child: TabBarView(
                        controller: _tabs,
                        children: [
                          _grid(_mostUsed,
                              emptyText: 'استخدم إيموجي وسيظهر هنا'),
                          for (final c in _categories)
                            _grid(
                              _byCategory[(c['id'] as num).toInt()] ?? const [],
                              emptyText: 'لا توجد إيموجي متاحة',
                            ),
                        ],
                      ),
                    ),
                  ],
                ),
    );
    return SafeArea(top: false, child: sheet);
  }
}

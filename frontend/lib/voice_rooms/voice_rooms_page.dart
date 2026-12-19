import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import '../pages/room_page.dart';
import '../events/events_hub_body.dart';
import '../theme/app_themes.dart';
import '../widgets/happy_network_image.dart';

/// الغرف الصوتية بشكل ملف feature-voice-rooms 1.5.201 الأصلي تمامًا:
/// تبويبات «اكتشف / مباشر» في الترويسة، بطاقة «غرفتي»، شرائح التصنيفات،
/// بطاقات الغرف (الغلاف، الاسم، المالك، الزوار، شارات الساخن/الشعبي/
/// الموصى به، قفل كلمة المرور)، وزر «إنشاء غرفة» بأوضاع المقاعد الأصلية
/// (party 16، seats12، topCenter 9 الافتراضي، cinema، seats2، seats22،
/// eight، seats8، star20، star30، star40). كل الأرقام من قاعدة البيانات
/// عبر عقد Worker (rooms, room_settings, room_category/types, enter_room)
/// — لا بيانات وهمية. الاسم الوحيد المختلف: Happy Live.
class VoiceRoomsPage extends StatefulWidget {
  const VoiceRoomsPage({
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
  State<VoiceRoomsPage> createState() => _VoiceRoomsPageState();
}

class _VoiceRoomsPageState extends State<VoiceRoomsPage> {
  bool _loading = true;
  String? _error;
  int _tab = 0; // 0 Discover, 1 Live
  String _category = '';
  final TextEditingController _search = TextEditingController();
  List<Map<String, dynamic>> _rooms = const [];
  List<Map<String, dynamic>> _categories = const [];
  List<Map<String, dynamic>> _modes = const [];
  Map<String, dynamic>? _myRoom;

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
    _search.dispose();
    super.dispose();
  }

  Future<Map<String, dynamic>> _get(String path) async {
    final response = await http
        .get(Uri.parse('${widget.apiBase}$path'), headers: _headers)
        .timeout(const Duration(seconds: 15));
    final decoded = jsonDecode(response.body);
    if (response.statusCode != 200 || decoded is! Map || decoded['ok'] != true) {
      throw Exception(decoded is Map
          ? (decoded['message'] ?? decoded['error'] ?? 'لا توجد غرف متاحة').toString()
          : 'لا توجد غرف متاحة');
    }
    return Map<String, dynamic>.from(decoded);
  }

  Future<Map<String, dynamic>> _post(String path, Map<String, dynamic> body) async {
    final response = await http
        .post(Uri.parse('${widget.apiBase}$path'),
            headers: _headers, body: jsonEncode(body))
        .timeout(const Duration(seconds: 15));
    final decoded = jsonDecode(response.body);
    if ((response.statusCode != 200 && response.statusCode != 201) ||
        decoded is! Map ||
        decoded['ok'] != true) {
      throw Exception(decoded is Map
          ? (decoded['message'] ?? decoded['error'] ?? 'تعذر تنفيذ الطلب').toString()
          : 'تعذر تنفيذ الطلب');
    }
    return Map<String, dynamic>.from(decoded);
  }

  List<Map<String, dynamic>> _list(Object? value) => value is List
      ? value.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList()
      : const [];

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final settings = await _get('/room_settings');
      final query = Uri(queryParameters: {
        if (_category.isNotEmpty) 'category': _category,
        if (_search.text.trim().isNotEmpty) 'q': _search.text.trim(),
      }).query;
      final data = await _get('/rooms${query.isEmpty ? '' : '?$query'}');
      if (!mounted) return;
      setState(() {
        _categories = _list(settings['categories']);
        _modes = _list(settings['modes'] ?? data['modes']);
        _rooms = _list(data['rooms']);
        _myRoom = data['myRoom'] is Map
            ? Map<String, dynamic>.from(data['myRoom'] as Map)
            : null;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = error.toString().replaceFirst('Exception: ', '');
      });
    }
  }

  Future<void> _enter(Map<String, dynamic> room) async {
    var password = '';
    if (room['passwordStatus'] == true) {
      final controller = TextEditingController();
      final ok = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('أدخل كلمة المرور'),
          content: TextField(
            controller: controller,
            obscureText: true,
            keyboardType: TextInputType.number,
            decoration: const InputDecoration(hintText: 'كلمة مرور من 6 أرقام'),
          ),
          actions: [
            TextButton(
                onPressed: () => Navigator.pop(context, false),
                child: const Text('إلغاء')),
            FilledButton(
                onPressed: () => Navigator.pop(context, true),
                child: const Text('دخول')),
          ],
        ),
      );
      password = controller.text.trim();
      if (ok != true || !mounted) return;
    }
    try {
      final data = await _post('/rooms/enter_room', {
        'roomId': room['id'],
        if (password.isNotEmpty) 'password': password,
      });
      final entered = data['room'] is Map
          ? Map<String, dynamic>.from(data['room'] as Map)
          : room;
      entered['id'] ??= room['id'];
      if (!mounted) return;
      await Navigator.of(context).push<void>(MaterialPageRoute<void>(
        builder: (_) => RoomPage(room: entered, accessToken: widget.accessToken),
      ));
      await _load();
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(error.toString().replaceFirst('Exception: ', ''))));
    }
  }

  Future<void> _createRoom() async {
    if (_myRoom != null) {
      await _enter(_myRoom!);
      return;
    }
    final name = TextEditingController();
    final description = TextEditingController();
    final password = TextEditingController();
    var mode = '3';
    var category = _categories.isEmpty ? '' : '${_categories.first['id']}';
    final created = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (context) => StatefulBuilder(
        builder: (context, setSheetState) => Padding(
          padding: EdgeInsets.fromLTRB(
              20, 20, 20, 20 + MediaQuery.of(context).viewInsets.bottom),
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Text('إنشاء غرفة',
                    style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
                const SizedBox(height: 16),
                TextField(
                    controller: name,
                    decoration: const InputDecoration(
                        labelText: 'اسم الغرفة', hintText: 'اكتب اسم الغرفة')),
                const SizedBox(height: 12),
                TextField(
                    controller: description,
                    decoration: const InputDecoration(labelText: 'إعلان الغرفة')),
                const SizedBox(height: 12),
                TextField(
                    controller: password,
                    obscureText: true,
                    keyboardType: TextInputType.number,
                    decoration: const InputDecoration(
                        labelText: 'قفل الغرفة (اختياري)',
                        hintText: 'كلمة مرور من 6 أرقام')),
                const SizedBox(height: 16),
                const Text('وضع المقاعد',
                    style: TextStyle(fontWeight: FontWeight.w700)),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final m in _modes)
                      ChoiceChip(
                        label: Text('${m['label']} · ${m['seats']}'),
                        selected: mode == '${m['id']}',
                        onSelected: m['enabled'] == false || m['enabled'] == 0
                            ? null
                            : (_) => setSheetState(() => mode = '${m['id']}'),
                      ),
                  ],
                ),
                if (_categories.isNotEmpty) ...[
                  const SizedBox(height: 16),
                  const Text('التصنيف',
                      style: TextStyle(fontWeight: FontWeight.w700)),
                  const SizedBox(height: 8),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      for (final c in _categories)
                        ChoiceChip(
                          label: Text('${c['name']}'),
                          selected: category == '${c['id']}',
                          onSelected: (_) =>
                              setSheetState(() => category = '${c['id']}'),
                        ),
                    ],
                  ),
                ],
                const SizedBox(height: 20),
                FilledButton(
                  onPressed: () => Navigator.pop(context, true),
                  child: const Text('إنشاء غرفتي'),
                ),
              ],
            ),
          ),
        ),
      ),
    );
    if (created != true || !mounted) return;
    try {
      final data = await _post('/rooms/create', {
        'name': name.text.trim(),
        'description': description.text.trim(),
        'mode': mode,
        if (category.isNotEmpty) 'categoryId': category,
        if (password.text.trim().isNotEmpty) 'password': password.text.trim(),
      });
      final room = data['room'] is Map
          ? Map<String, dynamic>.from(data['room'] as Map)
          : null;
      await _load();
      if (room != null && mounted) await _enter(room);
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(error.toString().replaceFirst('Exception: ', ''))));
    }
  }

  Widget _categoryChips() {
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: [
          ChoiceChip(
            label: const Text('الكل'),
            selected: _category.isEmpty,
            onSelected: (_) {
              setState(() => _category = '');
              _load();
            },
          ),
          for (final c in _categories) ...[
            const SizedBox(width: 8),
            ChoiceChip(
              label: Text('${c['name']}'),
              selected: _category == '${c['id']}',
              onSelected: (_) {
                setState(() => _category = '${c['id']}');
                _load();
              },
            ),
          ],
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    // voice_rooms.home / voice_rooms.header (themes 1.18.5):
    // classic is the page's own look; header_tabs (عصري), mico, nuo
    // (Naddy Star) and snapy (V-One) draw the title and tabs inside
    // the theme header; sticky_tabs (نقي) and chip_filters (زجاجي)
    // put the category chips first.
    final homeLook = HL.look('voice_rooms.home');
    final headerLook = HL.look('voice_rooms.header');
    final inHeader = homeLook == 'header_tabs' ||
        homeLook == 'mico' ||
        homeLook == 'nuo' ||
        homeLook == 'snapy' ||
        headerLook == 'mico' ||
        headerLook == 'nuo' ||
        headerLook == 'snapy' ||
        headerLook == 'bar_games';
    final chipsFirst = homeLook == 'sticky_tabs' || homeLook == 'chip_filters';
    final visible = _tab == 1
        ? _rooms.where((r) => (r['visitorsCount'] as num? ?? 0) > 0).toList()
        : _rooms;
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        floatingActionButton: FloatingActionButton.extended(
          onPressed: _createRoom,
          icon: const Icon(Icons.mic_rounded),
          label: Text(_myRoom == null ? 'إنشاء غرفة' : 'افتح غرفتي'),
        ),
        body: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 96),
            children: [
              if (inHeader)
                ThemeHeader(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(4, 8, 4, 12),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text('Happy Live',
                                  style: TextStyle(
                                      color: HL.onHeader,
                                      fontSize: 24,
                                      fontWeight: FontWeight.w900)),
                            ),
                            IconButton(
                              tooltip: 'بحث',
                              onPressed: _load,
                              icon: Icon(Icons.search_rounded,
                                  color: HL.onHeader),
                            ),
                            IconButton(
                              tooltip: 'تحديث',
                              onPressed: _load,
                              icon: Icon(Icons.refresh_rounded,
                                  color: HL.onHeader),
                            ),
                          ],
                        ),
                        const SizedBox(height: 12),
                        SegmentedButton<int>(
                          segments: const [
                            ButtonSegment(value: 0, label: Text('اكتشف')),
                            ButtonSegment(value: 1, label: Text('مباشر')),
                            ButtonSegment(value: 2, label: Text('الفعاليات')),
                          ],
                          selected: {_tab},
                          onSelectionChanged: (value) =>
                              setState(() => _tab = value.first),
                        ),
                      ],
                    ),
                  ),
                )
              else
                Row(
                children: [
                  const Expanded(
                    child: Text('Happy Live',
                        style: TextStyle(
                            fontSize: 24, fontWeight: FontWeight.w900)),
                  ),
                  IconButton(
                    tooltip: 'بحث',
                    onPressed: _load,
                    icon: const Icon(Icons.search_rounded),
                  ),
                  IconButton(
                    tooltip: 'تحديث',
                    onPressed: _load,
                    icon: const Icon(Icons.refresh_rounded),
                  ),
                ],
              ),
              if (!inHeader) ...[
                const SizedBox(height: 12),
                SegmentedButton<int>(
                  segments: const [
                    ButtonSegment(value: 0, label: Text('اكتشف')),
                    ButtonSegment(value: 1, label: Text('مباشر')),
                            ButtonSegment(value: 2, label: Text('الفعاليات')),
                  ],
                  selected: {_tab},
                  onSelectionChanged: (value) =>
                      setState(() => _tab = value.first),
                ),
              ],
              if (chipsFirst && _categories.isNotEmpty) ...[
                const SizedBox(height: 12),
                _categoryChips(),
              ],
              const SizedBox(height: 12),
              TextField(
                controller: _search,
                onSubmitted: (_) => _load(),
                decoration: InputDecoration(
                  hintText: 'ابحث عن غرفة أو رقمها',
                  prefixIcon: const Icon(Icons.search_rounded),
                  suffixIcon: IconButton(
                    icon: const Icon(Icons.arrow_forward_rounded),
                    onPressed: _load,
                  ),
                ),
              ),
              if (_myRoom != null) ...[
                const SizedBox(height: 16),
                _MyRoomCard(room: _myRoom!, onTap: () => _enter(_myRoom!)),
              ],
              if (!chipsFirst && _categories.isNotEmpty) ...[
                const SizedBox(height: 16),
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    children: [
                      ChoiceChip(
                        label: const Text('الكل'),
                        selected: _category.isEmpty,
                        onSelected: (_) {
                          setState(() => _category = '');
                          _load();
                        },
                      ),
                      for (final c in _categories) ...[
                        const SizedBox(width: 8),
                        ChoiceChip(
                          label: Text('${c['name']}'),
                          selected: _category == '${c['id']}',
                          onSelected: (_) {
                            setState(() => _category = '${c['id']}');
                            _load();
                          },
                        ),
                      ],
                    ],
                  ),
                ),
              ],
              const SizedBox(height: 16),
              if (_tab == 2)
                SizedBox(
                  height: 520,
                  child: EventsHubBody(accessToken: widget.accessToken),
                )
              else ...[
              Text(_tab == 1 ? 'مباشر الآن' : 'استكشف الغرف',
                  style: const TextStyle(
                      fontSize: 18, fontWeight: FontWeight.w800)),
              const SizedBox(height: 12),
              if (_loading)
                const Padding(
                  padding: EdgeInsets.all(48),
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (_error != null)
                _EmptyState(
                  message: _error!,
                  actionLabel: 'حاول مرة أخرى',
                  onAction: _load,
                )
              else if (visible.isEmpty)
                _EmptyState(
                  message: _tab == 1 ? 'لا توجد غرف مباشرة الآن' : 'لا توجد غرف الآن',
                  actionLabel: 'إنشاء غرفتي',
                  onAction: _createRoom,
                )
              else
                GridView.builder(
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  gridDelegate:
                      const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 2,
                    crossAxisSpacing: 12,
                    mainAxisSpacing: 12,
                    childAspectRatio: 0.82,
                  ),
                  itemCount: visible.length,
                  itemBuilder: (context, index) => _RoomCard(
                    room: visible[index],
                    onTap: () => _enter(visible[index]),
                  ),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _MyRoomCard extends StatelessWidget {
  const _MyRoomCard({required this.room, required this.onTap});
  final Map<String, dynamic> room;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      color: HL.primary,
      child: ListTile(
        onTap: onTap,
        leading: const Icon(Icons.home_rounded, color: Colors.white),
        title: Text('${room['name'] ?? 'غرفتي'}',
            style: const TextStyle(
                color: Colors.white, fontWeight: FontWeight.w800)),
        subtitle: const Text('غرفتي · افتح الغرفة',
            style: TextStyle(color: Colors.white70)),
        trailing: const Icon(Icons.arrow_forward_ios_rounded,
            color: Colors.white, size: 18),
      ),
    );
  }
}

class _RoomCard extends StatelessWidget {
  const _RoomCard({required this.room, required this.onTap});
  final Map<String, dynamic> room;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final cover = '${room['cover'] ?? room['imageUrl'] ?? ''}';
    final badges = <String>[
      if (room['isHot'] == 1) 'ساخنة',
      if (room['isPopular'] == 1) 'شعبية',
      if (room['isRecommended'] == 1) 'موصى بها',
      if (room['isPinned'] == 1) 'مثبتة',
    ];
    // voice_rooms.card (themes 1.18.5): flat (عصري) no shadow on the
    // surface tone, glass (زجاجي) translucent, mico / snapy (V-One)
    // on the card tone with the theme radius, classic the page's own.
    final cardLook = HL.look('voice_rooms.card');
    return Card(
      clipBehavior: Clip.antiAlias,
      elevation: cardLook == 'flat' ? 0 : null,
      color: switch (cardLook) {
        'flat' => HL.surfaceAlt,
        'glass' => HL.card.withValues(alpha: 0.65),
        'mico' || 'snapy' => HL.card,
        _ => null,
      },
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(
            cardLook == 'glass' ? 20 : cardLook == 'flat' ? 12 : 16),
        side: cardLook == 'glass'
            ? BorderSide(color: HL.border.withValues(alpha: 0.6))
            : BorderSide.none,
      ),
      child: InkWell(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(
              child: Stack(
                fit: StackFit.expand,
                children: [
                  if (cover.startsWith('http'))
                    HappyNetworkImage(cover, fit: BoxFit.cover)
                  else
                    Container(
                      color: HL.surfaceAlt,
                      child: Icon(Icons.mic_rounded,
                          size: 48, color: HL.primary),
                    ),
                  PositionedDirectional(
                    top: 8,
                    start: 8,
                    child: Chip(
                      visualDensity: VisualDensity.compact,
                      avatar: const Icon(Icons.people_rounded, size: 16),
                      label: Text('${room['visitorsCount'] ?? 0}'),
                    ),
                  ),
                  if (room['passwordStatus'] == true)
                    const PositionedDirectional(
                      top: 8,
                      end: 8,
                      child: Icon(Icons.lock_rounded, size: 20),
                    ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.all(10),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('${room['name'] ?? 'غرفة'}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(fontWeight: FontWeight.w800)),
                  const SizedBox(height: 2),
                  Text(
                    'صاحب الغرفة: ${room['ownerName'] ?? '—'} · ${room['seats'] ?? 9} مقاعد',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(color: HL.textSecondary, fontSize: 12),
                  ),
                  if (badges.isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Wrap(
                      spacing: 4,
                      children: [
                        for (final badge in badges)
                          Chip(
                            visualDensity: VisualDensity.compact,
                            label: Text(badge,
                                style: const TextStyle(fontSize: 11)),
                          ),
                      ],
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _EmptyState extends StatelessWidget {
  const _EmptyState({
    required this.message,
    required this.actionLabel,
    required this.onAction,
  });
  final String message;
  final String actionLabel;
  final VoidCallback onAction;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.all(32),
      child: Column(
        children: [
          Icon(Icons.meeting_room_outlined, size: 56, color: HL.textSecondary),
          const SizedBox(height: 12),
          Text(message, textAlign: TextAlign.center),
          const SizedBox(height: 12),
          FilledButton(onPressed: onAction, child: Text(actionLabel)),
        ],
      ),
    );
  }
}

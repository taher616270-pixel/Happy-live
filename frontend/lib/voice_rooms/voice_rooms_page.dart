import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_svga/flutter_svga.dart';
import 'package:http/http.dart' as http;

import '../events/events_hub_body.dart';
import '../pages/room_page.dart';
import '../ranking/rank_screen.dart';
import '../theme/app_themes.dart';
import '../widgets/happy_network_image.dart';
import 'room_home_assets.dart';

/// رئيسية الغرف بشكل ملف voice-rooms 1.5.249 نفسه، لكل شكل رئيسية
/// أعلنه الملف في نقطة voice_rooms.home ويختاره الثيم من اللوحة:
/// classic (أنا/الأكثر شعبية، منصة TOP بإطارات SVGA ثم صفوف)،
/// sticky_tabs نقي (متابعة/الأكثر شعبية/الدولة + حبات الموصى به/
/// الأصدقاء/PK متعدد + شبكة بطاقات)، header_tabs عصري (ذات صلة/
/// الرائج + بطاقات flat أو صفوف)، chip_filters زجاجي (حبات تبويب +
/// شبكة بطاقات زجاج)، mico (هيدر بكأس وبحث + شبكة)، snapy V-One،
/// nuo Naddy Star (بطاقات الثراء/CP/الألعاب، حبتا الأكثر شعبية/
/// غرفة جديدة، منصة أول ثلاث بإطاراتها، ثم صفوف). التبويبات
/// والبطاقات والترتيب والأيقونات والإطارات من الملف حرفيًا؛
/// البيانات من قاعدة البيانات عبر عقد Worker، وكل زر يعمل.
/// الاسم الوحيد المختلف: Happy Live.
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
  int _tab = 1; // التبويب الافتراضي في الملف: الأكثر شعبية/الرائج
  int _chip = 0;
  bool _asriGrid = true;
  String _country = '';
  List<Map<String, dynamic>> _rooms = const [];
  List<Map<String, dynamic>> _categories = const [];
  List<Map<String, dynamic>> _modes = const [];
  Map<String, dynamic>? _myRoom;
  List<Map<String, dynamic>> _banners = const [];
  Map<String, List<Map<String, dynamic>>> _topRanking = const {};
  int _bannerPage = 0;
  Timer? _bannerTimer;
  final PageController _bannerController = PageController();

  Map<String, String> get _headers => {
        'Authorization': 'Bearer ${widget.accessToken}',
        'Content-Type': 'application/json',
      };

  String get _look => HL.look('voice_rooms.home');

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _bannerTimer?.cancel();
    _bannerController.dispose();
    super.dispose();
  }

  // تقليب الشريط التلقائي كما في الحزمة: كلاسيكي 5 ثوانٍ،
  // ومدمج (banners_splash.carousel) 3 ثوانٍ.
  void _armBannerAutoPlay() {
    _bannerTimer?.cancel();
    if (_banners.length < 2) return;
    final compact = HL.look('banners_splash.carousel') == 'compact';
    _bannerTimer = Timer.periodic(
        Duration(seconds: compact ? 3 : 5), (_) {
      if (!mounted || !_bannerController.hasClients) return;
      final next = (_bannerPage + 1) % _banners.length;
      _bannerController.animateToPage(next,
          duration: Duration(milliseconds: compact ? 400 : 600),
          curve: Curves.easeInOut);
    });
  }

  Future<Map<String, dynamic>> _get(String path) async {
    final response = await http
        .get(Uri.parse('${widget.apiBase}$path'), headers: _headers)
        .timeout(const Duration(seconds: 15));
    final decoded = jsonDecode(response.body);
    if (response.statusCode != 200 || decoded is! Map || decoded['ok'] != true) {
      throw Exception(decoded is Map
          ? (decoded['message'] ?? decoded['error'] ?? 'لا توجد غرف متاحة')
              .toString()
          : 'لا توجد غرف متاحة');
    }
    return Map<String, dynamic>.from(decoded);
  }

  Future<Map<String, dynamic>> _post(
      String path, Map<String, dynamic> body) async {
    final response = await http
        .post(Uri.parse('${widget.apiBase}$path'),
            headers: _headers, body: jsonEncode(body))
        .timeout(const Duration(seconds: 15));
    final decoded = jsonDecode(response.body);
    if ((response.statusCode != 200 && response.statusCode != 201) ||
        decoded is! Map ||
        decoded['ok'] != true) {
      throw Exception(decoded is Map
          ? (decoded['message'] ?? decoded['error'] ?? 'تعذر تنفيذ الطلب')
              .toString()
          : 'تعذر تنفيذ الطلب');
    }
    return Map<String, dynamic>.from(decoded);
  }

  List<Map<String, dynamic>> _list(Object? value) => value is List
      ? value
          .whereType<Map>()
          .map((e) => Map<String, dynamic>.from(e))
          .toList()
      : const [];

  Future<void> _load() async {
    if (mounted) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }
    try {
      final settings = await _get('/room_settings');
      final data = await _get('/rooms');
      if (!mounted) return;
      try {
        final banners = await _get('/home_carousels?display_at=rooms_list');
        _banners = _list(banners['banners'] ?? banners['carousels']);
        if (_banners.isEmpty) throw Exception('no banners');
      } catch (_) {
        try {
          final banners = await _get('/explore/banners');
          _banners = _list(banners['banners']);
        } catch (_) {
          _banners = const [];
        }
      }
      try {
        final top = await _get('/ranking/top_user_ranking');
        _topRanking = {
          'charm': _list(top['charm']),
          'wealth': _list(top['wealth']),
          'games': _list(top['games']),
        };
      } catch (_) {
        _topRanking = const {};
      }
      // غرفة الحساب: إن لم تأتِ مع القائمة تُطلب من عقدها الخاص،
      // فلا يُقال لمن عنده غرفة «أنشئ من جديد».
      var myRoom = data['myRoom'] is Map
          ? Map<String, dynamic>.from(data['myRoom'] as Map)
          : null;
      if (myRoom == null) {
        try {
          final mine = await _get('/rooms/mine');
          if (mine['room'] is Map) {
            myRoom = Map<String, dynamic>.from(mine['room'] as Map);
          }
        } catch (_) {
          // تبقى null فقط إن فشل العقدان معًا.
        }
      }
      if (!mounted) return;
      setState(() {
        _categories = _list(settings['categories']);
        _modes = _list(settings['modes'] ?? data['modes']);
        _rooms = _list(data['rooms']);
        _myRoom = myRoom;
        _loading = false;
      });
      _armBannerAutoPlay();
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
            decoration:
                const InputDecoration(hintText: 'كلمة مرور من 6 أرقام'),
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
        builder: (_) =>
            RoomPage(room: entered, accessToken: widget.accessToken),
      ));
      await _load();
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(
          content: Text(error.toString().replaceFirst('Exception: ', ''))));
    }
  }

  /// زر بدء/فتح الغرفة في الهيدر (start_live في الملف): يدخل غرفة
  /// المستخدم إن وجدت، وإلا يفتح إنشاء غرفته.
  Future<void> _startLive() async {
    if (_myRoom != null) {
      await _enter(_myRoom!);
      return;
    }
    await _createRoom();
  }

  Future<void> _createRoom() async {
    if (_myRoom != null) {
      await _enter(_myRoom!);
      return;
    }
    // إعادة فحص قبل عرض الإنشاء: غرفة موجودة تُفتح ولا تُنشأ ثانية.
    try {
      final mine = await _get('/rooms/mine');
      if (mine['room'] is Map && mounted) {
        _myRoom = Map<String, dynamic>.from(mine['room'] as Map);
        await _enter(_myRoom!);
        return;
      }
    } catch (_) {
      // لا غرفة أو تعذر الفحص: يكمل الإنشاء كما هو.
    }
    if (!mounted) return;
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
                    style:
                        TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
                const SizedBox(height: 16),
                TextField(
                    controller: name,
                    decoration: const InputDecoration(
                        labelText: 'اسم الغرفة', hintText: 'اكتب اسم الغرفة')),
                const SizedBox(height: 12),
                TextField(
                    controller: description,
                    decoration:
                        const InputDecoration(labelText: 'إعلان الغرفة')),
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

  Future<void> _search() async {
    final controller = TextEditingController();
    final query = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('بحث'),
        content: TextField(
          controller: controller,
          autofocus: true,
          decoration: const InputDecoration(hintText: 'ابحث عن غرفة أو رقمها'),
          onSubmitted: (v) => Navigator.pop(context, v),
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('إلغاء')),
          FilledButton(
              onPressed: () => Navigator.pop(context, controller.text),
              child: const Text('بحث')),
        ],
      ),
    );
    if (query == null || query.trim().isEmpty || !mounted) return;
    final q = query.trim().toLowerCase();
    final hits = _rooms
        .where((r) =>
            '${r['name'] ?? ''}'.toLowerCase().contains(q) ||
            '${r['roomCode'] ?? r['id'] ?? ''}'.contains(q))
        .toList();
    if (hits.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('لا توجد غرفة بهذا الاسم أو الرقم')));
      return;
    }
    await showModalBottomSheet<void>(
      context: context,
      builder: (context) => ListView(
        shrinkWrap: true,
        children: [
          for (final room in hits)
            ListTile(
              leading: _cover(room, 48, radius: 8),
              title: Text('${room['name'] ?? 'غرفة'}'),
              subtitle: Text('ID: ${room['roomCode'] ?? room['id'] ?? ''}'),
              onTap: () {
                Navigator.pop(context);
                _enter(room);
              },
            ),
        ],
      ),
    );
  }

  // ---- قطع مشتركة من الملف ----

  String _coverUrl(Map<String, dynamic> room) {
    final cover = '${room['cover'] ?? ''}';
    if (cover.startsWith('http')) return cover;
    final image = '${room['imageUrl'] ?? ''}';
    if (image.startsWith('http')) return image;
    final owner = '${room['ownerImage'] ?? ''}';
    return owner.startsWith('http') ? owner : '';
  }

  Widget _cover(Map<String, dynamic> room, double size,
      {double radius = 8}) {
    final url = _coverUrl(room);
    final name = '${room['name'] ?? 'غرفة'}';
    return ClipRRect(
      borderRadius: BorderRadius.circular(radius),
      child: SizedBox(
        width: size,
        height: size,
        child: url.isNotEmpty
            ? HappyNetworkImage(url, fit: BoxFit.cover)
            : Container(
                color: HL.surfaceAlt,
                alignment: Alignment.center,
                child: Text(name.isEmpty ? 'غ' : name.characters.first,
                    style: TextStyle(
                        color: HL.primary,
                        fontSize: size * 0.4,
                        fontWeight: FontWeight.w800)),
              ),
      ),
    );
  }

  Widget _coverFill(Map<String, dynamic> room) {
    final url = _coverUrl(room);
    final name = '${room['name'] ?? 'غرفة'}';
    if (url.isNotEmpty) return HappyNetworkImage(url, fit: BoxFit.cover);
    return Container(
      color: HL.surfaceAlt,
      alignment: Alignment.center,
      child: Text(name.isEmpty ? 'غ' : name.characters.first,
          style: TextStyle(
              color: HL.primary, fontSize: 44, fontWeight: FontWeight.w800)),
    );
  }

  int _visitors(Map<String, dynamic> room) =>
      (room['visitorsCount'] as num?)?.toInt() ?? 0;

  /// عدد الزوار كما في الملف: لهب متحرك صغير في الكلاسيكي، موجة
  /// صوت في بقية الثيمات، وحبة داكنة بأيقونة بدء البث في نقي.
  Widget _visitorsCount(Map<String, dynamic> room,
      {Color? color, double fontSize = 12, bool pill = false}) {
    final count = '${_visitors(room)}';
    if (pill) {
      return Container(
        padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
        decoration: BoxDecoration(
          color: Colors.black.withValues(alpha: 0.6),
          borderRadius: BorderRadius.circular(30),
        ),
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          Image.memory(iconStartLiveBytes, width: 14, height: 14),
          const SizedBox(width: 4),
          Text(count,
              style: TextStyle(
                  color: Colors.white,
                  fontSize: fontSize,
                  fontWeight: FontWeight.w600)),
        ]),
      );
    }
    final classic = _look == 'classic';
    return Row(mainAxisSize: MainAxisSize.min, children: [
      if (classic)
        const _RoomCardFlame()
      else
        Image.memory(soundWaveBytes,
            width: 19, height: 19, color: color ?? HL.primary),
      const SizedBox(width: 2),
      Text(count,
          style: TextStyle(
              color: color ?? HL.text,
              fontSize: fontSize,
              fontWeight: FontWeight.w600)),
    ]);
  }

  Widget _lockBadge(Map<String, dynamic> room) {
    if (room['passwordStatus'] != true) return const SizedBox.shrink();
    return Container(
      padding: const EdgeInsets.all(5),
      decoration: BoxDecoration(
        color: Colors.black.withValues(alpha: 0.55),
        shape: BoxShape.circle,
      ),
      child: const Icon(Icons.lock, color: Colors.white, size: 18),
    );
  }

  /// حبة نوع الغرفة: أيقونة مايك + اسم الوضع، والافتراضي «9 كراسي».
  Widget _typeBadge(Map<String, dynamic> room, {bool flat = false}) {
    final seats = (room['seats'] as num?)?.toInt() ?? 9;
    return Container(
      padding: EdgeInsets.symmetric(
          horizontal: flat ? 8 : 6, vertical: flat ? 3 : 2),
      decoration: BoxDecoration(
        color: flat ? HL.primary : Colors.black.withValues(alpha: 0.45),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        if (flat)
          const Text('🎉', style: TextStyle(fontSize: 10))
        else
          const Icon(Icons.mic_rounded, color: Colors.white, size: 11),
        const SizedBox(width: 3),
        Text('$seats كراسي',
            style: const TextStyle(
                color: Colors.white,
                fontSize: 10,
                fontWeight: FontWeight.w600)),
      ]),
    );
  }

  Widget _flag(Map<String, dynamic> room, {double w = 25, double h = 22}) {
    final country = '${room['country'] ?? ''}'.trim();
    if (country.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsetsDirectional.only(end: 4),
      child: Text(country, style: TextStyle(fontSize: h * 0.8)),
    );
  }


  List<Map<String, dynamic>> get _popular {
    final rooms = [..._rooms];
    rooms.sort((a, b) => _visitors(b).compareTo(_visitors(a)));
    return rooms;
  }

  List<Map<String, dynamic>> get _fresh {
    final rooms = [..._rooms];
    rooms.sort((a, b) =>
        '${b['createdAt'] ?? ''}'.compareTo('${a['createdAt'] ?? ''}'));
    return rooms;
  }

  // ---- تبويبات الهيدر لكل شكل ----

  Widget _textTabs(List<String> titles,
      {Color? ink, Color? muted, Color? indicator}) {
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(children: [
        for (var i = 0; i < titles.length; i++)
          GestureDetector(
            onTap: () => setState(() {
              _tab = i;
              _chip = 0;
            }),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                Text(titles[i],
                    style: TextStyle(
                        color: _tab == i
                            ? (ink ?? HL.text)
                            : (muted ?? HL.text.withValues(alpha: 0.4)),
                        fontSize: _tab == i ? 20 : 16,
                        fontWeight:
                            _tab == i ? FontWeight.w600 : FontWeight.w400)),
                const SizedBox(height: 3),
                Container(
                  width: 17,
                  height: 4,
                  decoration: BoxDecoration(
                    color: _tab == i
                        ? (indicator ?? HL.primary)
                        : Colors.transparent,
                    borderRadius: BorderRadius.circular(20),
                  ),
                ),
              ]),
            ),
          ),
      ]),
    );
  }

  Widget _iconButton(Widget icon, VoidCallback onTap) => GestureDetector(
        onTap: onTap,
        child: Padding(padding: const EdgeInsets.all(4), child: icon),
      );

  // ---- صف الغرفة الكلاسيكي CardLiveWidget ----

  Widget _classicRow(Map<String, dynamic> room) {
    return GestureDetector(
      onTap: () => _enter(room),
      child: Container(
        margin: const EdgeInsets.symmetric(horizontal: 10),
        padding: const EdgeInsets.all(5),
        child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          _cover(room, 80, radius: 8),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(children: [
                    Expanded(
                      child: Text('${room['name'] ?? 'غرفة'}',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                              color: HL.text,
                              fontSize: 16,
                              fontWeight: FontWeight.w500)),
                    ),
                    _visitorsCount(room, color: HL.text, fontSize: 10),
                    const SizedBox(width: 6),
                    const Icon(Icons.sports_esports,
                        size: 18, color: Color(0xFF7C3AED)),
                  ]),
                  if ('${room['description'] ?? ''}'.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: ConstrainedBox(
                        constraints: const BoxConstraints(maxWidth: 220),
                        child: Text('${room['description']}',
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                                color: HL.textSecondary, fontSize: 13)),
                      ),
                    ),
                  const SizedBox(height: 4),
                  Row(children: [
                    Text('ID: ${room['roomCode'] ?? room['id'] ?? ''}',
                        style: TextStyle(
                            color: HL.textSecondary,
                            fontSize: 11,
                            fontWeight: FontWeight.w700)),
                    const SizedBox(width: 6),
                    _flag(room),
                    const Spacer(),
                    _lockBadge(room),
                  ]),
                ]),
          ),
        ]),
      ),
    );
  }

  // ---- منصة الكلاسيكي TOP3 بإطارات SVGA ----

  Widget _podiumCard(Map<String, dynamic> room, int rank,
      {required bool big}) {
    return GestureDetector(
      onTap: () => _enter(room),
      child: Stack(fit: StackFit.expand, children: [
        ClipRRect(
            borderRadius: BorderRadius.circular(10),
            child: _coverFill(room)),
        Positioned.fill(
          child: IgnorePointer(
            child: SVGAEasyPlayer(
              key: ValueKey('top-frame-$rank-${room['id']}'),
              assetsName: 'assets/tgparty/rooms/top${rank}room.svga',
              fit: BoxFit.fill,
              loops: true,
              volume: 0,
              muted: true,
            ),
          ),
        ),
        PositionedDirectional(
          top: big ? 44 : 36,
          end: 6,
          child: _lockBadge(room),
        ),
        Positioned(
          left: 0,
          right: 0,
          bottom: 0,
          child: Container(
            padding: const EdgeInsets.fromLTRB(14, 14, 14, 12),
            decoration: const BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [Colors.transparent, Color(0xD9000000)],
              ),
            ),
            child: Row(children: [
              Expanded(
                child: Text('${room['name'] ?? 'غرفة'}',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                        color: Colors.white,
                        fontSize: big ? 16 : 12.5,
                        fontWeight: FontWeight.w600)),
              ),
              _visitorsCount(room, color: Colors.white),
            ]),
          ),
        ),
      ]),
    );
  }

  Widget _classicPodium(List<Map<String, dynamic>> rooms) {
    if (rooms.isEmpty) return const SizedBox.shrink();
    final screenW = MediaQuery.sizeOf(context).width;
    final bigH = screenW * 0.58;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 5),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Expanded(
          child: SizedBox(
              height: bigH, child: _podiumCard(rooms[0], 1, big: true)),
        ),
        const SizedBox(width: 6),
        SizedBox(
          width: screenW * 0.33,
          child: Column(children: [
            if (rooms.length > 1)
              SizedBox(
                  height: bigH / 2 - 3,
                  child: _podiumCard(rooms[1], 2, big: false)),
            const SizedBox(height: 6),
            if (rooms.length > 2)
              SizedBox(
                  height: bigH / 2 - 3,
                  child: _podiumCard(rooms[2], 3, big: false)),
          ]),
        ),
      ]),
    );
  }

  // ---- بطاقة الشبكة RoomCardBody (نقي/ميكو/زجاجي/سنابي) ----

  Widget _gridCard(Map<String, dynamic> room,
      {int? rank, bool nameBelow = false, bool glass = false}) {
    final card = GestureDetector(
      onTap: () => _enter(room),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(glass ? 16 : 8),
        child: Stack(fit: StackFit.expand, children: [
          _coverFill(room),
          if (rank != null && rank <= 3)
            Positioned.fill(
              child: IgnorePointer(
                child: SVGAEasyPlayer(
                  key: ValueKey('grid-frame-$rank-${room['id']}'),
                  assetsName: 'assets/tgparty/rooms/top${rank}room.svga',
                  fit: BoxFit.fill,
                  loops: true,
                  volume: 0,
                  muted: true,
                ),
              ),
            ),
          PositionedDirectional(
            top: rank != null ? 20 : 10,
            start: rank != null ? 12 : 5,
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(mainAxisSize: MainAxisSize.min, children: [
                    _flag(room, w: 25, h: 18),
                    _ownerAvatar(room, 24),
                  ]),
                  const SizedBox(height: 6),
                  _typeBadge(room),
                ]),
          ),
          PositionedDirectional(
            top: rank != null ? 20 : 5,
            end: 5,
            child: _lockBadge(room),
          ),
          if (!nameBelow)
            Positioned(
              left: 0,
              right: 0,
              bottom: 0,
              child: Container(
                padding: const EdgeInsets.fromLTRB(8, 16, 8, 6),
                decoration: const BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [Colors.transparent, Color(0xD9000000)],
                  ),
                ),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(children: [
                        Expanded(
                          child: Text('${room['name'] ?? 'غرفة'}',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                  color: Colors.white,
                                  fontSize: 14,
                                  fontWeight: FontWeight.w600)),
                        ),
                        _visitorsCount(room,
                            color: Colors.white,
                            pill: _look == 'sticky_tabs'),
                      ]),
                      if ('${room['description'] ?? ''}'.isNotEmpty)
                        Text('${room['description']}',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                                color: Colors.white70, fontSize: 12)),
                    ]),
              ),
            ),
        ]),
      ),
    );
    if (!nameBelow) return card;
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Expanded(child: card),
      const SizedBox(height: 6),
      Text('${room['name'] ?? 'غرفة'}',
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: TextStyle(
              color: HL.text, fontSize: 13, fontWeight: FontWeight.w600)),
      if ('${room['description'] ?? ''}'.isNotEmpty)
        Text('${room['description']}',
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(color: HL.textSecondary, fontSize: 11)),
    ]);
  }

  Widget _ownerAvatar(Map<String, dynamic> room, double size) {
    final url = '${room['ownerImage'] ?? ''}';
    if (!url.startsWith('http')) return const SizedBox.shrink();
    return ClipOval(
      child: SizedBox(
          width: size,
          height: size,
          child: HappyNetworkImage(url, fit: BoxFit.cover)),
    );
  }

  Widget _grid(List<Map<String, dynamic>> rooms,
      {double ratio = 0.85,
      double spacing = 10,
      bool frames = false,
      bool nameBelow = false,
      bool glass = false}) {
    return GridView.builder(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      padding: const EdgeInsets.symmetric(horizontal: 10),
      gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: 2,
        crossAxisSpacing: spacing,
        mainAxisSpacing: spacing,
        childAspectRatio: ratio,
      ),
      itemCount: rooms.length,
      itemBuilder: (context, i) => _gridCard(rooms[i],
          rank: frames ? i + 1 : null, nameBelow: nameBelow, glass: glass),
    );
  }

  // ---- بطاقة عصري flat ----

  Widget _flatCard(Map<String, dynamic> room) {
    return GestureDetector(
      onTap: () => _enter(room),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Expanded(
          child: ClipRRect(
            borderRadius: BorderRadius.circular(10),
            child: Stack(fit: StackFit.expand, children: [
              _coverFill(room),
              PositionedDirectional(
                top: 8,
                end: 8,
                child: Container(
                  padding:
                      const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                  decoration: BoxDecoration(
                    color: Colors.black.withValues(alpha: 0.45),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Row(mainAxisSize: MainAxisSize.min, children: [
                    Text('${_visitors(room)}',
                        style: const TextStyle(
                            color: Colors.white,
                            fontSize: 11,
                            fontWeight: FontWeight.w600)),
                    const SizedBox(width: 3),
                    Icon(Icons.signal_cellular_alt,
                        size: 14, color: HL.primary),
                  ]),
                ),
              ),
              PositionedDirectional(top: 35, end: 8, child: _lockBadge(room)),
              PositionedDirectional(
                bottom: 8,
                end: 8,
                child: _typeBadge(room, flat: true),
              ),
              PositionedDirectional(
                bottom: 8,
                start: 8,
                child: _ownerAvatar(room, 22),
              ),
            ]),
          ),
        ),
        const SizedBox(height: 6),
        Row(children: [
          Flexible(
            child: Text('${room['name'] ?? 'غرفة'}',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                    color: HL.text,
                    fontSize: 12,
                    fontWeight: FontWeight.w500)),
          ),
          const SizedBox(width: 4),
          _flag(room, w: 18, h: 18),
        ]),
        if ('${room['description'] ?? ''}'.isNotEmpty)
          Text('${room['description']}',
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(color: HL.textSecondary, fontSize: 10)),
      ]),
    );
  }

  // ---- تبويب «أنا» الكلاسيكي ----

  Widget _meBody() {
    final mine = _myRoom;
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16),
        child: mine != null ? _myHeroCard(mine) : _createHeroCard(),
      ),
      const SizedBox(height: 20),
      Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16),
        child: Container(
          height: 44,
          padding: const EdgeInsets.all(4),
          decoration: BoxDecoration(
            color: HL.surfaceAlt,
            borderRadius: BorderRadius.circular(999),
          ),
          child: Row(children: [
            for (var i = 0; i < 3; i++)
              Expanded(
                child: GestureDetector(
                  onTap: () => setState(() => _chip = i),
                  child: Container(
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      color: _chip == i ? HL.card : Colors.transparent,
                      borderRadius: BorderRadius.circular(999),
                      border: _chip == i
                          ? Border.all(color: HL.border)
                          : null,
                    ),
                    child: Text(
                        const ['الأصدقاء', 'أتابعهم', 'غرفة جديدة'][i],
                        style: TextStyle(
                            color: HL.text,
                            fontSize: 14,
                            fontWeight: _chip == i
                                ? FontWeight.w700
                                : FontWeight.w400)),
                  ),
                ),
              ),
          ]),
        ),
      ),
      const SizedBox(height: 16),
      Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16),
        child: Text(
            const ['غرف أصدقائك الآن', 'غرف من تتابعهم الآن', 'أحدث الغرف']
                [_chip],
            style: TextStyle(
                color: HL.text, fontSize: 14, fontWeight: FontWeight.w700)),
      ),
      const SizedBox(height: 8),
      if (_popular.isEmpty)
        _emptyRooms()
      else
        for (final room in _chip == 2 ? _fresh : _popular)
          _meRoomRow(room),
    ]);
  }

  Widget _myHeroCard(Map<String, dynamic> room) {
    final visitors = _visitors(room);
    return GestureDetector(
      onTap: () => _enter(room),
      child: Container(
        height: 188,
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(24),
          gradient: LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: [HL.primary, HL.primary.withValues(alpha: 0.85)],
          ),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            if (visitors > 0)
              Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: Colors.black.withValues(alpha: 0.35),
                  borderRadius: BorderRadius.circular(999),
                ),
                child: Row(mainAxisSize: MainAxisSize.min, children: [
                  Container(
                      width: 8,
                      height: 8,
                      decoration: const BoxDecoration(
                          color: Colors.green, shape: BoxShape.circle)),
                  const SizedBox(width: 5),
                  const Text('مباشر الآن',
                      style: TextStyle(color: Colors.white, fontSize: 11)),
                ]),
              ),
            const Spacer(),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
              decoration: BoxDecoration(
                color: Colors.white.withValues(alpha: 0.25),
                borderRadius: BorderRadius.circular(999),
              ),
              child: const Text('غرفتي',
                  style: TextStyle(color: Colors.white, fontSize: 11)),
            ),
          ]),
          const Spacer(),
          Row(children: [
            Container(
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(16),
                border: Border.all(
                    color: Colors.white.withValues(alpha: 0.7), width: 2),
              ),
              child: _cover(room, 76, radius: 14),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('${room['name'] ?? 'غرفتي'}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                            color: Colors.white,
                            fontSize: 19,
                            fontWeight: FontWeight.w800)),
                    const SizedBox(height: 4),
                    Row(children: [
                      const Icon(Icons.people_outline,
                          color: Colors.white70, size: 16),
                      const SizedBox(width: 4),
                      Text('$visitors في الغرفة',
                          style: const TextStyle(
                              color: Colors.white70, fontSize: 13)),
                    ]),
                  ]),
            ),
          ]),
          const SizedBox(height: 12),
          Container(
            height: 40,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(999),
            ),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              Icon(Icons.mic_rounded, size: 18, color: HL.primary),
              const SizedBox(width: 6),
              Text(visitors > 0 ? 'دخول الغرفة' : 'فتح الغرفة',
                  style: TextStyle(
                      color: HL.primary,
                      fontSize: 14,
                      fontWeight: FontWeight.w800)),
            ]),
          ),
        ]),
      ),
    );
  }

  Widget _createHeroCard() {
    return GestureDetector(
      onTap: _createRoom,
      child: Container(
        height: 188,
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(24),
          gradient: LinearGradient(
            begin: AlignmentDirectional.topStart,
            end: AlignmentDirectional.bottomEnd,
            colors: [HL.primary, HL.primary.withValues(alpha: 0.92)],
          ),
        ),
        child: Column(children: [
          const Spacer(),
          const Icon(Icons.meeting_room_outlined,
              color: Colors.white, size: 64),
          const SizedBox(height: 8),
          const Text('ليس لديك غرفة بعد',
              style: TextStyle(
                  color: Colors.white,
                  fontSize: 19,
                  fontWeight: FontWeight.w800)),
          const SizedBox(height: 4),
          const Text('أنشئ غرفتك وادعُ أصدقاءك',
              style: TextStyle(color: Colors.white70, fontSize: 13)),
          const Spacer(),
          Container(
            height: 40,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(999),
            ),
            child: Text('إنشاء غرفتي',
                style: TextStyle(
                    color: HL.primary,
                    fontSize: 14,
                    fontWeight: FontWeight.w800)),
          ),
        ]),
      ),
    );
  }

  Widget _meRoomRow(Map<String, dynamic> room) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
      child: GestureDetector(
        onTap: () => _enter(room),
        child: Container(
          height: 88,
          padding: const EdgeInsets.symmetric(horizontal: 16),
          decoration: BoxDecoration(
            color: HL.card,
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: HL.border),
          ),
          child: Row(children: [
            _cover(room, 64, radius: 12),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('${room['name'] ?? 'غرفة'}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                            color: HL.text,
                            fontSize: 15,
                            fontWeight: FontWeight.w800)),
                    const SizedBox(height: 3),
                    Row(children: [
                      _ownerAvatar(room, 20),
                      const SizedBox(width: 5),
                      Flexible(
                        child: Text(
                            'صاحب الغرفة: ${room['ownerName'] ?? '—'}',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                                color: HL.textSecondary, fontSize: 13)),
                      ),
                    ]),
                    const SizedBox(height: 3),
                    Row(children: [
                      Container(
                          width: 8,
                          height: 8,
                          decoration: BoxDecoration(
                              color: HL.primary, shape: BoxShape.circle)),
                      const SizedBox(width: 5),
                      Text('${_visitors(room)} مستمعين',
                          style: TextStyle(
                              color: HL.textSecondary, fontSize: 12)),
                    ]),
                  ]),
            ),
            Container(
              height: 36,
              padding: const EdgeInsets.symmetric(horizontal: 18),
              alignment: Alignment.center,
              decoration: BoxDecoration(
                color: HL.primary.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(999),
                border: Border.all(color: HL.primary),
              ),
              child: Text('دخول',
                  style: TextStyle(
                      color: HL.primary, fontWeight: FontWeight.w700)),
            ),
          ]),
        ),
      ),
    );
  }

  Widget _emptyRooms() {
    return Padding(
      padding: const EdgeInsets.all(32),
      child: Column(children: [
        Icon(Icons.meeting_room_outlined, size: 56, color: HL.textSecondary),
        const SizedBox(height: 12),
        Text('لا توجد غرف الآن', style: TextStyle(color: HL.text)),
        const SizedBox(height: 12),
        FilledButton(onPressed: _createRoom, child: const Text('إنشاء غرفتي')),
      ]),
    );
  }

  Widget _eventsBody() => SizedBox(
        height: MediaQuery.sizeOf(context).height * 0.7,
        child: EventsHubBody(accessToken: widget.accessToken),
      );

  // ---- أجسام الأشكال ----

  Widget _classicBody() {
    if (_tab == 0) return _meBody();
    if (_tab == 2) return _eventsBody();
    final rooms = _popular;
    if (rooms.isEmpty) return _emptyRooms();
    return Column(children: [
      _roomsBanner(),
      _rankCarousel(),
      const SizedBox(height: 10),
      _photoPodium(rooms),
      const SizedBox(height: 12),
      for (final room in rooms.skip(3)) ...[
        _classicRow(room),
        const SizedBox(height: 12),
      ],
    ]);
  }

  Widget _naqiBody() {
    if (_tab == 3) return _eventsBody();
    final rooms = _tab == 2 && _country.isNotEmpty
        ? _popular
            .where((r) => '${r['country'] ?? ''}'.contains(_country))
            .toList()
        : _popular;
    if (rooms.isEmpty) return _emptyRooms();
    return Column(children: [
      if (_tab == 1) ...[
        SizedBox(
          height: 40,
          child: SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 10),
            child: Row(children: [
              for (var i = 0; i < 3; i++)
                Padding(
                  padding: const EdgeInsetsDirectional.only(end: 8),
                  child: GestureDetector(
                    onTap: () => setState(() => _chip = i),
                    child: Container(
                      padding: const EdgeInsets.symmetric(
                          horizontal: 15, vertical: 5.5),
                      decoration: BoxDecoration(
                        gradient: _chip == i
                            ? LinearGradient(colors: [
                                HL.primary,
                                const Color(0xFFFFF3B0),
                                HL.primary.withValues(alpha: 0.5),
                              ])
                            : null,
                        color: _chip == i ? null : HL.card,
                        borderRadius: BorderRadius.circular(5.5),
                      ),
                      child: Text(
                          const ['🎉 الموصى به', '✨ الأصدقاء', '✨ PK متعدد']
                              [i],
                          style: TextStyle(
                              color: _chip == i
                                  ? HL.onPrimary
                                  : HL.text.withValues(alpha: 0.4),
                              fontSize: 12,
                              fontWeight: _chip == i
                                  ? FontWeight.w600
                                  : FontWeight.w500)),
                    ),
                  ),
                ),
            ]),
          ),
        ),
        const SizedBox(height: 6),
      ],
      _grid(rooms.take(6).toList(), spacing: 17.5, frames: true),
      if (rooms.length > 6) ...[
        const SizedBox(height: 10),
        _grid(rooms.skip(6).toList(), spacing: 10),
      ],
    ]);
  }

  Widget _asriBody() {
    if (_tab == 2) return _eventsBody();
    final rooms = _tab == 0
        ? (_chip == 3 ? _fresh : _popular)
        : _popular;
    return Column(children: [
      if (_tab == 0)
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 10),
          child: Row(children: [
            for (var i = 0; i < 4; i++)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 3),
                child: GestureDetector(
                  onTap: () => setState(() => _chip = i),
                  child: Container(
                    padding: const EdgeInsets.symmetric(
                        horizontal: 12, vertical: 10),
                    decoration: BoxDecoration(
                      color: _chip == i ? HL.primary : HL.field,
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: Text(
                        const ['الكل', 'انضممت', 'متابَعاتي', 'غرفة جديدة'][i],
                        style: TextStyle(
                            color:
                                _chip == i ? Colors.white : HL.textSecondary,
                            fontSize: _chip == i ? 12 : 13,
                            fontWeight: _chip == i
                                ? FontWeight.w600
                                : FontWeight.w400)),
                  ),
                ),
              ),
          ]),
        )
      else
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
          child: Row(children: [
            GestureDetector(
              onTap: () => setState(() => _asriGrid = !_asriGrid),
              child: Icon(
                  _asriGrid
                      ? Icons.grid_view_rounded
                      : Icons.view_list_rounded,
                  size: 22,
                  color: HL.icon),
            ),
            const SizedBox(width: 10),
            GestureDetector(
              onTap: _pickCountry,
              child: Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                decoration: BoxDecoration(
                  color: HL.field,
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Row(mainAxisSize: MainAxisSize.min, children: [
                  Icon(Icons.keyboard_arrow_down, size: 18, color: HL.icon),
                  if (_country.isNotEmpty) ...[
                    Text(_country,
                        style: TextStyle(
                            color: HL.text,
                            fontSize: 12,
                            fontWeight: FontWeight.w500)),
                    const SizedBox(width: 4),
                  ],
                  Icon(Icons.public, size: 18, color: HL.primary),
                ]),
              ),
            ),
            const Spacer(),
            Text('مقترح',
                style: TextStyle(
                    color: HL.text,
                    fontSize: 16,
                    fontWeight: FontWeight.w600)),
          ]),
        ),
      const SizedBox(height: 8),
      if (rooms.isEmpty)
        _emptyRooms()
      else if (_asriGrid)
        GridView.builder(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          padding: const EdgeInsets.symmetric(horizontal: 10),
          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: 2,
            crossAxisSpacing: 10,
            mainAxisSpacing: 10,
            childAspectRatio: 0.75,
          ),
          itemCount: rooms.length,
          itemBuilder: (context, i) => _flatCard(rooms[i]),
        )
      else
        for (final room in rooms) ...[
          _classicRow(room),
          const SizedBox(height: 10),
        ],
    ]);
  }

  Future<void> _pickCountry() async {
    final countries = <String>{
      for (final r in _rooms)
        if ('${r['country'] ?? ''}'.trim().isNotEmpty)
          '${r['country']}'.trim(),
    }.toList();
    final picked = await showModalBottomSheet<String>(
      context: context,
      builder: (context) => ListView(
        shrinkWrap: true,
        children: [
          ListTile(
            leading: const Icon(Icons.public),
            title: const Text('العالمي'),
            onTap: () => Navigator.pop(context, ''),
          ),
          for (final c in countries)
            ListTile(
              title: Text(c),
              trailing: _country == c ? const Icon(Icons.check) : null,
              onTap: () => Navigator.pop(context, c),
            ),
        ],
      ),
    );
    if (picked != null && mounted) setState(() => _country = picked);
  }

  Widget _zujajiBody() {
    if (_tab == 2) return _eventsBody();
    final rooms = _popular;
    if (rooms.isEmpty) return _emptyRooms();
    return Column(children: [
      _roomsBanner(),
      _grid(rooms, ratio: 0.78, spacing: 12, nameBelow: true, glass: true),
    ]);
  }

  Widget _micoRow(Map<String, dynamic> room) {
    // صف ميكو من الملف: تدرج وردي FAE6FA إلى سماوي EEFBFF، حد
    // 0x80F0B8E6، نصف قطر 20، غلاف 78 نصف قطر 14.
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 3),
      child: GestureDetector(
        onTap: () => _enter(room),
        child: Container(
          padding: const EdgeInsets.all(6),
          decoration: BoxDecoration(
            gradient: const LinearGradient(
                colors: [Color(0xFFFAE6FA), Color(0xFFEEFBFF)]),
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: const Color(0x80F0B8E6), width: 0.8),
          ),
          child: Row(children: [
            _cover(room, 78, radius: 14),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Row(children: [
                      _flag(room, w: 18, h: 14),
                      Flexible(
                        child: Text('${room['name'] ?? 'غرفة'}',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                                color: Color(0xFF1F1B2E),
                                fontSize: 15,
                                fontWeight: FontWeight.w600)),
                      ),
                    ]),
                    if ('${room['description'] ?? ''}'.isNotEmpty)
                      Padding(
                        padding: const EdgeInsets.only(top: 3),
                        child: Text('${room['description']}',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                                color: Color(0xFF5F5F70), fontSize: 12)),
                      ),
                    const SizedBox(height: 6),
                    Row(children: [
                      _lockBadge(room),
                      const Spacer(),
                      Text('${_visitors(room)}',
                          style: const TextStyle(
                              color: Color(0xFF5F5F70),
                              fontSize: 14,
                              fontWeight: FontWeight.w600,
                              fontStyle: FontStyle.italic)),
                      const SizedBox(width: 4),
                      const Icon(Icons.equalizer_rounded,
                          size: 16, color: Color(0xFF5F5F70)),
                    ]),
                  ]),
            ),
          ]),
        ),
      ),
    );
  }

  Widget _micoBody() {
    final rooms = _tab == 2 ? _fresh : _popular;
    if (rooms.isEmpty) return _emptyRooms();
    return Column(children: [
      _roomsBanner(),
      for (final room in rooms) _micoRow(room)
    ]);
  }

  Widget _snapyBody() {
    if (_tab == 2) return _eventsBody();
    if (_tab == 0) {
      if (_popular.isEmpty) return _emptyRooms();
      return Column(children: [
        _roomsBanner(),
        for (final room in _popular) _micoRow(room)
      ]);
    }
    final rooms = _popular;
    if (rooms.isEmpty) return _emptyRooms();
    return Column(children: [
      _roomsBanner(),
      _grid(rooms, ratio: 1.0, spacing: 8),
    ]);
  }

  // ---- Naddy Star (nuo) ----


  // ---- بانر قائمة الغرف (banners.strip / rooms_list في TGParty) ----
  // البيانات من لوحة التحكم عبر عقد البانرات؛ وعند فراغها يظهر
  // البانر الأخضر بالمايك كما في صورة طاهر حتى يرفع الأدمن بانره.
  Widget _roomsBanner() {
    final compact = HL.look('banners_splash.carousel') == 'compact';
    final withImages = _banners
        .where((b) => '${b['imageUrl'] ?? b['img'] ?? b['image'] ?? ''}'
            .trim()
            .isNotEmpty)
        .toList();
    Widget greenDefault() => Container(
          decoration: const BoxDecoration(
            gradient: LinearGradient(
              begin: Alignment.centerRight,
              end: Alignment.centerLeft,
              colors: [Color(0xFF0B6B3A), Color(0xFF159947), Color(0xFF0B6B3A)],
            ),
          ),
          child: Stack(children: [
            for (var i = 0; i < 5; i++)
              Positioned(
                right: 18.0 + i * 34,
                top: 14.0 + (i % 2) * 62,
                child: Container(
                  width: 54, height: 54,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    border: Border.all(color: Colors.white24, width: 10),
                  ),
                ),
              ),
            const Center(
              child: Icon(Icons.mic, size: 64, color: Colors.white),
            ),
          ]),
        );
    return Padding(
      padding: const EdgeInsets.fromLTRB(10, 4, 10, 10),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(18),
        child: SizedBox(
          height: 132,
          child: withImages.isEmpty
              ? greenDefault()
              : Stack(children: [
                  PageView.builder(
                    controller: _bannerController,
                    itemCount: withImages.length,
                    onPageChanged: (i) => setState(() => _bannerPage = i),
                    itemBuilder: (context, i) {
                      final banner = withImages[i];
                      final imageUrl =
                          '${banner['imageUrl'] ?? banner['img'] ?? banner['image'] ?? ''}';
                      return HappyNetworkImage(imageUrl, fit: BoxFit.cover);
                    },
                  ),
                  if (withImages.length > 1)
                    PositionedDirectional(
                      start: compact ? 0 : 15,
                      end: compact ? 0 : null,
                      bottom: compact ? 0 : 2,
                      child: Row(
                        mainAxisAlignment: compact
                            ? MainAxisAlignment.center
                            : MainAxisAlignment.start,
                        children: [
                          for (var i = 0; i < withImages.length; i++)
                            Container(
                              width: i == _bannerPage
                                  ? (compact ? 10 : 12)
                                  : (compact ? 10 : 8),
                              height: compact ? 4 : 8,
                              margin: const EdgeInsetsDirectional.only(end: 4),
                              decoration: BoxDecoration(
                                color: i == _bannerPage
                                    ? Colors.white
                                    : Colors.white54,
                                borderRadius: BorderRadius.circular(4),
                              ),
                            ),
                        ],
                      ),
                    ),
                ]),
        ),
      ),
    );
  }

  // ---- كاروسيل بطاقات الترتيب العريضة كما في الصورة:
  // سحر النجمة في الوسط كاملة والجاذبية والثراء مقصوصتان جانبيًا ----
  Widget _rankCarousel() {
    final cards = <(Uint8List, String, String)>[
      (naddyCardCpBytes, 'جاذبية', 'charm'),
      (naddyCardGamesBytes, 'سحر النجمة', 'games'),
      (naddyCardWealthBytes, 'ثراء', 'wealth'),
    ];
    return SizedBox(
      height: 104,
      child: PageView.builder(
        controller: PageController(viewportFraction: 0.72, initialPage: 1),
        itemCount: cards.length,
        itemBuilder: (context, i) {
          final top = _topRanking[cards[i].$3] ?? const [];
          return Padding(
            padding: const EdgeInsets.symmetric(horizontal: 5),
            child: GestureDetector(
              onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(
                  builder: (_) => RankScreen(
                      accessToken: widget.accessToken,
                      apiBase: widget.apiBase))),
              child: ClipRRect(
                borderRadius: BorderRadius.circular(14),
                child: Stack(fit: StackFit.expand, children: [
                  Image.memory(cards[i].$1, fit: BoxFit.cover),
                  Positioned(
                    top: 8, left: 0, right: 0,
                    child: Text(cards[i].$2,
                        textAlign: TextAlign.center,
                        style: const TextStyle(
                            color: Colors.white,
                            fontSize: 16,
                            fontWeight: FontWeight.w800,
                            shadows: [Shadow(blurRadius: 4, color: Colors.black54)])),
                  ),
                  if (top.isNotEmpty)
                    Positioned(
                      left: 0, right: 0, bottom: 8,
                      child: Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          for (final user in top.take(3))
                            Padding(
                              padding: const EdgeInsets.symmetric(horizontal: 6),
                              child: Column(mainAxisSize: MainAxisSize.min, children: [
                                ClipOval(
                                  child: SizedBox(
                                    width: 40, height: 40,
                                    child: '${user['avatarUrl'] ?? ''}'.isNotEmpty
                                        ? HappyNetworkImage('${user['avatarUrl']}', fit: BoxFit.cover)
                                        : Container(
                                            color: Colors.white24,
                                            alignment: Alignment.center,
                                            child: const Icon(Icons.person, color: Colors.white, size: 22)),
                                  ),
                                ),
                                const SizedBox(height: 2),
                                SizedBox(
                                  width: 64,
                                  child: Text('${user['name'] ?? ''}',
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                      textAlign: TextAlign.center,
                                      style: const TextStyle(
                                          color: Colors.white,
                                          fontSize: 11,
                                          fontWeight: FontWeight.w700,
                                          shadows: [Shadow(blurRadius: 3, color: Colors.black54)])),
                                ),
                              ]),
                            ),
                        ],
                      ),
                    ),
                ]),
              ),
            ),
          );
        },
      ),
    );
  }

  // ---- منصة الصورة: TOP1 كبيرة وTOP2/TOP3 مكدّستان بجانبها ----
  Widget _photoPodium(List<Map<String, dynamic>> rooms) {
    if (rooms.isEmpty) return const SizedBox.shrink();
    return _classicPodium(rooms);
  }

  Widget _nuoRankCards() {
    // بطاقات الترتيب تحت البانر كما في صورة طاهر: سحر النجمة،
    // الجاذبية، الثراء — بصور بطاقات الملف نفسها.
    final cards = <(Uint8List, String)>[
      (naddyCardGamesBytes, 'سحر النجمة'),
      (naddyCardCpBytes, 'جاذبية'),
      (naddyCardWealthBytes, 'ثراء'),
    ];
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 10),
      child: Row(children: [
        for (var i = 0; i < cards.length; i++) ...[
          if (i > 0) const SizedBox(width: 8),
          Expanded(
            child: GestureDetector(
              onTap: () => setState(() => _tab = 1),
              child: AspectRatio(
                aspectRatio: 1,
                child: Stack(fit: StackFit.expand, children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(14),
                    child: Image.memory(cards[i].$1, fit: BoxFit.cover),
                  ),
                  PositionedDirectional(
                    top: 8,
                    start: 10,
                    child: Text(cards[i].$2,
                        style: const TextStyle(
                            color: Colors.white,
                            fontSize: 15,
                            fontWeight: FontWeight.w800,
                            shadows: [
                              Shadow(blurRadius: 4, color: Colors.black54)
                            ])),
                  ),
                ]),
              ),
            ),
          ),
        ],
      ]),
    );
  }

  Widget _nuoChips() {
    Widget chip(int value, String label, {Widget? lead}) {
      final on = _chip == value;
      return Padding(
        padding: const EdgeInsetsDirectional.only(end: 8),
        child: GestureDetector(
          onTap: () => setState(() => _chip = value),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
            decoration: BoxDecoration(
              color: on ? HL.primary : HL.card,
              borderRadius: BorderRadius.circular(20),
            ),
            child: Row(mainAxisSize: MainAxisSize.min, children: [
              if (lead != null) ...[lead, const SizedBox(width: 4)],
              Text(label,
                  style: TextStyle(
                      color: on ? HL.onPrimary : HL.text,
                      fontSize: 13,
                      fontWeight: FontWeight.w700)),
            ]),
          ),
        ),
      );
    }

    return Padding(
      padding: const EdgeInsetsDirectional.only(start: 10, top: 2, bottom: 4),
      child: Align(
        alignment: AlignmentDirectional.centerStart,
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          chip(0, 'الأكثر شعبية',
              lead: Image.memory(naddyFlameBytes, width: 16, height: 16)),
          chip(1, 'غرفة جديدة'),
        ]),
      ),
    );
  }

  Widget _nuoPodium(List<Map<String, dynamic>> rooms) {
    if (rooms.isEmpty) return const SizedBox.shrink();
    final frames = [naddyFrame1Bytes, naddyFrame2Bytes, naddyFrame3Bytes];
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        for (var i = 0; i < 3; i++) ...[
          if (i > 0) const SizedBox(width: 6),
          Expanded(
            child: i < rooms.length
                ? GestureDetector(
                    onTap: () => _enter(rooms[i]),
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          AspectRatio(
                            aspectRatio: 1,
                            child: LayoutBuilder(
                              builder: (context, box) => Stack(
                                  fit: StackFit.expand,
                                  children: [
                                    Positioned.directional(
                                      textDirection:
                                          Directionality.of(context),
                                      start: box.maxWidth * (40 / 420),
                                      top: box.maxHeight * (70 / 420),
                                      end: box.maxWidth * (1 - 380 / 420),
                                      bottom:
                                          box.maxHeight * (1 - 400 / 420),
                                      child: _coverFill(rooms[i]),
                                    ),
                                    IgnorePointer(
                                      child: Image.memory(frames[i],
                                          fit: BoxFit.fill),
                                    ),
                                    PositionedDirectional(
                                      start: box.maxWidth * (60 / 420),
                                      bottom:
                                          box.maxHeight * (1 - 365 / 420),
                                      child: Container(
                                        padding: const EdgeInsets.symmetric(
                                            horizontal: 6, vertical: 2),
                                        decoration: BoxDecoration(
                                          color: HL.card
                                              .withValues(alpha: 0.8),
                                          borderRadius:
                                              BorderRadius.circular(20),
                                        ),
                                        child: Row(
                                            mainAxisSize: MainAxisSize.min,
                                            children: [
                                              Text('${_visitors(rooms[i])}',
                                                  style: TextStyle(
                                                      color: HL.text,
                                                      fontSize: 12,
                                                      fontWeight:
                                                          FontWeight.w700)),
                                              const SizedBox(width: 3),
                                              Icon(Icons.bar_chart_rounded,
                                                  color: HL.primary,
                                                  size: 14),
                                            ]),
                                      ),
                                    ),
                                  ]),
                            ),
                          ),
                          const SizedBox(height: 4),
                          Row(children: [
                            _flag(rooms[i], w: 18, h: 14),
                            Flexible(
                              child: Text('${rooms[i]['name'] ?? 'غرفة'}',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                      color: HL.text,
                                      fontSize: 13,
                                      fontWeight: FontWeight.w700)),
                            ),
                          ]),
                        ]),
                  )
                : const SizedBox.shrink(),
          ),
        ],
      ]),
    );
  }

  Widget _nuoRow(Map<String, dynamic> room) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      child: GestureDetector(
        onTap: () => _enter(room),
        child: Container(
          padding: const EdgeInsets.all(8),
          decoration: BoxDecoration(
            color: HL.card,
            borderRadius: BorderRadius.circular(12),
          ),
          child: Row(children: [
            _cover(room, 80, radius: 10),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Row(children: [
                      _flag(room, w: 18, h: 14),
                      Flexible(
                        child: Text('${room['name'] ?? 'غرفة'}',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                                color: HL.text,
                                fontSize: 15,
                                fontWeight: FontWeight.w700)),
                      ),
                    ]),
                    const SizedBox(height: 4),
                    Text('${room['description'] ?? room['ownerName'] ?? ''}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style:
                            TextStyle(color: HL.textSecondary, fontSize: 12)),
                    const SizedBox(height: 6),
                    Row(children: [
                      _ownerAvatar(room, 20),
                      const SizedBox(width: 4),
                      Text('ID: ${room['roomCode'] ?? room['id'] ?? ''}',
                          style: TextStyle(
                              color: HL.textSecondary, fontSize: 11)),
                      const SizedBox(width: 6),
                      _lockBadge(room),
                    ]),
                  ]),
            ),
            const SizedBox(width: 6),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
              decoration: BoxDecoration(
                color: HL.surfaceAlt,
                borderRadius: BorderRadius.circular(20),
              ),
              child: Row(mainAxisSize: MainAxisSize.min, children: [
                Image.memory(naddyFlameBytes, width: 14, height: 14),
                const SizedBox(width: 3),
                Text('${_visitors(room)}',
                    style: TextStyle(
                        color: HL.text,
                        fontSize: 12,
                        fontWeight: FontWeight.w700)),
              ]),
            ),
          ]),
        ),
      ),
    );
  }

  Widget _nuoBody() {
    if (_tab == 0) return _meBody();
    if (_tab == 2) return _eventsBody();
    final rooms = _chip == 1 ? _fresh : _popular;
    return Column(children: [
      _roomsBanner(),
      _rankCarousel(),
      const SizedBox(height: 10),
      if (rooms.isEmpty)
        _emptyRooms()
      else ...[
        _photoPodium(rooms),
        const SizedBox(height: 8),
        for (final room in rooms.skip(3)) _nuoRow(room),
      ],
    ]);
  }

  // ---- الهيدر والبناء ----

  Widget _header() {
    final look = _look;
    switch (look) {
      case 'nuo':
        return ThemeHeader(
          child: SafeArea(
            bottom: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(10, 8, 10, 10),
              child: Row(children: [
                Expanded(
                    child: _textTabs(const ['أنا', 'الأكثر شعبية', 'الفعاليات'],
                        ink: HL.onHeader,
                        muted: HL.onHeader.withValues(alpha: 0.55),
                        indicator: HL.primary)),
                _iconButton(
                    Image.memory(naddySearchBytes, width: 26, height: 26),
                    _search),
                _iconButton(
                    Image.memory(naddyOpenRoomBytes, width: 26, height: 26),
                    _startLive),
              ]),
            ),
          ),
        );
      case 'mico':
        return ThemeHeader(
          child: SafeArea(
            bottom: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(10, 8, 10, 10),
              child: Row(children: [
                Expanded(
                    child: _textTabs(const ['متابعة', 'الرائج', 'غرفة جديدة'],
                        ink: HL.onHeader,
                        muted: HL.onHeader.withValues(alpha: 0.55),
                        indicator: HL.primary)),
                _iconButton(
                    Image.memory(micoRankingBytes, width: 26, height: 26),
                    () => setState(() => _tab = 1)),
                _iconButton(
                    Image.memory(micoSearchBytes, width: 26, height: 26),
                    _search),
                _iconButton(
                    Image.memory(micoStartLiveBytes, width: 26, height: 26),
                    _startLive),
              ]),
            ),
          ),
        );
      case 'snapy':
        return ThemeHeader(
          child: SafeArea(
            bottom: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(10, 8, 10, 10),
              child: Row(children: [
                Expanded(
                    child: _textTabs(const ['أتابعهم', 'لك', 'الفعاليات', 'استكشف'],
                        ink: HL.onHeader,
                        muted: HL.onHeader.withValues(alpha: 0.55),
                        indicator: HL.primary)),
                _iconButton(
                    Image.memory(snapyRankBytes, width: 24, height: 24),
                    () => setState(() => _tab = 1)),
                _iconButton(
                    Icon(Icons.search, size: 24.5, color: HL.onHeader),
                    _search),
                _iconButton(
                    Icon(Icons.add_circle_outline,
                        size: 24.5, color: HL.onHeader),
                    _startLive),
              ]),
            ),
          ),
        );
      case 'header_tabs':
        return SafeArea(
          bottom: false,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
            child: Row(children: [
              _iconButton(
                  Icon(Icons.add_circle_outline, size: 30, color: HL.icon),
                  _startLive),
              _iconButton(
                  Icon(Icons.emoji_events_outlined, size: 30, color: HL.icon),
                  () => setState(() => _tab = 1)),
              _iconButton(
                  Icon(Icons.search, size: 30, color: HL.icon), _search),
              const SizedBox(width: 10),
              Expanded(
                  child: _textTabs(const ['ذات صلة', 'الرائج', 'الفعاليات'],
                      ink: HL.text, muted: HL.textSecondary)),
            ]),
          ),
        );
      case 'sticky_tabs':
        return SafeArea(
          bottom: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 30, 12, 6),
            child: Row(children: [
              Expanded(
                  child: _textTabs(
                      [
                        'متابعة',
                        'الأكثر شعبية',
                        _country.isEmpty ? 'الدولة' : _country,
                        'الفعاليات'
                      ],
                      ink: HL.text,
                      muted: HL.text.withValues(alpha: 0.4))),
              _iconButton(
                  Icon(Icons.search, size: 23.5, color: HL.icon), _search),
              _iconButton(
                  Icon(Icons.add_circle_outline, size: 24.5, color: HL.icon),
                  _startLive),
            ]),
          ),
        );
      case 'chip_filters':
        return SafeArea(
          bottom: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 16, 12, 8),
            child: Row(children: [
              Expanded(
                child: SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(children: [
                    for (var i = 0; i < 4; i++)
                      Padding(
                        padding: const EdgeInsetsDirectional.only(end: 8),
                        child: GestureDetector(
                          onTap: () => setState(() => _tab = i),
                          child: Container(
                            padding: const EdgeInsets.symmetric(
                                horizontal: 16, vertical: 8),
                            decoration: BoxDecoration(
                              color: _tab == i ? HL.primary : HL.card,
                              borderRadius: BorderRadius.circular(999),
                            ),
                            child: Text(
                                const [
                                  'ذات صلة',
                                  'الرائج',
                                  'الفعاليات',
                                  'اكتشف'
                                ][i],
                                style: TextStyle(
                                    color:
                                        _tab == i ? HL.onPrimary : HL.text,
                                    fontSize: 14,
                                    fontWeight: FontWeight.w600)),
                          ),
                        ),
                      ),
                  ]),
                ),
              ),
              _iconButton(
                  Icon(Icons.search, size: 24.5, color: HL.icon), _search),
              _iconButton(
                  Icon(Icons.add_circle_outline, size: 24.5, color: HL.icon),
                  _startLive),
            ]),
          ),
        );
      default: // classic
        return SafeArea(
          bottom: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 24, 12, 6),
            child: Row(children: [
              Expanded(
                  child: _textTabs(const ['أنا', 'الأكثر شعبية', 'الفعاليات'],
                      ink: HL.text,
                      muted: HL.text.withValues(alpha: 0.4))),
              _iconButton(
                  Icon(Icons.add_circle_outline, size: 24.5, color: HL.icon),
                  _startLive),
            ]),
          ),
        );
    }
  }

  Widget _body() {
    if (_loading) {
      return const Padding(
        padding: EdgeInsets.all(48),
        child: Center(child: CircularProgressIndicator()),
      );
    }
    if (_error != null) {
      return Padding(
        padding: const EdgeInsets.all(32),
        child: Column(children: [
          Text(_error!, textAlign: TextAlign.center),
          const SizedBox(height: 12),
          FilledButton(onPressed: _load, child: const Text('حاول مرة أخرى')),
        ]),
      );
    }
    return switch (_look) {
      'sticky_tabs' => _naqiBody(),
      'header_tabs' => _asriBody(),
      'chip_filters' => _zujajiBody(),
      'mico' => _micoBody(),
      'snapy' => _snapyBody(),
      'nuo' => _nuoBody(),
      _ => _classicBody(),
    };
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        // الشكل الكلاسيكي في صورة طاهر على أبيض؛ باليتة البروفايل
        // البنفسجية لا تتسرب لصفحة الغرف.
        backgroundColor: _look == 'classic' &&
                HSLColor.fromColor(HL.background).lightness > 0.5
            ? Colors.white
            : HL.background,
        body: GestureDetector(
          // سحب الشاشة بين تبويبات الغرف كما في TGParty
          // (TabBarView: أنا/الأكثر شعبية/الفعاليات).
          onHorizontalDragEnd: (details) {
            final v = details.primaryVelocity ?? 0;
            if (v.abs() < 250) return;
            setState(() {
              _tab = (v < 0 ? _tab + 1 : _tab - 1).clamp(0, 2);
            });
          },
          child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.only(bottom: 70),
            children: [
              _header(),
              const SizedBox(height: 8),
              _body(),
            ],
          ),
          ),
        ),
      ),
    );
  }
}

/// لهب بطاقة الغرفة الكلاسيكي: صغير يتنفس (يكبر ويضيق من قدمه
/// ويميل قليلًا) في دورة 900ms، بحبر التحذير.
class _RoomCardFlame extends StatefulWidget {
  const _RoomCardFlame();

  @override
  State<_RoomCardFlame> createState() => _RoomCardFlameState();
}

class _RoomCardFlameState extends State<_RoomCardFlame>
    with SingleTickerProviderStateMixin {
  late final AnimationController _loop = AnimationController(
      vsync: this, duration: const Duration(milliseconds: 900))
    ..repeat(reverse: true);

  @override
  void dispose() {
    _loop.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: _loop,
      builder: (context, child) {
        final t = Curves.easeInOut.transform(_loop.value);
        return Transform(
          alignment: Alignment.bottomCenter,
          transform: Matrix4.identity()
            ..rotateZ((t - 0.5) * 2 * 0.05)
            ..scaleByDouble(1.0 - (t - 0.5) * 0.10, 1.0 + (t - 0.5) * 2 * 0.10,
                1.0 - (t - 0.5) * 0.10, 1.0),
          child: child,
        );
      },
      child: const Icon(Icons.whatshot, size: 16, color: Color(0xFFF59E0B)),
    );
  }
}

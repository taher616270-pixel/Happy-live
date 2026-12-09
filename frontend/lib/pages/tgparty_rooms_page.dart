import 'dart:async';
import 'dart:convert';
import 'dart:ui' show ImageFilter;

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_svga/flutter_svga.dart';
import 'package:http/http.dart' as http;

import '../theme/app_themes.dart';
import '../widgets/feature_soon.dart';
import '../widgets/happy_network_image.dart';
import 'create_room_page.dart';
import 'explore_banner_destination_page.dart';
import 'public_profile_page.dart';
import 'room_page.dart';

/// TGParty's classic voice-rooms home, backed by Happy Live's existing API.
///
/// The top strip is Me / Popular, with Popular selected initially. Me keeps
/// TGParty's Friends / Following / Newest switch and its own-room hero. The
/// popular page keeps the three-room podium followed by room rows.
class TGPartyRoomsPage extends StatefulWidget {
  const TGPartyRoomsPage({
    super.key,
    required this.accessToken,
    this.apiBase = const String.fromEnvironment(
      'HAPPY_LIVE_API_BASE',
      defaultValue: 'https://happy-live-api.taher616270.workers.dev/api/v1',
    ),
    this.httpClient,
    this.onOpenRoom,
    this.onMyRoom,
    this.rankAnimations = true,
  });

  final String accessToken;
  final String apiBase;
  final http.Client? httpClient;
  final ValueChanged<Map<String, dynamic>>? onOpenRoom;
  final ValueChanged<Map<String, dynamic>?>? onMyRoom;
  final bool rankAnimations;

  @override
  State<TGPartyRoomsPage> createState() => _TGPartyRoomsPageState();
}

class _TGPartyRoomsPageState extends State<TGPartyRoomsPage>
    with TickerProviderStateMixin {
  late final TabController _homeTabs;
  late final TabController _meTabs;
  late final http.Client _client;
  late final bool _ownsClient;
  final PageController _bannerPages = PageController();
  Timer? _bannerTimer;

  List<Map<String, dynamic>> _popular = const [];
  List<Map<String, dynamic>> _newest = const [];
  List<Map<String, dynamic>> _banners = const [];
  Map<String, dynamic>? _myRoom;
  bool _loadingPopular = true;
  bool _loadingNewest = true;
  bool _loadingMyRoom = true;
  String? _popularError;
  String? _newestError;
  int _bannerIndex = 0;

  Map<String, String> get _headers => <String, String>{
        'Authorization': 'Bearer ${widget.accessToken}',
        'Content-Type': 'application/json',
      };

  @override
  void initState() {
    super.initState();
    _homeTabs = TabController(length: 2, initialIndex: 1, vsync: this);
    _meTabs = TabController(length: 3, initialIndex: 1, vsync: this);
    _client = widget.httpClient ?? http.Client();
    _ownsClient = widget.httpClient == null;
    _loadPopular();
    _loadNewest();
    _loadMyRoom();
    _loadBanners();
  }

  @override
  void dispose() {
    _bannerTimer?.cancel();
    _bannerPages.dispose();
    _homeTabs.dispose();
    _meTabs.dispose();
    if (_ownsClient) _client.close();
    super.dispose();
  }

  Future<List<Map<String, dynamic>>> _roomsFrom(String path) async {
    final response = await _client
        .get(Uri.parse('${widget.apiBase}$path'), headers: _headers)
        .timeout(const Duration(seconds: 15));
    final decoded = jsonDecode(response.body);
    if (response.statusCode != 200 ||
        decoded is! Map ||
        decoded['ok'] != true ||
        decoded['rooms'] is! List) {
      throw StateError('rooms_unavailable');
    }
    return (decoded['rooms'] as List)
        .whereType<Map>()
        .map((room) => Map<String, dynamic>.from(room))
        .toList(growable: false);
  }

  Future<void> _loadPopular() async {
    if (mounted) {
      setState(() {
        _loadingPopular = true;
        _popularError = null;
      });
    }
    try {
      final rooms = await _roomsFrom('/rooms/recommended');
      if (!mounted) return;
      setState(() => _popular = rooms);
    } catch (_) {
      if (mounted) setState(() => _popularError = 'تعذر تحميل الغرف الآن');
    } finally {
      if (mounted) setState(() => _loadingPopular = false);
    }
  }

  Future<void> _loadNewest() async {
    if (mounted) {
      setState(() {
        _loadingNewest = true;
        _newestError = null;
      });
    }
    try {
      final rooms = await _roomsFrom('/rooms');
      if (!mounted) return;
      setState(() => _newest = rooms);
    } catch (_) {
      if (mounted) setState(() => _newestError = 'تعذر تحميل أحدث الغرف');
    } finally {
      if (mounted) setState(() => _loadingNewest = false);
    }
  }

  Future<void> _loadMyRoom() async {
    try {
      final response = await _client
          .get(Uri.parse('${widget.apiBase}/rooms/mine'), headers: _headers)
          .timeout(const Duration(seconds: 15));
      final decoded = jsonDecode(response.body);
      if (response.statusCode != 200 ||
          decoded is! Map ||
          decoded['ok'] != true) {
        throw StateError('my_room_unavailable');
      }
      if (!mounted) return;
      final room = decoded['room'];
      setState(() {
        _myRoom = room is Map ? Map<String, dynamic>.from(room) : null;
        _loadingMyRoom = false;
      });
    } catch (_) {
      if (mounted) setState(() => _loadingMyRoom = false);
    }
  }

  Future<void> _loadBanners() async {
    try {
      final response = await _client
          .get(Uri.parse('${widget.apiBase}/explore/banners?country=ALL'))
          .timeout(const Duration(seconds: 12));
      final decoded = jsonDecode(response.body);
      if (response.statusCode != 200 ||
          decoded is! Map ||
          decoded['ok'] != true) return;
      final rows = (decoded['banners'] as List? ?? const [])
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .where((item) =>
              (item['imageUrl'] ?? '').toString().startsWith('https://'))
          .toList();
      if (!mounted) return;
      setState(() => _banners = rows);
      _restartBannerTimer();
    } catch (_) {
      // TGParty leaves the banner slot empty when no banner is available.
    }
  }

  void _restartBannerTimer() {
    _bannerTimer?.cancel();
    if (_banners.length < 2) return;
    _bannerTimer = Timer.periodic(const Duration(seconds: 4), (_) {
      if (!mounted || !_bannerPages.hasClients) return;
      final next = (_bannerIndex + 1) % _banners.length;
      _bannerPages.animateToPage(
        next,
        duration: const Duration(milliseconds: 280),
        curve: Curves.easeOut,
      );
    });
  }

  Future<void> _refreshPopular() => Future.wait(<Future<void>>[
        _loadPopular(),
        _loadMyRoom(),
        _loadBanners(),
      ]);

  Future<void> _openRoom(Map<String, dynamic> room) async {
    if ((room['status'] ?? 'active').toString() != 'active') {
      showFeatureSoon(context);
      return;
    }
    if (widget.onOpenRoom != null) {
      widget.onOpenRoom!(room);
      return;
    }
    await Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => RoomPage(room: room, accessToken: widget.accessToken),
    ));
    if (mounted) _loadPopular();
  }

  Future<void> _openMyRoom() async {
    if (widget.onMyRoom != null) {
      widget.onMyRoom!(_myRoom);
      return;
    }
    final room = _myRoom;
    if (room != null) {
      await _openRoom(room);
      return;
    }
    await Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => CreateRoomPage(
        accessToken: widget.accessToken,
        onRoomCreated: (created) {
          if (mounted) setState(() => _myRoom = created);
        },
      ),
    ));
    if (mounted) _loadMyRoom();
  }

  void _openBanner(Map<String, dynamic> banner) {
    if ((banner['destinationType'] ?? 'none').toString() == 'none') return;
    Navigator.of(context).push(MaterialPageRoute<void>(
      builder: (_) => ExploreBannerDestinationPage(banner: banner),
    ));
  }

  Future<void> _searchUserById() async {
    final controller = TextEditingController();
    var searching = false;
    String? error;
    Map<String, dynamic>? found;
    await showDialog<void>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, refresh) => AlertDialog(
          backgroundColor: HL.card,
          title: Text('البحث عن شخص', style: TextStyle(color: HL.text)),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: controller,
                keyboardType: TextInputType.number,
                maxLength: 8,
                inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                style: TextStyle(color: HL.text),
                decoration: InputDecoration(
                  hintText: 'أدخل ID المكوّن من 8 أرقام',
                  counterText: '',
                  errorText: error,
                ),
              ),
              if (found != null)
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: HappyNetworkAvatar(
                    url: (found!['avatarUrl'] ?? '').toString(),
                    size: 42,
                    fallback: Icon(Icons.person, color: HL.primary),
                  ),
                  title: Text((found!['name'] ?? 'مستخدم').toString(),
                      style: TextStyle(color: HL.text)),
                  subtitle: Text('ID: ${found!['userCode'] ?? controller.text}',
                      style: TextStyle(color: HL.textSecondary)),
                  onTap: () {
                    final user = Map<String, dynamic>.from(found!);
                    Navigator.pop(dialogContext);
                    Navigator.of(this.context).push(MaterialPageRoute<void>(
                      builder: (_) => PublicProfilePage(
                        name: (user['name'] ?? 'مستخدم').toString(),
                        userId: (user['id'] ?? '').toString(),
                        accessToken: widget.accessToken,
                        userCode: (user['userCode'] ?? '').toString(),
                        photoUrl: (user['avatarUrl'] ?? '').toString(),
                      ),
                    ));
                  },
                ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: searching ? null : () => Navigator.pop(dialogContext),
              child: const Text('إغلاق'),
            ),
            FilledButton(
              onPressed: searching
                  ? null
                  : () async {
                      final code = controller.text.trim();
                      if (!RegExp(r'^\d{8}$').hasMatch(code)) {
                        refresh(() => error = 'أدخل ID صحيحاً من 8 أرقام');
                        return;
                      }
                      refresh(() {
                        searching = true;
                        error = null;
                      });
                      try {
                        final response = await _client
                            .get(
                              Uri.parse(
                                  '${widget.apiBase}/users/by-code/$code'),
                              headers: _headers,
                            )
                            .timeout(const Duration(seconds: 12));
                        final decoded = jsonDecode(response.body);
                        if (response.statusCode == 200 &&
                            decoded is Map &&
                            decoded['ok'] == true &&
                            decoded['user'] is Map) {
                          refresh(() => found = Map<String, dynamic>.from(
                              decoded['user'] as Map));
                        } else {
                          refresh(() => error = response.statusCode == 404
                              ? 'لم يتم العثور على مستخدم بهذا ID'
                              : 'تعذر البحث الآن');
                        }
                      } catch (_) {
                        refresh(
                            () => error = 'تحقق من الاتصال ثم حاول مرة أخرى');
                      } finally {
                        refresh(() => searching = false);
                      }
                    },
              child: searching
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(strokeWidth: 2))
                  : const Text('بحث'),
            ),
          ],
        ),
      ),
    );
    controller.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: HL.background,
        body: Column(
          children: [
            const SizedBox(height: 12),
            SizedBox(
              height: 48,
              child: Row(
                children: [
                  Expanded(child: _homeTabBar()),
                  IconButton(
                    key: const ValueKey('tgparty_my_room_button'),
                    onPressed: _loadingMyRoom ? null : _openMyRoom,
                    tooltip: _myRoom == null ? 'إنشاء غرفتي' : 'غرفتي',
                    icon: Icon(Icons.add_circle_outline,
                        color: HL.primary, size: 26),
                  ),
                  IconButton(
                    key: const ValueKey('tgparty_user_search_button'),
                    onPressed: _searchUserById,
                    tooltip: 'البحث عن شخص بواسطة ID',
                    icon:
                        Icon(Icons.search_rounded, color: HL.primary, size: 26),
                  ),
                  const SizedBox(width: 6),
                ],
              ),
            ),
            Expanded(
              child: TabBarView(
                controller: _homeTabs,
                children: [
                  _buildMePage(),
                  _buildPopularPage(),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _homeTabBar() {
    return TabBar(
      controller: _homeTabs,
      isScrollable: true,
      tabAlignment: TabAlignment.start,
      dividerHeight: 0,
      overlayColor: WidgetStateColor.transparent,
      indicatorSize: TabBarIndicatorSize.label,
      indicator: UnderlineTabIndicator(
        borderSide: BorderSide(color: HL.primary, width: 4),
        insets: const EdgeInsets.only(bottom: 2),
        borderRadius: BorderRadius.circular(20),
      ),
      labelPadding: const EdgeInsetsDirectional.only(start: 16, end: 16),
      labelColor: HL.primary,
      unselectedLabelColor: HL.textSecondary,
      labelStyle: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
      unselectedLabelStyle:
          const TextStyle(fontSize: 18, fontWeight: FontWeight.w500),
      tabs: const [
        Tab(text: 'أنا'),
        Tab(text: 'الأكثر شعبية'),
      ],
    );
  }

  Widget _buildPopularPage() {
    return RefreshIndicator(
      color: HL.primary,
      backgroundColor: HL.card,
      onRefresh: _refreshPopular,
      child: CustomScrollView(
        key: const PageStorageKey<String>('tgparty-popular-rooms'),
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          if (_banners.isNotEmpty)
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(10, 4, 10, 12),
                child: AspectRatio(
                  aspectRatio: 4.1,
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(14),
                    child: PageView.builder(
                      controller: _bannerPages,
                      itemCount: _banners.length,
                      onPageChanged: (index) => _bannerIndex = index,
                      itemBuilder: (context, index) {
                        final banner = _banners[index];
                        return InkWell(
                          onTap: () => _openBanner(banner),
                          child: HappyNetworkImage(
                            (banner['imageUrl'] ?? '').toString(),
                            fit: BoxFit.cover,
                            errorBuilder: (_, __, ___) =>
                                Container(color: HL.card),
                          ),
                        );
                      },
                    ),
                  ),
                ),
              ),
            ),
          if (_loadingPopular && _popular.isEmpty)
            const SliverFillRemaining(
                child: Center(child: CircularProgressIndicator()))
          else if (_popularError != null && _popular.isEmpty)
            SliverFillRemaining(
              hasScrollBody: false,
              child: _RoomsMessage(
                title: _popularError!,
                subtitle: 'اسحب للأسفل أو أعد المحاولة',
                action: 'إعادة المحاولة',
                onAction: _loadPopular,
              ),
            )
          else if (_popular.isEmpty)
            const SliverToBoxAdapter(
              child: Padding(
                padding: EdgeInsets.symmetric(horizontal: 24, vertical: 48),
                child: _RoomsMessage(
                  title: 'لا توجد غرف الآن',
                  subtitle: 'ستظهر الغرف هنا عندما تُفتح',
                ),
              ),
            )
          else ...[
            SliverToBoxAdapter(child: _buildPodium(_popular.take(3).toList())),
            const SliverToBoxAdapter(child: SizedBox(height: 12)),
            SliverPadding(
              padding: const EdgeInsets.only(bottom: 24),
              sliver: SliverList.separated(
                itemCount: _popular.length <= 3 ? 0 : _popular.length - 3,
                separatorBuilder: (_, __) => const SizedBox(height: 10),
                itemBuilder: (context, index) {
                  final room = _popular[index + 3];
                  return _RoomRow(room: room, onTap: () => _openRoom(room));
                },
              ),
            ),
          ],
        ],
      ),
    );
  }

  Widget _buildPodium(List<Map<String, dynamic>> rooms) {
    return SizedBox(
      height: 250,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 6),
        child: Row(
          children: [
            Expanded(
              child: _PodiumCard(
                room: rooms[0],
                rank: 1,
                animate: widget.rankAnimations,
                onTap: () => _openRoom(rooms[0]),
              ),
            ),
            SizedBox(
              width: 125,
              child: Column(
                children: [
                  if (rooms.length > 1)
                    Expanded(
                      child: _PodiumCard(
                        room: rooms[1],
                        rank: 2,
                        animate: widget.rankAnimations,
                        onTap: () => _openRoom(rooms[1]),
                      ),
                    ),
                  if (rooms.length > 2)
                    Expanded(
                      child: _PodiumCard(
                        room: rooms[2],
                        rank: 3,
                        animate: widget.rankAnimations,
                        onTap: () => _openRoom(rooms[2]),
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

  Widget _buildMePage() {
    return Column(
      children: [
        const SizedBox(height: 4),
        _MyRoomHero(
          room: _myRoom,
          loading: _loadingMyRoom,
          onTap: _openMyRoom,
        ),
        const SizedBox(height: 16),
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Container(
            height: 44,
            padding: const EdgeInsets.all(4),
            decoration: BoxDecoration(
              color: HL.surfaceAlt,
              borderRadius: BorderRadius.circular(30),
            ),
            child: TabBar(
              controller: _meTabs,
              dividerHeight: 0,
              indicatorSize: TabBarIndicatorSize.tab,
              indicator: BoxDecoration(
                color: HL.card,
                borderRadius: BorderRadius.circular(25),
                border: Border.all(color: HL.border),
              ),
              labelColor: HL.text,
              unselectedLabelColor: HL.textSecondary,
              labelStyle:
                  const TextStyle(fontSize: 14, fontWeight: FontWeight.w800),
              onTap: (index) {
                if (index < 2) showFeatureSoon(context);
              },
              tabs: const [
                Tab(text: 'الأصدقاء'),
                Tab(text: 'أتابعهم'),
                Tab(text: 'الأحدث'),
              ],
            ),
          ),
        ),
        const SizedBox(height: 16),
        Expanded(
          child: TabBarView(
            controller: _meTabs,
            children: [
              _PendingRoomsList(onExplore: () => _homeTabs.animateTo(1)),
              _PendingRoomsList(onExplore: () => _homeTabs.animateTo(1)),
              _buildNewestPage(),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildNewestPage() {
    return RefreshIndicator(
      color: HL.primary,
      backgroundColor: HL.card,
      onRefresh: _loadNewest,
      child: Builder(
        builder: (context) {
          if (_loadingNewest && _newest.isEmpty) {
            return const Center(child: CircularProgressIndicator());
          }
          if (_newestError != null && _newest.isEmpty) {
            return ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              children: [
                _RoomsMessage(
                  title: _newestError!,
                  subtitle: 'تحقق من الاتصال ثم أعد المحاولة',
                  action: 'إعادة المحاولة',
                  onAction: _loadNewest,
                ),
              ],
            );
          }
          if (_newest.isEmpty) {
            return ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              children: [
                _RoomsMessage(
                  title: 'لا توجد غرف جديدة الآن',
                  subtitle: 'ستظهر هنا عندما تُفتح',
                  action: 'استكشف الغرف',
                  onAction: () => _homeTabs.animateTo(1),
                ),
              ],
            );
          }
          final rooms = [..._newest]..sort((a, b) {
              final aTime =
                  DateTime.tryParse((a['createdAt'] ?? '').toString());
              final bTime =
                  DateTime.tryParse((b['createdAt'] ?? '').toString());
              return (bTime ?? DateTime.fromMillisecondsSinceEpoch(0))
                  .compareTo(aTime ?? DateTime.fromMillisecondsSinceEpoch(0));
            });
          return ListView.separated(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.only(bottom: 24),
            itemCount: rooms.length + 1,
            separatorBuilder: (_, index) =>
                SizedBox(height: index == 0 ? 6 : 10),
            itemBuilder: (context, index) {
              if (index == 0) {
                return Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  child: Text('أحدث الغرف',
                      style: TextStyle(color: HL.textSecondary, fontSize: 14)),
                );
              }
              final room = rooms[index - 1];
              return _RoomRow(room: room, onTap: () => _openRoom(room));
            },
          );
        },
      ),
    );
  }
}

class _PodiumCard extends StatelessWidget {
  const _PodiumCard({
    required this.room,
    required this.rank,
    required this.onTap,
    required this.animate,
  });

  final Map<String, dynamic> room;
  final int rank;
  final VoidCallback onTap;
  final bool animate;

  @override
  Widget build(BuildContext context) {
    final name = (room['name'] ?? 'غرفة صوتية').toString();
    final image = (room['imageUrl'] ?? room['ownerAvatarUrl'] ?? '').toString();
    final members = room['membersCount'] ?? room['members_count'] ?? 0;
    return Padding(
      padding: const EdgeInsets.all(3),
      child: Material(
        color: HL.card,
        borderRadius: BorderRadius.circular(10),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          key: ValueKey('tgparty_room_${room['id'] ?? name}'),
          onTap: onTap,
          child: LayoutBuilder(
            builder: (context, constraints) => Stack(
              fit: StackFit.expand,
              children: [
                _RoomCover(image: image, name: name),
                Positioned(
                  left: 0,
                  right: 0,
                  bottom: 0,
                  child: Container(
                    padding: const EdgeInsets.fromLTRB(8, 18, 8, 7),
                    decoration: const BoxDecoration(
                      gradient: LinearGradient(
                        begin: Alignment.topCenter,
                        end: Alignment.bottomCenter,
                        colors: [Colors.transparent, Color(0xD9000000)],
                      ),
                    ),
                    child: Row(
                      children: [
                        Expanded(
                          child: Text(
                            name,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                                color: Colors.white,
                                fontSize: 13,
                                fontWeight: FontWeight.w700),
                          ),
                        ),
                        Icon(Icons.local_fire_department_rounded,
                            color: HL.secondary, size: 15),
                        Text('$members',
                            style: const TextStyle(
                                color: Colors.white, fontSize: 11)),
                      ],
                    ),
                  ),
                ),
                if (animate)
                  IgnorePointer(
                    child: SVGAEasyPlayer(
                      assetsName: 'assets/tgparty/rooms/top${rank}room.svga',
                      fit: BoxFit.fill,
                      loops: true,
                      volume: 0,
                      muted: true,
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _RoomRow extends StatelessWidget {
  const _RoomRow({required this.room, required this.onTap});

  final Map<String, dynamic> room;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final name = (room['name'] ?? 'غرفة صوتية').toString();
    final description =
        (room['announcement'] ?? room['description'] ?? '').toString();
    final image = (room['imageUrl'] ?? room['ownerAvatarUrl'] ?? '').toString();
    final members = room['membersCount'] ?? room['members_count'] ?? 0;
    final code = (room['roomCode'] ?? '').toString();
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 10),
      child: Material(
        color: Colors.transparent,
        child: InkWell(
          key: ValueKey('tgparty_room_${room['id'] ?? name}'),
          onTap: onTap,
          borderRadius: BorderRadius.circular(8),
          child: Padding(
            padding: const EdgeInsets.all(5),
            child: Row(
              children: [
                ClipRRect(
                  borderRadius: BorderRadius.circular(8),
                  child: SizedBox(
                      width: 80,
                      height: 80,
                      child: _RoomCover(image: image, name: name)),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(name,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                    color: HL.text,
                                    fontSize: 15,
                                    fontWeight: FontWeight.w600)),
                          ),
                          Icon(Icons.local_fire_department_rounded,
                              color: HL.primary, size: 16),
                          const SizedBox(width: 3),
                          Text('$members',
                              style: TextStyle(color: HL.text, fontSize: 11)),
                        ],
                      ),
                      const SizedBox(height: 7),
                      Text(description,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style:
                              TextStyle(color: HL.textSecondary, fontSize: 12)),
                      const SizedBox(height: 7),
                      Row(
                        children: [
                          if (code.isNotEmpty)
                            Text('ID: $code',
                                style: TextStyle(
                                    color: HL.primary,
                                    fontSize: 11,
                                    fontWeight: FontWeight.w700)),
                          const Spacer(),
                          if (room['isPrivate'] == true)
                            Icon(Icons.lock_outline_rounded,
                                color: HL.textSecondary, size: 17),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _RoomCover extends StatelessWidget {
  const _RoomCover({required this.image, required this.name});

  final String image;
  final String name;

  @override
  Widget build(BuildContext context) {
    if (image.startsWith('https://') || image.startsWith('http://')) {
      return HappyNetworkImage(
        image,
        fit: BoxFit.cover,
        errorBuilder: (_, __, ___) => _fallback(),
      );
    }
    return _fallback();
  }

  Widget _fallback() => Container(
        color: HL.surfaceAlt,
        alignment: Alignment.center,
        child: Icon(Icons.graphic_eq_rounded, color: HL.primary, size: 30),
      );
}

class _MyRoomHero extends StatelessWidget {
  const _MyRoomHero(
      {required this.room, required this.loading, required this.onTap});

  final Map<String, dynamic>? room;
  final bool loading;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final image = (room?['imageUrl'] ?? '').toString();
    final hasRoom = room != null;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(20),
        child: SizedBox(
          height: 188,
          child: Stack(
            fit: StackFit.expand,
            children: [
              if (hasRoom && image.startsWith('https://'))
                ImageFiltered(
                  imageFilter: ImageFilter.blur(sigmaX: 14, sigmaY: 14),
                  child: HappyNetworkImage(image, fit: BoxFit.cover),
                )
              else
                Container(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(colors: [HL.primary, HL.card]),
                  ),
                ),
              Container(
                decoration: const BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [Color(0x55000000), Color(0xE0000000)],
                  ),
                ),
              ),
              Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  children: [
                    Row(
                      children: [
                        const Spacer(),
                        Container(
                          padding: const EdgeInsets.symmetric(
                              horizontal: 12, vertical: 5),
                          decoration: BoxDecoration(
                            color: const Color(0x55000000),
                            borderRadius: BorderRadius.circular(20),
                          ),
                          child: Text(hasRoom ? 'غرفتي' : 'ليس لديك غرفة بعد',
                              style: const TextStyle(
                                  color: Colors.white, fontSize: 12)),
                        ),
                      ],
                    ),
                    const Spacer(),
                    Row(
                      children: [
                        ClipRRect(
                          borderRadius: BorderRadius.circular(16),
                          child: SizedBox(
                            width: 70,
                            height: 70,
                            child: hasRoom
                                ? _RoomCover(
                                    image: image,
                                    name: (room!['name'] ?? '').toString())
                                : Image.asset(
                                    'assets/tgparty/rooms/rooms_192.webp',
                                    fit: BoxFit.contain),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Text(
                            loading
                                ? 'جارٍ التحقق من غرفتك...'
                                : hasRoom
                                    ? (room!['name'] ?? 'غرفتي').toString()
                                    : 'أنشئ غرفتك وادعُ أصدقاءك',
                            maxLines: 2,
                            style: const TextStyle(
                                color: Colors.white,
                                fontSize: 18,
                                fontWeight: FontWeight.w800),
                          ),
                        ),
                      ],
                    ),
                    const Spacer(),
                    SizedBox(
                      width: double.infinity,
                      height: 40,
                      child: FilledButton.icon(
                        key: const ValueKey('tgparty_my_room_hero_button'),
                        onPressed: loading ? null : onTap,
                        style: FilledButton.styleFrom(
                          backgroundColor: Colors.white,
                          foregroundColor: HL.onPrimary,
                          shape: const StadiumBorder(),
                        ),
                        icon: Icon(hasRoom
                            ? Icons.mic_none_rounded
                            : Icons.add_rounded),
                        label: Text(hasRoom ? 'فتح الغرفة' : 'إنشاء غرفتي'),
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _PendingRoomsList extends StatelessWidget {
  const _PendingRoomsList({required this.onExplore});

  final VoidCallback onExplore;

  @override
  Widget build(BuildContext context) => ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        children: [
          _RoomsMessage(
            title: 'جاري تفعيل الميزة',
            subtitle: 'ستظهر الغرف هنا عندما تُفتح',
            action: 'استكشف الغرف',
            onAction: onExplore,
          ),
        ],
      );
}

class _RoomsMessage extends StatelessWidget {
  const _RoomsMessage(
      {required this.title,
      required this.subtitle,
      this.action,
      this.onAction});

  final String title;
  final String subtitle;
  final String? action;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 34),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Image.asset('assets/tgparty/rooms/rooms_192.webp',
                width: 58, height: 58),
            const SizedBox(height: 12),
            Text(title,
                textAlign: TextAlign.center,
                style: TextStyle(
                    color: HL.text, fontSize: 15, fontWeight: FontWeight.w800)),
            const SizedBox(height: 6),
            Text(subtitle,
                textAlign: TextAlign.center,
                style: TextStyle(color: HL.textSecondary, fontSize: 13)),
            if (action != null) ...[
              const SizedBox(height: 16),
              OutlinedButton(
                onPressed: onAction,
                style: OutlinedButton.styleFrom(
                    foregroundColor: HL.primary,
                    side: BorderSide(color: HL.primary)),
                child: Text(action!),
              ),
            ],
          ],
        ),
      );
}

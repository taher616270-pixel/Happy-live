import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:video_player/video_player.dart';
import 'package:image_picker/image_picker.dart';
import 'feed_bottom_nav.dart';
import 'feed_comments_sheet.dart';
import 'feed_icons.dart';
import 'feed_item.dart';
import 'feed_models.dart';
import 'feed_repository.dart';
import 'feed_search_page.dart';
import 'feed_share_sheet.dart';
import 'feed_create_camera_page.dart';
import '../theme/app_themes.dart';
import '../widgets/feature_soon.dart';

class FeedScreen extends StatefulWidget {
  final FeedRepository repo;
  final bool showBottomNav;
  final bool isActive;
  final ValueChanged<int>? onNavTap;
  final VoidCallback? onLiveTap;

  const FeedScreen({
    super.key,
    required this.repo,
    this.showBottomNav = true,
    this.isActive = true,
    this.onNavTap,
    this.onLiveTap,
  });

  @override
  State<FeedScreen> createState() => _FeedScreenState();
}

class _FeedScreenState extends State<FeedScreen> with WidgetsBindingObserver {
  PageController _pc = PageController();
  /// TGParty live-page look: the feed opens as a two-column cover grid; a card opens the full-screen player.
  bool _grid = true;
  final Map<int, VideoPlayerController> _ctrls = {};
  final Map<int, String> _videoErrors = {};
  List<FeedVideo> _videos = [];
  FeedTab _tab = FeedTab.forYou;
  int _cur = 0, _page = 0;
  bool _loading = true, _more = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    SystemChrome.setSystemUIOverlayStyle(SystemUiOverlayStyle.light);
    _load();
  }

  @override
  void didUpdateWidget(covariant FeedScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.isActive != widget.isActive) {
      if (widget.isActive) {
        _sync();
      } else {
        for (final c in _ctrls.values) {
          c.pause();
        }
      }
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    for (final c in _ctrls.values) {
      c.dispose();
    }
    _pc.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState s) {
    final c = _ctrls[_cur];
    if (c == null) return;
    if (s == AppLifecycleState.resumed && widget.isActive && !_grid) {
      c.play();
    } else {
      c.pause();
    }
  }

  Future<void> _load() async {
    if (mounted) setState(() => _loading = true);
    for (final c in _ctrls.values) {
      c.dispose();
    }
    _ctrls.clear();
    _videoErrors.clear();
    _page = 0;
    _cur = 0;
    try {
      _videos = await widget.repo.feed(_tab);
    } catch (_) {
      _videos = [];
    }
    if (!mounted) return;
    setState(() => _loading = false);
    if (_pc.hasClients) _pc.jumpToPage(0);
    _sync();
  }

  Future<void> _ensure(int i) async {
    if (i < 0 || i >= _videos.length || _ctrls.containsKey(i)) return;
    _videoErrors.remove(i);
    if (_videos[i].isImage) return;

    final mediaUrl = '${FeedConfig.apiBase}/api/feed/media/${Uri.encodeComponent(_videos[i].id)}';
    final c = VideoPlayerController.networkUrl(Uri.parse(mediaUrl));
    _ctrls[i] = c;
    try {
      await c.initialize().timeout(const Duration(seconds: 25));
      await c.setLooping(true);
      // Volume: web browsers allow autoplay with volume 0, mobile with 1.0
      if (kIsWeb) {
        await c.setVolume(0);
      } else {
        await c.setVolume(1.0);
      }
    } catch (error) {
      if (_ctrls[i] == c) {
        _ctrls.remove(i);
        if (mounted) {
          setState(() => _videoErrors[i] = 'تعذر تحميل الفيديو. تحقق من صيغة الملف أو الاتصال.');
        }
      }
      c.dispose().catchError((_) {});
      return;
    }
    if (!mounted || _ctrls[i] != c) return;
    setState(() {});
    if (i == _cur && widget.isActive && !_grid) {
      c.play();
    } else {
      c.pause();
    }
  }

  void _sync() {
    if (_grid) {
      for (final c in _ctrls.values) {
        c.pause();
      }
      return;
    }
    for (final k in _ctrls.keys.toList()) {
      if ((k - _cur).abs() > 1) {
        _ctrls.remove(k)?.dispose();
      }
    }
    _ensure(_cur);
    _ensure(_cur + 1);
    _ensure(_cur - 1);
    for (final e in _ctrls.entries) {
      if (e.key == _cur && widget.isActive && !_grid) {
        e.value.play();
      } else {
        e.value.pause();
      }
    }
  }

  Future<void> _onPage(int i) async {
    _cur = i;
    _sync();
    if (i >= _videos.length - 2 && !_more) {
      _more = true;
      try {
        final next = await widget.repo.feed(_tab, page: _page + 1);
        if (next.isNotEmpty && mounted) {
          _page++;
          setState(() => _videos.addAll(next));
        }
      } catch (_) {}
      _more = false;
    }
  }

  void _openPlayer(int i) {
    _pc.dispose();
    _pc = PageController(initialPage: i);
    setState(() {
      _grid = false;
      _cur = i;
    });
    _sync();
  }

  void _closePlayer() {
    setState(() => _grid = true);
    _sync();
  }

  void _setTab(FeedTab t) {
    if (t == _tab) return;
    _tab = t;
    _load();
  }

  // Creator Modal Sheet to choose Video, Photo, or Live
  void _openAddMediaSheet() {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Container(
        padding: const EdgeInsets.fromLTRB(20, 16, 20, 30),
        decoration: BoxDecoration(
          color: HL.c(0xFF130E22).withOpacity(0.98),
          borderRadius: const BorderRadius.vertical(top: Radius.circular(26)),
          border: Border.all(color: kNeonCyan.withOpacity(0.35)),
          boxShadow: const [
            BoxShadow(color: Color(0x6600F0FF), blurRadius: 20),
          ],
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 40,
              height: 4,
              decoration: BoxDecoration(
                color: Colors.white24,
                borderRadius: BorderRadius.circular(2),
              ),
            ),
            const SizedBox(height: 16),
            const Text(
              'إضافة محتوى جديد إلى Happy Live ✨',
              style: TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 6),
            Text(
              'شارك فيديوهاتك وصورك مع مجتمع التطبيق',
              style: TextStyle(color: Colors.white.withOpacity(0.55), fontSize: 13),
            ),
            const SizedBox(height: 22),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceEvenly,
              children: [
                _mediaOptionCard(
                  icon: Icons.videocam_rounded,
                  title: 'إضافة فيديو',
                  subtitle: 'مقطع فيديو قصير',
                  gradient: const [kNeonFuchsia, Color(0xFF9D00FF)],
                  onTap: () {
                    Navigator.pop(ctx);
                    _pickAndUploadMedia(isVideo: true);
                  },
                ),
                _mediaOptionCard(
                  icon: Icons.photo_library_rounded,
                  title: 'إضافة صورة',
                  subtitle: 'صورة أو قصة جديدة',
                  gradient: const [kNeonCyan, Color(0xFF0077FF)],
                  onTap: () {
                    Navigator.pop(ctx);
                    _pickAndUploadMedia(isVideo: false);
                  },
                ),
                _mediaOptionCard(
                  icon: Icons.podcasts_rounded,
                  title: 'بث مباشر',
                  subtitle: 'ابدأ بثاً صوتياً حياً',
                  gradient: [kNeonAmber, Color(0xFFFF5500)],
                  onTap: () {
                    Navigator.pop(ctx);
                    _triggerLiveAction();
                  },
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _mediaOptionCard({
    required IconData icon,
    required String title,
    required String subtitle,
    required List<Color> gradient,
    required VoidCallback onTap,
  }) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        width: 100,
        padding: const EdgeInsets.symmetric(vertical: 14, horizontal: 8),
        decoration: BoxDecoration(
          color: HL.c(0xFF1E1533),
          borderRadius: BorderRadius.circular(18),
          border: Border.all(color: gradient.first.withOpacity(0.4)),
        ),
        child: Column(
          children: [
            Container(
              width: 50,
              height: 50,
              decoration: BoxDecoration(
                gradient: LinearGradient(colors: gradient),
                shape: BoxShape.circle,
                boxShadow: [
                  BoxShadow(color: gradient.first.withOpacity(0.4), blurRadius: 10),
                ],
              ),
              child: Icon(icon, color: Colors.white, size: 26),
            ),
            const SizedBox(height: 10),
            Text(
              title,
              textAlign: TextAlign.center,
              style: const TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.bold),
            ),
            const SizedBox(height: 3),
            Text(
              subtitle,
              textAlign: TextAlign.center,
              style: TextStyle(color: Colors.white.withOpacity(0.5), fontSize: 10.5),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _pickAndUploadMedia({required bool isVideo}) async {
    XFile? selected;
    try {
      if (isVideo) {
        selected = await ImagePicker().pickVideo(source: ImageSource.gallery);
      } else {
        selected = await ImagePicker().pickImage(source: ImageSource.gallery);
      }
    } catch (_) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('تعذر فتح معرض الجهاز. حاول مرة أخرى.')),
        );
      }
      return;
    }
    if (!mounted || selected == null) return;
    final confirmed = await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => FeedCreateCameraPage(initialFile: selected!, accessToken: FeedConfig.authToken()),
      ),
    );
    if (confirmed == true && mounted) {
      await _load();
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(isVideo ? 'تم نشر الفيديو بنجاح! 🚀' : 'تم نشر الصورة بنجاح! 📸'),
          backgroundColor: HL.c(0xFF1C1132),
        ),
      );
    }
  }

  void _triggerLiveAction() {
    if (widget.onLiveTap != null) {
      widget.onLiveTap!();
      return;
    }
    _showLiveStreamSheet();
  }

  void _showLiveStreamSheet() {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Container(
        padding: const EdgeInsets.fromLTRB(20, 16, 20, 30),
        decoration: BoxDecoration(
          color: HL.c(0xFF130E22).withOpacity(0.98),
          borderRadius: const BorderRadius.vertical(top: Radius.circular(26)),
          border: Border.all(color: kNeonFuchsia.withOpacity(0.4)),
          boxShadow: const [
            BoxShadow(color: Color(0x66FF177D), blurRadius: 20),
          ],
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 40,
              height: 4,
              decoration: BoxDecoration(color: Colors.white24, borderRadius: BorderRadius.circular(2)),
            ),
            const SizedBox(height: 16),
            Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                const LivePulseDot(size: 10),
                const SizedBox(width: 8),
                const Text(
                  'البث المباشر والغرف الحية 🎙️',
                  style: TextStyle(color: Colors.white, fontSize: 16, fontWeight: FontWeight.w800),
                ),
              ],
            ),
            const SizedBox(height: 18),
            ListTile(
              contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
              tileColor: HL.c(0xFF1E1533),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(16),
                side: BorderSide(color: kNeonCyan.withOpacity(0.3)),
              ),
              leading: Container(
                padding: const EdgeInsets.all(10),
                decoration: const BoxDecoration(
                  gradient: LinearGradient(colors: [kNeonCyan, Color(0xFF0066FF)]),
                  shape: BoxShape.circle,
                ),
                child: const Icon(Icons.explore_rounded, color: Colors.white, size: 24),
              ),
              title: const Text('استكشاف الغرف والبثوث النشطة', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
              subtitle: Text('انضم إلى غرف الصوت وتحديات الـ PK الحية الآن', style: TextStyle(color: Colors.white.withOpacity(0.6), fontSize: 12)),
              trailing: const Icon(Icons.arrow_forward_ios_rounded, color: kNeonCyan, size: 16),
              onTap: () {
                Navigator.pop(ctx);
                if (widget.onNavTap != null) {
                  widget.onNavTap!(1); // Switch to rooms tab
                }
              },
            ),
            const SizedBox(height: 12),
            ListTile(
              contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
              tileColor: HL.c(0xFF1E1533),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(16),
                side: BorderSide(color: kNeonFuchsia.withOpacity(0.3)),
              ),
              leading: Container(
                padding: const EdgeInsets.all(10),
                decoration: const BoxDecoration(
                  gradient: LinearGradient(colors: [kNeonFuchsia, Color(0xFF9D00FF)]),
                  shape: BoxShape.circle,
                ),
                child: const Icon(Icons.podcasts_rounded, color: Colors.white, size: 24),
              ),
              title: const Text('بدء بث مباشر / إنشاء غرفة', style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
              subtitle: Text('ابدأ غرفتك الصوتية واستقبل أصدقاءك والهدايا', style: TextStyle(color: Colors.white.withOpacity(0.6), fontSize: 12)),
              trailing: const Icon(Icons.arrow_forward_ios_rounded, color: kNeonFuchsia, size: 16),
              onTap: () {
                Navigator.pop(ctx);
                if (widget.onNavTap != null) {
                  widget.onNavTap!(1);
                }
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(content: Text('انتقل إلى تبويب الغرف للبدء أو اضغط زر + لإنشاء غرفة 🎙️')),
                );
              },
            ),
          ],
        ),
      ),
    );
  }

  Widget _playerView() => PageView.builder(
        controller: _pc,
        scrollDirection: Axis.vertical,
        itemCount: _videos.length,
        onPageChanged: _onPage,
        itemBuilder: (_, i) {
          final v = _videos[i];
          return FeedItem(
            key: ValueKey(v.id),
            video: v,
            ctrl: _ctrls[i],
            videoError: _videoErrors[i],
            onRetry: () {
              setState(() => _videoErrors.remove(i));
              _ensure(i);
            },
            repo: widget.repo,
            onComments: () => showFeedComments(context, widget.repo, v, () => setState(() {})),
            onShare: () => showFeedShare(context, widget.repo, v, () => setState(() => v.shares++)),
            onLiveTap: _triggerLiveAction,
          );
        },
      );

  Widget _gridView() {
    if (_loading) {
      return Center(child: CircularProgressIndicator(color: HL.primary, strokeWidth: 2));
    }
    if (_videos.isEmpty) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        children: [_LiveEmptyPanel(onAction: _openAddMediaSheet)],
      );
    }
    return NotificationListener<ScrollNotification>(
      onNotification: (n) {
        if (n.metrics.pixels >= n.metrics.maxScrollExtent - 200) _onPage(_videos.length - 1);
        return false;
      },
      child: GridView.builder(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(8, 4, 8, 96),
        gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
          crossAxisCount: 2,
          mainAxisSpacing: 10,
          crossAxisSpacing: 10,
          childAspectRatio: 0.75,
        ),
        itemCount: _videos.length,
        itemBuilder: (_, i) => RepaintBoundary(
          child: _LiveCoverCard(video: _videos[i], onTap: () => _openPlayer(i)),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final top = MediaQuery.of(context).padding.top;
    return Directionality(
      textDirection: TextDirection.rtl,
      child: PopScope(
        canPop: _grid,
        onPopInvokedWithResult: (didPop, _) {
          if (!didPop && !_grid) _closePlayer();
        },
        child: Scaffold(
          backgroundColor: _grid ? HL.background : Colors.black,
          body: Column(
            children: [
              Expanded(
                child: _grid
                    ? Column(
                        children: [
                          SizedBox(height: top),
                          _LivePageHeader(
                            tab: _tab,
                            onTab: _setTab,
                            onStartLive: _triggerLiveAction,
                            onAdd: _openAddMediaSheet,
                            onSearch: () => Navigator.push(
                              context,
                              MaterialPageRoute(builder: (_) => FeedSearchPage(repo: widget.repo)),
                            ),
                          ),
                          Expanded(
                            child: RefreshIndicator(
                              color: HL.primary,
                              onRefresh: _load,
                              child: _gridView(),
                            ),
                          ),
                        ],
                      )
                    : Stack(
                        children: [
                          Positioned.fill(child: _playerView()),
                          PositionedDirectional(
                            top: top + 8,
                            start: 10,
                            child: _RoundIcon(icon: Icons.arrow_back_ios_new_rounded, onTap: _closePlayer),
                          ),
                        ],
                      ),
              ),
              if (widget.showBottomNav) FeedBottomNav(current: 0, onTap: widget.onNavTap),
            ],
          ),
        ),
      ),
    );
  }
}

/// TGParty LivePage tab row: Follow | Trend with the underline indicator, the coloured go-live camera and "Global" at the end.
class _LivePageHeader extends StatelessWidget {
  const _LivePageHeader({
    required this.tab,
    required this.onTab,
    required this.onStartLive,
    required this.onAdd,
    required this.onSearch,
  });

  final FeedTab tab;
  final ValueChanged<FeedTab> onTab;
  final VoidCallback onStartLive, onAdd, onSearch;

  @override
  Widget build(BuildContext context) {
    final ink = HL.text;
    return SizedBox(
      height: 60,
      child: Padding(
        padding: const EdgeInsetsDirectional.only(start: 6, end: 8, top: 6),
        child: Row(
          children: [
            _HeaderTab(label: 'متابعة', selected: tab == FeedTab.following, onTap: () => onTab(FeedTab.following)),
            _HeaderTab(label: 'ترند', selected: tab == FeedTab.forYou, onTap: () => onTab(FeedTab.forYou)),
            const Spacer(),
            IconButton(
              tooltip: 'بحث',
              onPressed: onSearch,
              icon: Icon(Icons.search_rounded, color: ink, size: 24),
            ),
            IconButton(
              tooltip: 'نشر فيديو أو صورة',
              onPressed: onAdd,
              icon: Icon(Icons.add_box_outlined, color: ink, size: 24),
            ),
            _StartLiveCamera(onTap: onStartLive),
            InkWell(
              borderRadius: BorderRadius.circular(20),
              onTap: () => showFeatureSoon(context, name: 'عالمي'),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 8),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(Icons.public, color: ink, size: 20),
                    const SizedBox(width: 4),
                    Text('عالمي', style: TextStyle(color: ink, fontSize: 12, fontWeight: FontWeight.w600)),
                    Icon(Icons.arrow_drop_down, color: ink, size: 18),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _HeaderTab extends StatelessWidget {
  const _HeaderTab({required this.label, required this.selected, required this.onTap});

  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              AnimatedDefaultTextStyle(
                duration: const Duration(milliseconds: 180),
                style: TextStyle(
                  color: selected ? HL.text : HL.textSecondary,
                  fontSize: selected ? 18 : 15,
                  fontWeight: selected ? FontWeight.w800 : FontWeight.w500,
                ),
                child: Text(label),
              ),
              const SizedBox(height: 4),
              AnimatedContainer(
                duration: const Duration(milliseconds: 180),
                width: selected ? 18 : 0,
                height: 3,
                decoration: BoxDecoration(
                  gradient: LinearGradient(colors: [HL.primary, HL.secondary]),
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
            ],
          ),
        ),
      );
}

/// The always-coloured camera that starts a broadcast (TGParty StartLiveIcon).
class _StartLiveCamera extends StatelessWidget {
  const _StartLiveCamera({required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => GestureDetector(
        onTap: onTap,
        child: Container(
          margin: const EdgeInsets.symmetric(horizontal: 4),
          width: 32,
          height: 32,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            gradient: const LinearGradient(
              colors: [Color(0xFFFF4D8D), Color(0xFFFF8A3D)],
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
            ),
            boxShadow: [BoxShadow(color: const Color(0xFFFF4D8D).withOpacity(0.35), blurRadius: 8)],
          ),
          child: const Icon(Icons.videocam_rounded, color: Colors.white, size: 18),
        ),
      );
}

/// TGParty LiveStreamCard: the cover with only the count pill on top and the name at the bottom over a soft shadow.
class _LiveCoverCard extends StatelessWidget {
  const _LiveCoverCard({required this.video, required this.onTap});

  final FeedVideo video;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final image = video.isImage ? video.url : video.authorAvatar;
    final name = video.authorName.isNotEmpty ? video.authorName : 'Happy Live';
    const shadow = [Shadow(blurRadius: 3, color: Color(0x99000000))];
    return GestureDetector(
      onTap: onTap,
      child: ClipRRect(
        borderRadius: BorderRadius.circular(16),
        child: Stack(
          fit: StackFit.expand,
          children: [
            Container(
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  colors: [HL.surfaceAlt, HL.card],
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                ),
              ),
              child: image.isEmpty
                  ? Center(
                      child: Text(
                        name.characters.first.toUpperCase(),
                        style: TextStyle(color: HL.textSecondary, fontSize: 42, fontWeight: FontWeight.w800),
                      ),
                    )
                  : Image.network(
                      image,
                      fit: BoxFit.cover,
                      cacheWidth: 400,
                      errorBuilder: (_, __, ___) => const SizedBox.shrink(),
                    ),
            ),
            if (!video.isImage)
              const Center(child: Icon(Icons.play_circle_fill_rounded, color: Color(0xCCFFFFFF), size: 40)),
            Positioned(
              bottom: 0,
              left: 0,
              right: 0,
              child: Container(
                height: 62,
                decoration: const BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.bottomCenter,
                    end: Alignment.topCenter,
                    colors: [Color(0x9E000000), Color(0x00000000)],
                  ),
                ),
              ),
            ),
            PositionedDirectional(
              top: 8,
              start: 8,
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  color: const Color(0x59000000),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: const Color(0x33FFFFFF), width: 0.6),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.favorite_border_rounded, color: Colors.white, size: 12, shadows: shadow),
                    const SizedBox(width: 4),
                    Text(
                      fmtCount(video.likes),
                      style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w700, shadows: shadow),
                    ),
                  ],
                ),
              ),
            ),
            PositionedDirectional(
              bottom: 8,
              start: 8,
              end: 8,
              child: Text(
                name,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(color: Colors.white, fontSize: 12.5, fontWeight: FontWeight.w700, shadows: shadow),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// TGParty LiveNoStreamsNow: a 108 quiet disc with the camera and a red dot, the title, one line and the go-live button.
class _LiveEmptyPanel extends StatelessWidget {
  const _LiveEmptyPanel({required this.onAction});

  final VoidCallback onAction;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 64, horizontal: 32),
        child: Column(
          children: [
            Container(
              width: 108,
              height: 108,
              decoration: BoxDecoration(color: HL.surfaceAlt, shape: BoxShape.circle),
              child: Stack(
                alignment: Alignment.center,
                children: [
                  Icon(Icons.videocam_outlined, size: 48, color: HL.textSecondary),
                  const PositionedDirectional(
                    top: 34,
                    end: 30,
                    child: CircleAvatar(radius: 5, backgroundColor: Color(0xFFFF4D4F)),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 18),
            Text('لا يوجد محتوى الآن', style: TextStyle(color: HL.text, fontSize: 17, fontWeight: FontWeight.w800)),
            const SizedBox(height: 6),
            Text(
              'كن أول من ينشر فيديو أو صورة اليوم',
              textAlign: TextAlign.center,
              style: TextStyle(color: HL.textSecondary, fontSize: 13),
            ),
            const SizedBox(height: 20),
            FilledButton(
              style: FilledButton.styleFrom(
                backgroundColor: HL.primary,
                foregroundColor: HL.onPrimary,
                padding: const EdgeInsets.symmetric(horizontal: 32, vertical: 12),
                shape: const StadiumBorder(),
              ),
              onPressed: onAction,
              child: const Text('انشر الآن', style: TextStyle(fontWeight: FontWeight.w700)),
            ),
          ],
        ),
      );
}

class _RoundIcon extends StatelessWidget {
  const _RoundIcon({required this.icon, required this.onTap});

  final IconData icon;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => GestureDetector(
        onTap: onTap,
        child: Container(
          width: 38,
          height: 38,
          decoration: BoxDecoration(
            color: const Color(0x59000000),
            shape: BoxShape.circle,
            border: Border.all(color: const Color(0x2EFFFFFF)),
          ),
          child: Icon(icon, color: Colors.white, size: 18),
        ),
      );
}

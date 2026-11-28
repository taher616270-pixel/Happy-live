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
  final PageController _pc = PageController();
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
    if (s == AppLifecycleState.resumed && widget.isActive) {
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
    if (i == _cur && widget.isActive) {
      c.play();
    } else {
      c.pause();
    }
  }

  void _sync() {
    for (final k in _ctrls.keys.toList()) {
      if ((k - _cur).abs() > 1) {
        _ctrls.remove(k)?.dispose();
      }
    }
    _ensure(_cur);
    _ensure(_cur + 1);
    _ensure(_cur - 1);
    for (final e in _ctrls.entries) {
      if (e.key == _cur && widget.isActive) {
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
          color: const Color(0xFF130E22).withOpacity(0.98),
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
                  gradient: const [kNeonAmber, Color(0xFFFF5500)],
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
          color: const Color(0xFF1E1533),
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
          backgroundColor: const Color(0xFF1C1132),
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
          color: const Color(0xFF130E22).withOpacity(0.98),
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
              tileColor: const Color(0xFF1E1533),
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
              tileColor: const Color(0xFF1E1533),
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

  @override
  Widget build(BuildContext context) {
    final top = MediaQuery.of(context).padding.top;
    return Directionality(
      textDirection: TextDirection.rtl,
      child: Scaffold(
        backgroundColor: const Color(0xFF090710),
        body: Stack(
          children: [
            Column(
              children: [
                Expanded(
                  child: _loading
                      ? const Center(
                          child: CircularProgressIndicator(color: kNeonCyan, strokeWidth: 2),
                        )
                      : _videos.isEmpty
                          ? const Center(
                              child: Text(
                                'لا توجد فيديوهات حالياً في هذه الخلاصة',
                                style: TextStyle(color: Colors.white54, fontSize: 14),
                              ),
                            )
                          : PageView.builder(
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
                                  onComments: () => showFeedComments(
                                    context,
                                    widget.repo,
                                    v,
                                    () => setState(() {}),
                                  ),
                                  onShare: () => showFeedShare(
                                    context,
                                    widget.repo,
                                    v,
                                    () => setState(() => v.shares++),
                                  ),
                                  onLiveTap: _triggerLiveAction,
                                );
                              },
                            ),
                ),
                if (widget.showBottomNav) FeedBottomNav(current: 0, onTap: widget.onNavTap),
              ],
            ),

            // Top Bar with Cyber Neon Tabs & Buttons
            Positioned(
              top: top + 6,
              left: 0,
              right: 0,
              height: 46,
              child: Stack(
                alignment: Alignment.center,
                children: [
                  // Search icon on left (RTL)
                  Align(
                    alignment: Alignment.centerLeft,
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 14),
                      child: GestureDetector(
                        behavior: HitTestBehavior.opaque,
                        onTap: () => Navigator.push(
                          context,
                          MaterialPageRoute(builder: (_) => FeedSearchPage(repo: widget.repo)),
                        ),
                        child: Container(
                          width: 38,
                          height: 38,
                          decoration: BoxDecoration(
                            color: const Color(0x33000000),
                            shape: BoxShape.circle,
                            border: Border.all(color: Colors.white.withOpacity(0.18)),
                            boxShadow: const [
                              BoxShadow(color: Color(0x2200F0FF), blurRadius: 6),
                            ],
                          ),
                          child: const Icon(Icons.search_rounded, color: kNeonCyan, size: 22),
                        ),
                      ),
                    ),
                  ),

                  // Center tabs in frosted glass pill
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 4),
                    decoration: BoxDecoration(
                      color: const Color(0x50000000),
                      borderRadius: BorderRadius.circular(22),
                      border: Border.all(color: Colors.white.withOpacity(0.15)),
                    ),
                    child: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        _TabText(
                          'مباشر',
                          _tab == FeedTab.following,
                          () {
                            _setTab(FeedTab.following);
                            _showLiveStreamSheet();
                          },
                          isLive: true,
                        ),
                        const SizedBox(width: 14),
                        _TabText(
                          'لك',
                          _tab == FeedTab.forYou,
                          () => _setTab(FeedTab.forYou),
                          isLive: false,
                        ),
                      ],
                    ),
                  ),

                  // Right side: Add Media button & Live icon
                  Align(
                    alignment: Alignment.centerRight,
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 14),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          _AddMediaButton(onTap: _openAddMediaSheet),
                          const SizedBox(width: 10),
                          GestureDetector(
                            onTap: _triggerLiveAction,
                            child: const LiveIcon(),
                          ),
                        ],
                      ),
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
}

class _AddMediaButton extends StatelessWidget {
  final VoidCallback onTap;
  const _AddMediaButton({required this.onTap});

  @override
  Widget build(BuildContext context) => GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Container(
          height: 36,
          padding: const EdgeInsets.symmetric(horizontal: 10),
          decoration: BoxDecoration(
            gradient: const LinearGradient(
              colors: [kNeonFuchsia, kNeonCyan],
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
            ),
            borderRadius: BorderRadius.circular(18),
            boxShadow: const [
              BoxShadow(color: Color(0x77FF177D), blurRadius: 8),
            ],
          ),
          child: const Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(Icons.add_rounded, color: Colors.white, size: 20),
              SizedBox(width: 3),
              Text(
                'نشر',
                style: TextStyle(color: Colors.white, fontSize: 12.5, fontWeight: FontWeight.bold),
              ),
            ],
          ),
        ),
      );
}

class _TabText extends StatelessWidget {
  final String text;
  final bool selected;
  final VoidCallback onTap;
  final bool isLive;

  const _TabText(
    this.text,
    this.selected,
    this.onTap, {
    this.isLive = false,
  });

  @override
  Widget build(BuildContext context) => GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (isLive) ...[
                  const LivePulseDot(size: 6),
                  const SizedBox(width: 4),
                ],
                Text(
                  text,
                  style: TextStyle(
                    color: selected ? Colors.white : const Color(0xB3FFFFFF),
                    fontSize: 15.5,
                    fontWeight: selected ? FontWeight.w800 : FontWeight.w500,
                    shadows: selected
                        ? [
                            Shadow(
                              color: isLive ? kNeonFuchsia : kNeonCyan,
                              blurRadius: 8,
                            ),
                          ]
                        : const [Shadow(color: Color(0x66000000), blurRadius: 4)],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 3),
            Container(
              width: 24,
              height: 2.5,
              decoration: BoxDecoration(
                color: selected
                    ? (isLive ? kNeonFuchsia : kNeonCyan)
                    : Colors.transparent,
                borderRadius: BorderRadius.circular(2),
                boxShadow: selected
                    ? [
                        BoxShadow(
                          color: (isLive ? kNeonFuchsia : kNeonCyan).withOpacity(0.8),
                          blurRadius: 6,
                        ),
                      ]
                    : null,
              ),
            ),
          ],
        ),
      );
}

import 'dart:async';
import 'dart:math' as math;
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:video_player/video_player.dart';
import 'feed_icons.dart';
import 'feed_models.dart';
import 'feed_repository.dart';

class _Burst {
  final int id;
  final Offset pos;
  final double angle;
  _Burst(this.id, this.pos, this.angle);
}

class FeedItem extends StatefulWidget {
  final FeedVideo video;
  final VideoPlayerController? ctrl;
  final String? videoError;
  final VoidCallback onRetry;
  final FeedRepository repo;
  final VoidCallback onComments, onShare;
  final VoidCallback? onLiveTap;

  const FeedItem({
    super.key,
    required this.video,
    required this.ctrl,
    this.videoError,
    required this.onRetry,
    required this.repo,
    required this.onComments,
    required this.onShare,
    this.onLiveTap,
  });

  @override
  State<FeedItem> createState() => _FeedItemState();
}

class _FeedItemState extends State<FeedItem> with TickerProviderStateMixin {
  late final AnimationController _likePop =
      AnimationController(vsync: this, duration: const Duration(milliseconds: 450));
  late final AnimationController _savePop =
      AnimationController(vsync: this, duration: const Duration(milliseconds: 450));
  late final AnimationController _playPauseAnim =
      AnimationController(vsync: this, duration: const Duration(milliseconds: 350));

  final List<_Burst> _bursts = [];
  int _burstId = 0;
  DateTime? _lastTap;
  Timer? _single;
  bool _paused = false;
  bool _expanded = false;
  bool _muted = false;
  bool _showPlayIcon = false;
  String? _flyingGiftEmoji;

  FeedVideo get v => widget.video;

  @override
  void initState() {
    super.initState();
    // Default audio: unmuted on mobile, on web start unmuted if user interacted or let user toggle
    _muted = kIsWeb ? true : false;
    _checkInitialAudio();
  }

  void _checkInitialAudio() {
    final c = widget.ctrl;
    if (c != null && c.value.isInitialized) {
      if (!_muted) {
        c.setVolume(1.0);
      } else {
        c.setVolume(0.0);
      }
    }
  }

  @override
  void didUpdateWidget(covariant FeedItem oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.ctrl != widget.ctrl) {
      final c = widget.ctrl;
      if (c != null && c.value.isInitialized) {
        c.setVolume(_muted ? 0.0 : 1.0);
        if (!_paused) c.play();
      }
    }
  }

  @override
  void dispose() {
    _single?.cancel();
    _likePop.dispose();
    _savePop.dispose();
    _playPauseAnim.dispose();
    super.dispose();
  }

  void _toggleMute() {
    final c = widget.ctrl;
    setState(() {
      _muted = !_muted;
    });
    if (c != null) {
      c.setVolume(_muted ? 0.0 : 1.0);
    }
    ScaffoldMessenger.of(context).hideCurrentSnackBar();
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        duration: const Duration(milliseconds: 1200),
        backgroundColor: const Color(0xFF1B132C),
        behavior: SnackBarBehavior.floating,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        content: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(_muted ? Icons.volume_off_rounded : Icons.volume_up_rounded,
                color: _muted ? Colors.white70 : kNeonCyan, size: 20),
            const SizedBox(width: 8),
            Text(
              _muted ? 'تم كتم الصوت' : 'تم تشغيل الصوت 🔊',
              style: const TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.bold),
            ),
          ],
        ),
      ),
    );
  }

  void _toggleLike() {
    setState(() {
      v.liked = !v.liked;
      v.likes += v.liked ? 1 : -1;
    });
    if (v.liked) _likePop.forward(from: 0);
    widget.repo.setLike(v.id, v.liked).catchError((_) {});
  }

  void _toggleSave() {
    setState(() {
      v.saved = !v.saved;
      v.saves += v.saved ? 1 : -1;
    });
    if (v.saved) _savePop.forward(from: 0);
    widget.repo.setSave(v.id, v.saved).catchError((_) {});
  }

  void _follow() {
    setState(() => v.following = true);
    widget.repo.follow(v.id).catchError((_) {});
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text('تمت متابعة ${v.authorName} ✨'),
        backgroundColor: const Color(0xFF1B132C),
      ),
    );
  }

  void _showQuickGiftSheet() {
    int balance = 1250;
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      isScrollControlled: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) {
          return Container(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
            decoration: BoxDecoration(
              color: const Color(0xFF130D24).withOpacity(0.97),
              borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
              border: Border.all(color: kNeonCyan.withOpacity(0.35)),
              boxShadow: const [
                BoxShadow(color: Color(0x6600F0FF), blurRadius: 20),
              ],
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Container(
                  width: 38,
                  height: 4,
                  decoration: BoxDecoration(
                    color: Colors.white24,
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
                const SizedBox(height: 12),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Row(
                      children: [
                        const Icon(Icons.card_giftcard_rounded, color: kNeonFuchsia, size: 22),
                        const SizedBox(width: 8),
                        Text(
                          'إرسال هدية إلى ${v.authorName}',
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 15,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ],
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(
                        color: const Color(0xFF24153E),
                        borderRadius: BorderRadius.circular(14),
                        border: Border.all(color: kNeonAmber.withOpacity(0.5)),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          const Icon(Icons.monetization_on_rounded, color: kNeonAmber, size: 14),
                          const SizedBox(width: 4),
                          Text(
                            '$balance',
                            style: const TextStyle(color: kNeonAmber, fontSize: 12.5, fontWeight: FontWeight.bold),
                          ),
                          const SizedBox(width: 6),
                          GestureDetector(
                            onTap: () {
                              setSheetState(() => balance += 500);
                              ScaffoldMessenger.of(context).showSnackBar(
                                const SnackBar(content: Text('تمت إضافة 500 كوينز تجريبية للمحفظة 🪙')),
                              );
                            },
                            child: const Text('شحن +', style: TextStyle(color: kNeonCyan, fontSize: 11, fontWeight: FontWeight.bold)),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 16),
                GridView.count(
                  crossAxisCount: 4,
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  crossAxisSpacing: 10,
                  mainAxisSpacing: 12,
                  childAspectRatio: 0.82,
                  children: [
                    _giftTile(ctx, '🌹', 'وردة', 10, () => _sendGiftTrigger('🌹', 'وردة', 10)),
                    _giftTile(ctx, '🚀', 'صاروخ', 100, () => _sendGiftTrigger('🚀', 'صاروخ', 100)),
                    _giftTile(ctx, '🏎️', 'سيارة سباق', 500, () => _sendGiftTrigger('🏎️', 'سيارة سباق', 500)),
                    _giftTile(ctx, '👑', 'تاج VIP', 1000, () => _sendGiftTrigger('👑', 'تاج VIP', 1000)),
                    _giftTile(ctx, '🦁', 'أسد لايف', 3000, () => _sendGiftTrigger('🦁', 'أسد لايف', 3000)),
                    _giftTile(ctx, '🏰', 'قلعة الملوك', 5000, () => _sendGiftTrigger('🏰', 'قلعة الملوك', 5000)),
                    _giftTile(ctx, '💎', 'ألماسة نيون', 200, () => _sendGiftTrigger('💎', 'ألماسة نيون', 200)),
                    _giftTile(ctx, '🔥', 'شعلة نارية', 50, () => _sendGiftTrigger('🔥', 'شعلة نارية', 50)),
                  ],
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  void _sendGiftTrigger(String emoji, String title, int cost) {
    Navigator.pop(context);
    setState(() {
      _flyingGiftEmoji = emoji;
    });

    // Reset flying gift after 2 seconds
    Future.delayed(const Duration(milliseconds: 2200), () {
      if (mounted) setState(() => _flyingGiftEmoji = null);
    });

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        backgroundColor: const Color(0xFF1E1035),
        content: Row(
          children: [
            Text(emoji, style: const TextStyle(fontSize: 24)),
            const SizedBox(width: 10),
            Text('أرسلت $title ($cost كوينز) إلى ${v.authorName}! 🚀✨'),
          ],
        ),
      ),
    );
  }

  Widget _giftTile(BuildContext ctx, String emoji, String title, int coins, VoidCallback onSend) =>
      GestureDetector(
        onTap: onSend,
        child: Container(
          decoration: BoxDecoration(
            color: const Color(0xFF1E1433),
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: kNeonFuchsia.withOpacity(0.3)),
          ),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Text(emoji, style: const TextStyle(fontSize: 26)),
              const SizedBox(height: 4),
              Text(
                title,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w600),
              ),
              const SizedBox(height: 2),
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  const Icon(Icons.monetization_on_rounded, color: kNeonAmber, size: 10),
                  const SizedBox(width: 2),
                  Text('$coins', style: const TextStyle(color: kNeonAmber, fontSize: 10, fontWeight: FontWeight.bold)),
                ],
              ),
            ],
          ),
        ),
      );

  void _onTapVideo(TapUpDetails d) {
    final now = DateTime.now();
    if (_lastTap != null && now.difference(_lastTap!) < const Duration(milliseconds: 280)) {
      // Double tap -> Burst hearts and Like
      _single?.cancel();
      _lastTap = null;
      final b = _Burst(_burstId++, d.localPosition, (math.Random().nextDouble() - .5) * .5);
      setState(() => _bursts.add(b));
      if (!v.liked) _toggleLike();
    } else {
      _lastTap = now;
      final c = widget.ctrl;
      _single = Timer(const Duration(milliseconds: 280), () {
        _lastTap = null;
        if (c == null || !c.value.isInitialized || !mounted) return;

        if (c.value.isPlaying) {
          c.pause();
          setState(() {
            _paused = true;
            _showPlayIcon = true;
          });
          _playPauseAnim.forward(from: 0);
        } else {
          // Play video and ensure sound is unmuted if user enabled it
          if (_muted) {
            _muted = false;
            c.setVolume(1.0);
          }
          c.play();
          setState(() {
            _paused = false;
            _showPlayIcon = true;
          });
          _playPauseAnim.forward(from: 0).then((_) {
            Future.delayed(const Duration(milliseconds: 500), () {
              if (mounted) setState(() => _showPlayIcon = false);
            });
          });
        }
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = widget.ctrl;
    final ready = c != null && c.value.isInitialized;
    final landscape = ready && c.value.aspectRatio > 1.05;

    return Stack(
      fit: StackFit.expand,
      children: [
        const ColoredBox(color: Color(0xFF090710)),

        // Video / Image Media View
        if (v.isImage)
          Positioned.fill(
            child: Image.network(
              v.url,
              fit: BoxFit.cover,
              gaplessPlayback: true,
              frameBuilder: (context, child, frame, wasSynchronouslyLoaded) {
                if (wasSynchronouslyLoaded || frame != null) return child;
                return const Center(
                  child: SizedBox(
                    width: 28,
                    height: 28,
                    child: CircularProgressIndicator(strokeWidth: 2, color: kNeonCyan),
                  ),
                );
              },
              errorBuilder: (context, error, stackTrace) => const Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(Icons.broken_image_outlined, color: Colors.white70, size: 42),
                    SizedBox(height: 8),
                    Text('تعذر تحميل الصورة', style: TextStyle(color: Colors.white70)),
                  ],
                ),
              ),
            ),
          )
        else if (ready)
          (landscape
              ? Center(child: AspectRatio(aspectRatio: c.value.aspectRatio, child: VideoPlayer(c)))
              : FittedBox(
                  fit: BoxFit.cover,
                  clipBehavior: Clip.hardEdge,
                  child: SizedBox(
                    width: c.value.size.width,
                    height: c.value.size.height,
                    child: VideoPlayer(c),
                  ),
                ))
        else if (widget.videoError != null)
          Center(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.error_outline_rounded, color: kNeonFuchsia, size: 42),
                const SizedBox(height: 10),
                Text(
                  widget.videoError!,
                  textAlign: TextAlign.center,
                  style: const TextStyle(color: Colors.white70, fontSize: 13),
                ),
                const SizedBox(height: 12),
                TextButton(
                  onPressed: widget.onRetry,
                  child: const Text('إعادة المحاولة', style: TextStyle(color: kNeonCyan)),
                ),
              ],
            ),
          )
        else
          const Center(
            child: SizedBox(
              width: 32,
              height: 32,
              child: CircularProgressIndicator(strokeWidth: 2.5, color: kNeonCyan),
            ),
          ),

        // Dark gradient overlays for readability
        Positioned(
          top: 0,
          left: 0,
          right: 0,
          height: 120,
          child: IgnorePointer(
            child: Container(
              decoration: const BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [Color(0x99000000), Colors.transparent],
                ),
              ),
            ),
          ),
        ),
        Positioned(
          bottom: 0,
          left: 0,
          right: 0,
          height: 240,
          child: IgnorePointer(
            child: Container(
              decoration: const BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.bottomCenter,
                  end: Alignment.topCenter,
                  colors: [Color(0xEE090710), Color(0x99090710), Colors.transparent],
                ),
              ),
            ),
          ),
        ),

        // Big animated Play/Pause Icon overlay
        if (_paused || _showPlayIcon)
          Center(
            child: ScaleTransition(
              scale: Tween<double>(begin: 0.8, end: 1.15).animate(
                CurvedAnimation(parent: _playPauseAnim, curve: Curves.easeOutBack),
              ),
              child: Container(
                width: 72,
                height: 72,
                decoration: BoxDecoration(
                  color: const Color(0x66000000),
                  shape: BoxShape.circle,
                  border: Border.all(color: kNeonCyan.withOpacity(0.8), width: 2),
                  boxShadow: const [
                    BoxShadow(color: Color(0x6600F0FF), blurRadius: 18),
                  ],
                ),
                child: Icon(
                  _paused ? Icons.play_arrow_rounded : Icons.pause_rounded,
                  color: Colors.white,
                  size: 46,
                ),
              ),
            ),
          ),

        // Tap gestures area
        Positioned.fill(
          child: GestureDetector(
            behavior: HitTestBehavior.translucent,
            onTapUp: _onTapVideo,
          ),
        ),

        // Floating Sound / Mute Toggle Button (Top Left corner)
        Positioned(
          top: MediaQuery.of(context).padding.top + 54,
          left: 14,
          child: GestureDetector(
            onTap: _toggleMute,
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
              decoration: BoxDecoration(
                color: const Color(0x66000000),
                borderRadius: BorderRadius.circular(18),
                border: Border.all(
                  color: _muted ? Colors.white30 : kNeonCyan,
                  width: 1.2,
                ),
                boxShadow: [
                  if (!_muted)
                    const BoxShadow(color: Color(0x4400F0FF), blurRadius: 8),
                ],
              ),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    _muted ? Icons.volume_off_rounded : Icons.volume_up_rounded,
                    color: _muted ? Colors.white70 : kNeonCyan,
                    size: 18,
                  ),
                  const SizedBox(width: 4),
                  Text(
                    _muted ? 'كتم' : 'صوت 🔊',
                    style: TextStyle(
                      color: _muted ? Colors.white70 : kNeonCyan,
                      fontSize: 11.5,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),

        // Flying Gift Animation effect
        if (_flyingGiftEmoji != null)
          Center(
            child: TweenAnimationBuilder<double>(
              tween: Tween<double>(begin: 0.2, end: 1.8),
              duration: const Duration(milliseconds: 1400),
              curve: Curves.elasticOut,
              builder: (context, scale, child) {
                return Transform.scale(
                  scale: scale,
                  child: Container(
                    padding: const EdgeInsets.all(20),
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      boxShadow: const [
                        BoxShadow(color: Color(0x99FF177D), blurRadius: 40, spreadRadius: 10),
                      ],
                    ),
                    child: Text(
                      _flyingGiftEmoji!,
                      style: const TextStyle(fontSize: 80),
                    ),
                  ),
                );
              },
            ),
          ),

        // Heart Bursts on double tap
        ..._bursts.map(
          (b) => Positioned(
            left: b.pos.dx - 45,
            top: b.pos.dy - 45,
            child: TweenAnimationBuilder<double>(
              key: ValueKey(b.id),
              tween: Tween(begin: 0.3, end: 1.3),
              duration: const Duration(milliseconds: 650),
              curve: Curves.elasticOut,
              onEnd: () {
                if (mounted) setState(() => _bursts.removeWhere((e) => e.id == b.id));
              },
              builder: (_, s, __) => Transform.rotate(
                angle: b.angle,
                child: Transform.scale(
                  scale: s,
                  child: const Icon(
                    Icons.favorite_rounded,
                    size: 90,
                    color: kNeonFuchsia,
                    shadows: [
                      Shadow(color: Color(0xFFFF177D), blurRadius: 20),
                      Shadow(color: Color(0xFF00F0FF), blurRadius: 10),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),

        // Right side interaction rail
        Positioned(
          left: 12,
          bottom: 24,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              // Creator Avatar with glowing neon ring & follow button
              _buildCreatorAvatar(),
              const SizedBox(height: 18),

              // Like button with pop effect
              _railBtn(
                ScaleTransition(
                  scale: Tween(begin: 1.0, end: 1.35).animate(
                    CurvedAnimation(parent: _likePop, curve: Curves.elasticOut),
                  ),
                  child: Icon(
                    v.liked ? Icons.favorite_rounded : Icons.favorite_rounded,
                    color: v.liked ? kNeonFuchsia : Colors.white,
                    size: 32,
                    shadows: v.liked
                        ? const [
                            Shadow(color: Color(0xFFFF177D), blurRadius: 14),
                          ]
                        : const [
                            Shadow(color: Color(0x66000000), blurRadius: 6),
                          ],
                  ),
                ),
                fmtCount(v.likes),
                _toggleLike,
              ),
              const SizedBox(height: 14),

              // Comments button
              _railBtn(
                const Icon(
                  Icons.chat_bubble_rounded,
                  color: Colors.white,
                  size: 29,
                  shadows: [
                    Shadow(color: Color(0x66000000), blurRadius: 6),
                  ],
                ),
                fmtCount(v.comments),
                widget.onComments,
              ),
              const SizedBox(height: 14),

              // Gift button
              _railBtn(
                Container(
                  padding: const EdgeInsets.all(5),
                  decoration: const BoxDecoration(
                    shape: BoxShape.circle,
                    boxShadow: [
                      BoxShadow(color: Color(0x66FF177D), blurRadius: 8),
                    ],
                  ),
                  child: const Icon(
                    Icons.card_giftcard_rounded,
                    color: kNeonAmber,
                    size: 28,
                  ),
                ),
                'هدية',
                _showQuickGiftSheet,
                color: kNeonAmber,
              ),
              const SizedBox(height: 14),

              // Save / Bookmark button
              _railBtn(
                ScaleTransition(
                  scale: Tween(begin: 1.0, end: 1.35).animate(
                    CurvedAnimation(parent: _savePop, curve: Curves.elasticOut),
                  ),
                  child: Icon(
                    v.saved ? Icons.bookmark_rounded : Icons.bookmark_rounded,
                    color: v.saved ? kNeonAmber : Colors.white,
                    size: 29,
                    shadows: v.saved
                        ? const [
                            Shadow(color: Color(0xFFFFB800), blurRadius: 12),
                          ]
                        : const [
                            Shadow(color: Color(0x66000000), blurRadius: 6),
                          ],
                  ),
                ),
                fmtCount(v.saves),
                _toggleSave,
              ),
              const SizedBox(height: 14),

              // Share button
              _railBtn(
                const Icon(
                  Icons.reply_rounded,
                  color: Colors.white,
                  size: 32,
                  shadows: [
                    Shadow(color: Color(0x66000000), blurRadius: 6),
                  ],
                ),
                fmtCount(v.shares),
                widget.onShare,
              ),
              const SizedBox(height: 16),

              // Spinning Disc with sound wave toggle
              GestureDetector(
                onTap: _toggleMute,
                child: SpinDisc(avatarUrl: v.authorAvatar),
              ),
            ],
          ),
        ),

        // Bottom creator details & captions (RTL)
        Positioned(
          right: 14,
          left: 80,
          bottom: 24,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: [
              // Creator Name & VIP badge
              Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Text(
                    '@${v.authorName}',
                    style: const TextStyle(
                      color: Colors.white,
                      fontSize: 16,
                      fontWeight: FontWeight.w800,
                      shadows: [
                        Shadow(color: Color(0xAA000000), blurRadius: 8),
                      ],
                    ),
                  ),
                  const SizedBox(width: 6),
                  const Icon(Icons.verified_rounded, color: kNeonCyan, size: 16),
                  const SizedBox(width: 6),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1.5),
                    decoration: BoxDecoration(
                      gradient: const LinearGradient(colors: [Color(0xFFFFB800), Color(0xFFFF8A00)]),
                      borderRadius: BorderRadius.circular(5),
                    ),
                    child: const Text(
                      'VIP',
                      style: TextStyle(color: Colors.black, fontSize: 9.5, fontWeight: FontWeight.w900),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 6),

              // Caption text with expand/collapse
              GestureDetector(
                onTap: () => setState(() => _expanded = !_expanded),
                child: Text(
                  v.caption,
                  maxLines: _expanded ? 8 : 2,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    color: Color(0xEEFFFFFF),
                    fontSize: 13.5,
                    height: 1.35,
                    shadows: [
                      Shadow(color: Color(0xAA000000), blurRadius: 6),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: 8),

              // Sound info bar with Equalizer
              GestureDetector(
                onTap: _toggleMute,
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                    color: const Color(0x44000000),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: Colors.white.withOpacity(0.15)),
                  ),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      CyberSoundWaveBar(isPlaying: ready && (c?.value.isPlaying ?? false) && !_muted),
                      const SizedBox(width: 6),
                      Flexible(
                        child: Text(
                          v.sound.isNotEmpty ? v.sound : 'الصوت الأصلي - ${v.authorName}',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 12,
                            fontWeight: FontWeight.w500,
                          ),
                        ),
                      ),
                      const SizedBox(width: 4),
                      Icon(
                        _muted ? Icons.volume_off_rounded : Icons.volume_up_rounded,
                        color: _muted ? Colors.white54 : kNeonCyan,
                        size: 14,
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _buildCreatorAvatar() {
    return SizedBox(
      width: 54,
      height: 60,
      child: Stack(
        alignment: Alignment.topCenter,
        children: [
          Container(
            width: 48,
            height: 48,
            padding: const EdgeInsets.all(2),
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              gradient: const LinearGradient(
                colors: [kNeonFuchsia, kNeonCyan],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              boxShadow: const [
                BoxShadow(color: Color(0x66FF177D), blurRadius: 8),
              ],
            ),
            child: ClipOval(
              child: v.authorAvatar.isNotEmpty
                  ? Image.network(v.authorAvatar, fit: BoxFit.cover)
                  : const Icon(Icons.person, color: Colors.white, size: 26),
            ),
          ),
          if (!v.following)
            Positioned(
              bottom: 0,
              child: GestureDetector(
                onTap: _follow,
                child: Container(
                  width: 22,
                  height: 22,
                  decoration: const BoxDecoration(
                    color: kNeonFuchsia,
                    shape: BoxShape.circle,
                    boxShadow: [
                      BoxShadow(color: Color(0x88FF177D), blurRadius: 6),
                    ],
                  ),
                  child: const Icon(Icons.add, color: Colors.white, size: 16),
                ),
              ),
            ),
        ],
      ),
    );
  }

  Widget _railBtn(Widget icon, String label, VoidCallback onTap, {Color? color}) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: onTap,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          icon,
          const SizedBox(height: 3),
          Text(
            label,
            style: TextStyle(
              color: color ?? Colors.white,
              fontSize: 11.5,
              fontWeight: FontWeight.w700,
              shadows: const [
                Shadow(color: Color(0xAA000000), blurRadius: 4),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

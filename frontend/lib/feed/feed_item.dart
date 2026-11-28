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

  const FeedItem({
    super.key,
    required this.video,
    required this.ctrl,
    this.videoError,
    required this.onRetry,
    required this.repo,
    required this.onComments,
    required this.onShare,
  });

  @override
  State<FeedItem> createState() => _FeedItemState();
}

class _FeedItemState extends State<FeedItem> with TickerProviderStateMixin {
  late final AnimationController _likePop =
      AnimationController(vsync: this, duration: const Duration(milliseconds: 450));
  late final AnimationController _savePop =
      AnimationController(vsync: this, duration: const Duration(milliseconds: 450));
  final List<_Burst> _bursts = [];
  int _burstId = 0;
  DateTime? _lastTap;
  Timer? _single;
  bool _paused = false, _expanded = false, _muted = kIsWeb;

  FeedVideo get v => widget.video;

  @override
  void dispose() {
    _single?.cancel();
    _likePop.dispose();
    _savePop.dispose();
    super.dispose();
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
  }

  void _showQuickGiftSheet() {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Container(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
        decoration: BoxDecoration(
          color: const Color(0xFF140D26).withOpacity(0.95),
          borderRadius: const BorderRadius.vertical(top: Radius.circular(24)),
          border: Border.all(color: kNeonCyan.withOpacity(0.3)),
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
            const SizedBox(height: 14),
            Row(
              children: [
                const Icon(Icons.card_giftcard_rounded, color: kNeonAmber, size: 22),
                const SizedBox(width: 8),
                const Text(
                  'إرسال هدية للمنشئ',
                  style: TextStyle(
                    color: Colors.white,
                    fontSize: 16,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const Spacer(),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                    color: Colors.white10,
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: const Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.monetization_on_rounded, color: kNeonAmber, size: 16),
                      SizedBox(width: 4),
                      Text('رصيدك', style: TextStyle(color: Colors.white70, fontSize: 12)),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 18),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceAround,
              children: [
                _giftItem('🌹', 'وردة', '1'),
                _giftItem('🚀', 'صاروخ', '100'),
                _giftItem('👑', 'تاج VIP', '500'),
                _giftItem('🦁', 'أسد لايف', '1000'),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _giftItem(String emoji, String title, String coins) => GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: () {
          Navigator.pop(context);
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(
              content: Text('تم إرسال $title بنجاح! 🎉'),
              backgroundColor: const Color(0xFF1F1235),
            ),
          );
        },
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 58,
              height: 58,
              alignment: Alignment.center,
              decoration: BoxDecoration(
                color: const Color(0xFF23163E),
                borderRadius: BorderRadius.circular(16),
                border: Border.all(color: kNeonFuchsia.withOpacity(0.4)),
              ),
              child: Text(emoji, style: const TextStyle(fontSize: 28)),
            ),
            const SizedBox(height: 6),
            Text(title, style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600)),
            const SizedBox(height: 2),
            Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.monetization_on_rounded, color: kNeonAmber, size: 12),
                const SizedBox(width: 2),
                Text(coins, style: const TextStyle(color: kNeonAmber, fontSize: 11, fontWeight: FontWeight.w700)),
              ],
            ),
          ],
        ),
      );

  void _tapUp(TapUpDetails d) {
    final now = DateTime.now();
    if (_lastTap != null && now.difference(_lastTap!) < const Duration(milliseconds: 280)) {
      _single?.cancel();
      _lastTap = null;
      final b = _Burst(_burstId++, d.localPosition, (math.Random().nextDouble() - .5) * .5);
      setState(() => _bursts.add(b));
      if (!v.liked) _toggleLike();
    } else {
      _lastTap = now;
      final c = widget.ctrl;
      if (c != null && kIsWeb && _muted && c.value.isPlaying) {
        _muted = false;
        c.setVolume(1);
      } else if (c != null && !c.value.isPlaying) {
        if (kIsWeb) {
          _muted = false;
          c.setVolume(1);
        }
        c.play();
        if (mounted) setState(() => _paused = false);
      } else {
        _single = Timer(const Duration(milliseconds: 280), () {
          _lastTap = null;
          if (c == null || !mounted) return;
          if (c.value.isPlaying) {
            c.pause();
            setState(() => _paused = true);
          }
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = widget.ctrl;
    final ready = c != null && c.value.isInitialized;
    final landscape = ready && c.value.aspectRatio > 1.05;

    return Stack(fit: StackFit.expand, children: [
      const ColoredBox(color: Color(0xFF090710)),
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
              const Text('تعذر تشغيل الفيديو', style: TextStyle(color: Colors.white, fontSize: 15)),
              const SizedBox(height: 8),
              TextButton.icon(
                onPressed: widget.onRetry,
                icon: const Icon(Icons.refresh, color: kNeonCyan),
                label: const Text('إعادة المحاولة', style: TextStyle(color: kNeonCyan)),
              ),
            ],
          ),
        )
      else
        const Center(
          child: SizedBox(
            width: 28,
            height: 28,
            child: CircularProgressIndicator(strokeWidth: 2, color: kNeonCyan),
          ),
        ),

      // Cyber ambient shadow overlay
      const Positioned(
        left: 0,
        right: 0,
        bottom: 0,
        height: 260,
        child: IgnorePointer(
          child: DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [Color(0x00000000), Color(0xCC080611)],
              ),
            ),
          ),
        ),
      ),

      Positioned.fill(
        child: GestureDetector(behavior: HitTestBehavior.translucent, onTapUp: _tapUp),
      ),

      if (_paused)
        const IgnorePointer(
          child: Center(
            child: Icon(Icons.play_arrow_rounded, color: Color(0xDDFFFFFF), size: 90),
          ),
        ),

      for (final b in _bursts) _burstWidget(b),

      if (ready)
        Positioned(
          left: 0,
          right: 0,
          bottom: 0,
          height: 2.5,
          child: ValueListenableBuilder<VideoPlayerValue>(
            valueListenable: c,
            builder: (_, val, __) {
              final d = val.duration.inMilliseconds;
              final p = d == 0 ? 0.0 : (val.position.inMilliseconds / d).clamp(0.0, 1.0).toDouble();
              return Directionality(
                textDirection: TextDirection.ltr,
                child: Align(
                  alignment: Alignment.centerLeft,
                  child: FractionallySizedBox(
                    widthFactor: p,
                    child: Container(
                      height: 2.5,
                      decoration: const BoxDecoration(
                        gradient: LinearGradient(colors: [kNeonFuchsia, kNeonCyan]),
                      ),
                    ),
                  ),
                ),
              );
            },
          ),
        ),

      // Right action rail
      Positioned(left: 8, bottom: 14, child: _rail()),

      // Bottom caption overlay
      Positioned(right: 12, left: 86, bottom: 12, child: _caption()),
    ]);
  }

  Widget _burstWidget(_Burst b) => Positioned(
        key: ValueKey(b.id),
        left: b.pos.dx - 60,
        top: b.pos.dy - 60,
        child: IgnorePointer(
          child: TweenAnimationBuilder<double>(
            tween: Tween(begin: 0, end: 1),
            duration: const Duration(milliseconds: 800),
            onEnd: () {
              if (mounted) setState(() => _bursts.removeWhere((x) => x.id == b.id));
            },
            builder: (_, t, __) {
              final scale = t < 0.25 ? 0.4 + (t / 0.25) * 0.8 : 1.2 - 0.2 * ((t - 0.25) / 0.75);
              final op = t < .6 ? 1.0 : (1 - (t - .6) / .4).clamp(0.0, 1.0).toDouble();
              return Opacity(
                opacity: op,
                child: Transform.translate(
                  offset: Offset(0, -50 * t),
                  child: Transform.rotate(
                    angle: b.angle,
                    child: Transform.scale(
                      scale: scale,
                      child: const Icon(
                        Icons.favorite_rounded,
                        color: kNeonFuchsia,
                        size: 110,
                        shadows: [
                          Shadow(color: Color(0xCCFF177D), blurRadius: 20),
                          Shadow(color: Colors.black, blurRadius: 10),
                        ],
                      ),
                    ),
                  ),
                ),
              );
            },
          ),
        ),
      );

  Widget _rail() {
    const shadow = [
      Shadow(color: Color(0x88000000), blurRadius: 5),
    ];

    Widget label(String t, {Color color = Colors.white}) => Text(
          t,
          style: TextStyle(
            color: color,
            fontSize: 12.5,
            fontWeight: FontWeight.w700,
            shadows: shadow,
          ),
        );

    Widget pop(AnimationController c, Widget child) => AnimatedBuilder(
          animation: c,
          builder: (_, __) => Transform.scale(
            scale: 1 + .35 * math.sin(math.pi * c.value),
            child: child,
          ),
        );

    Widget item(Widget icon, String text, VoidCallback tap, {Color textColor = Colors.white}) =>
        GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: tap,
          child: Padding(
            padding: const EdgeInsets.only(bottom: 16),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                icon,
                const SizedBox(height: 4),
                label(text, color: textColor),
              ],
            ),
          ),
        );

    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        // Creator Avatar with pulsing Cyber Neon gradient ring
        Padding(
          padding: EdgeInsets.only(bottom: v.following ? 18 : 28),
          child: Stack(
            clipBehavior: Clip.none,
            alignment: Alignment.bottomCenter,
            children: [
              Container(
                width: 52,
                height: 52,
                padding: const EdgeInsets.all(2.5),
                decoration: const BoxDecoration(
                  shape: BoxShape.circle,
                  gradient: LinearGradient(
                    colors: [kNeonFuchsia, kNeonCyan],
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  ),
                  boxShadow: [
                    BoxShadow(color: Color(0x66FF177D), blurRadius: 8),
                  ],
                ),
                child: ClipOval(
                  child: v.authorAvatar.isEmpty
                      ? Container(
                          color: const Color(0xFF221A33),
                          child: const Icon(Icons.person, color: Colors.white70),
                        )
                      : Image.network(v.authorAvatar, fit: BoxFit.cover),
                ),
              ),
              if (!v.following)
                Positioned(
                  bottom: -9,
                  child: GestureDetector(
                    onTap: _follow,
                    child: Container(
                      width: 22,
                      height: 22,
                      decoration: const BoxDecoration(
                        shape: BoxShape.circle,
                        color: kNeonFuchsia,
                        boxShadow: [
                          BoxShadow(color: Color(0x99FF177D), blurRadius: 6),
                        ],
                      ),
                      child: const Icon(Icons.add_rounded, color: Colors.white, size: 16),
                    ),
                  ),
                ),
            ],
          ),
        ),

        // Like Button
        item(
          pop(
            _likePop,
            Icon(
              Icons.favorite_rounded,
              size: 36,
              color: v.liked ? kNeonFuchsia : Colors.white,
              shadows: v.liked
                  ? const [
                      Shadow(color: Color(0xCCFF177D), blurRadius: 16),
                      Shadow(color: Colors.black, blurRadius: 4),
                    ]
                  : shadow,
            ),
          ),
          fmtCount(v.likes),
          _toggleLike,
          textColor: v.liked ? kNeonFuchsia : Colors.white,
        ),

        // Comments Button
        item(
          const CommentDotsIcon(size: 36, color: Colors.white),
          v.comments == 0 ? 'تعليق' : fmtCount(v.comments),
          widget.onComments,
        ),

        // Gift Button (Style 2 Cyber Neon addition)
        item(
          Container(
            width: 36,
            height: 36,
            decoration: const BoxDecoration(
              shape: BoxShape.circle,
              gradient: LinearGradient(
                colors: [kNeonAmber, Color(0xFFFF5722)],
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
              ),
              boxShadow: [
                BoxShadow(color: Color(0x88FFB800), blurRadius: 8),
              ],
            ),
            child: const Icon(Icons.card_giftcard_rounded, color: Colors.white, size: 21),
          ),
          'هدية',
          _showQuickGiftSheet,
          textColor: kNeonAmber,
        ),

        // Bookmark / Save Button
        item(
          pop(
            _savePop,
            Icon(
              Icons.bookmark_rounded,
              size: 36,
              color: v.saved ? kNeonCyan : Colors.white,
              shadows: v.saved
                  ? const [Shadow(color: Color(0xCC00F0FF), blurRadius: 14)]
                  : shadow,
            ),
          ),
          fmtCount(v.saves),
          _toggleSave,
          textColor: v.saved ? kNeonCyan : Colors.white,
        ),

        // Share Button
        item(
          Transform(
            alignment: Alignment.center,
            transform: Matrix4.diagonal3Values(-1, 1, 1),
            child: const Icon(Icons.reply_rounded, size: 38, color: Colors.white, shadows: shadow),
          ),
          v.shares == 0 ? 'مشاركة' : fmtCount(v.shares),
          widget.onShare,
        ),

        // Spin Disc
        SpinDisc(imageUrl: v.authorAvatar),
      ],
    );
  }

  Widget _caption() {
    const shadow = [Shadow(color: Color(0xAA000000), blurRadius: 5)];

    Widget pill(IconData icon, String text, {Color color = Colors.white}) => Container(
          margin: const EdgeInsets.only(bottom: 6),
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
          decoration: BoxDecoration(
            color: const Color(0x66000000),
            borderRadius: BorderRadius.circular(6),
            border: Border.all(color: color.withOpacity(0.3)),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, color: color, size: 14),
              const SizedBox(width: 5),
              Text(text, style: TextStyle(color: color, fontSize: 12)),
            ],
          ),
        );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        if (v.repostLabel != null) pill(Icons.repeat_rounded, v.repostLabel!, color: kNeonCyan),
        if (v.template != null)
          pill(Icons.movie_creation_outlined, '${v.template} · جرب هذا القالب', color: kNeonFuchsia),

        // Author handle with verified badge
        Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              v.authorName.isEmpty ? 'Happy Live' : v.authorName,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(
                color: Colors.white,
                fontSize: 16,
                fontWeight: FontWeight.w800,
                shadows: shadow,
              ),
            ),
            const SizedBox(width: 6),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1.5),
              decoration: BoxDecoration(
                gradient: const LinearGradient(colors: [kNeonFuchsia, kNeonPurple]),
                borderRadius: BorderRadius.circular(6),
              ),
              child: const Text(
                'VIP',
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 9,
                  fontWeight: FontWeight.w900,
                ),
              ),
            ),
            const SizedBox(width: 4),
            const Icon(Icons.verified_rounded, color: kNeonCyan, size: 15),
          ],
        ),
        const SizedBox(height: 5),

        // Caption text
        GestureDetector(
          onTap: () => setState(() => _expanded = !_expanded),
          child: Text(
            v.caption,
            maxLines: _expanded ? 8 : 2,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(
              color: Colors.white,
              fontSize: 13.5,
              height: 1.35,
              shadows: shadow,
            ),
          ),
        ),
        const SizedBox(height: 7),

        // Sound ticker with animated cyber sound wave visualizer
        Row(
          children: [
            const CyberSoundWaveBar(),
            const SizedBox(width: 6),
            Expanded(
              child: Text(
                v.sound.isNotEmpty ? '♫ ${v.sound}' : '♫ الصوت الأصلي - Happy Live ♫',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  color: Colors.white70,
                  fontSize: 12.5,
                  shadows: shadow,
                ),
              ),
            ),
          ],
        ),
      ],
    );
  }
}

import 'dart:math' as math;
import 'package:flutter/material.dart';
import '../theme/app_themes.dart';

// Cyber Neon Palette (Style 2: Cyber Neon Stream)
const kFeedRed = Color(0xFFFE2C55);
Color get kFeedYellow => HL.primary;
const kFeedCyan = Color(0xFF00F0FF);
const kNeonFuchsia = Color(0xFFFF177D);
const kNeonCyan = Color(0xFF00F0FF);
const kNeonPurple = Color(0xFF9D00FF);
Color get kNeonAmber => HL.primary;

class CommentDotsIcon extends StatelessWidget {
  final double size;
  final Color color;
  const CommentDotsIcon({super.key, this.size = 36, this.color = Colors.white});

  @override
  Widget build(BuildContext context) => SizedBox(
        width: size,
        height: size,
        child: CustomPaint(painter: _CommentPainter(color)),
      );
}

class _CommentPainter extends CustomPainter {
  final Color color;
  _CommentPainter(this.color);

  @override
  void paint(Canvas canvas, Size s) {
    final w = s.width, h = s.height;
    final p = Path()
      ..addRRect(RRect.fromLTRBR(w * .04, h * .06, w * .96, h * .80, Radius.circular(w * .38)))
      ..moveTo(w * .62, h * .76)
      ..lineTo(w * .84, h * .97)
      ..lineTo(w * .80, h * .70)
      ..close();
    canvas.drawShadow(p, Colors.black, 4, false);
    canvas.drawPath(p, Paint()..color = color);
    final dot = Paint()..color = const Color(0xFF0B1020);
    for (final x in [.30, .50, .70]) {
      canvas.drawCircle(Offset(w * x, h * .43), w * .055, dot);
    }
  }

  @override
  bool shouldRepaint(covariant _CommentPainter old) => old.color != color;
}

class LiveIcon extends StatelessWidget {
  const LiveIcon({super.key});

  @override
  Widget build(BuildContext context) => SizedBox(
        width: 38,
        height: 28,
        child: Stack(
          alignment: Alignment.bottomCenter,
          children: [
            CustomPaint(size: const Size(30, 8), painter: _AntennaPainter()),
            Container(
              width: 38,
              height: 20,
              alignment: Alignment.center,
              decoration: BoxDecoration(
                gradient: const LinearGradient(
                  colors: [kNeonFuchsia, kNeonPurple],
                ),
                borderRadius: BorderRadius.circular(6),
                boxShadow: const [
                  BoxShadow(
                    color: Color(0x88FF177D),
                    blurRadius: 8,
                    offset: Offset(0, 2),
                  ),
                ],
              ),
              child: const Text(
                'LIVE',
                style: TextStyle(
                  color: Colors.white,
                  fontSize: 9.5,
                  fontWeight: FontWeight.w900,
                  letterSpacing: 0.5,
                  height: 1,
                ),
              ),
            ),
          ],
        ),
      );
}

class _AntennaPainter extends CustomPainter {
  @override
  void paint(Canvas c, Size s) {
    final p = Paint()
      ..color = kNeonCyan
      ..strokeWidth = 2
      ..strokeCap = StrokeCap.round;
    c.drawLine(Offset(s.width * .5, s.height), Offset(s.width * .25, 0), p);
    c.drawLine(Offset(s.width * .5, s.height), Offset(s.width * .75, 0), p);
  }

  @override
  bool shouldRepaint(covariant CustomPainter old) => false;
}

class PlusButton extends StatelessWidget {
  const PlusButton({super.key});

  @override
  Widget build(BuildContext context) => SizedBox(
        width: 48,
        height: 32,
        child: Stack(
          children: [
            Positioned(
              left: 0,
              child: Container(
                width: 40,
                height: 32,
                decoration: BoxDecoration(
                  color: kNeonCyan,
                  borderRadius: BorderRadius.circular(10),
                  boxShadow: const [
                    BoxShadow(color: Color(0x6600F0FF), blurRadius: 6),
                  ],
                ),
              ),
            ),
            Positioned(
              right: 0,
              child: Container(
                width: 40,
                height: 32,
                decoration: BoxDecoration(
                  color: kNeonFuchsia,
                  borderRadius: BorderRadius.circular(10),
                  boxShadow: const [
                    BoxShadow(color: Color(0x66FF177D), blurRadius: 6),
                  ],
                ),
              ),
            ),
            Center(
              child: Container(
                width: 40,
                height: 32,
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(10),
                ),
                child: const Icon(Icons.add_rounded, color: Colors.black, size: 24),
              ),
            ),
          ],
        ),
      );
}

class SpinDisc extends StatefulWidget {
  final String imageUrl;
  final String? avatarUrl;
  const SpinDisc({super.key, this.imageUrl = '', this.avatarUrl});

  @override
  State<SpinDisc> createState() => _SpinDiscState();
}

class _SpinDiscState extends State<SpinDisc> with SingleTickerProviderStateMixin {
  String get _imageUrl => widget.avatarUrl?.isNotEmpty == true ? widget.avatarUrl! : widget.imageUrl;

  late final AnimationController _c =
      AnimationController(vsync: this, duration: const Duration(seconds: 5))..repeat();

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => RotationTransition(
        turns: _c,
        child: Container(
          width: 46,
          height: 46,
          padding: const EdgeInsets.all(2.5),
          decoration: const BoxDecoration(
            shape: BoxShape.circle,
            gradient: LinearGradient(
              colors: [kNeonFuchsia, kNeonCyan, kNeonPurple],
            ),
            boxShadow: [
              BoxShadow(
                color: Color(0x6600F0FF),
                blurRadius: 8,
              ),
            ],
          ),
          child: Container(
            padding: const EdgeInsets.all(7),
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: const Color(0xFF0F0B18),
            ),
            child: ClipOval(
              child: _imageUrl.isEmpty
                  ? Container(
                      color: const Color(0xFF1F1A2E),
                      child: const Icon(Icons.music_note_rounded,
                          color: kNeonCyan, size: 16),
                    )
                  : Image.network(_imageUrl, fit: BoxFit.cover),
            ),
          ),
        ),
      );
}

class LivePulseDot extends StatefulWidget {
  final double size;
  const LivePulseDot({super.key, this.size = 8});

  @override
  State<LivePulseDot> createState() => _LivePulseDotState();
}

class _LivePulseDotState extends State<LivePulseDot>
    with SingleTickerProviderStateMixin {
  late final AnimationController _c =
      AnimationController(vsync: this, duration: const Duration(milliseconds: 1200))
        ..repeat(reverse: true);

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AnimatedBuilder(
        animation: _c,
        builder: (_, __) {
          final scale = 0.8 + 0.4 * _c.value;
          return Container(
            width: widget.size * scale,
            height: widget.size * scale,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: kNeonFuchsia,
              boxShadow: [
                BoxShadow(
                  color: kNeonFuchsia.withOpacity(0.5 + 0.4 * _c.value),
                  blurRadius: 6 * scale,
                  spreadRadius: 1,
                ),
              ],
            ),
          );
        },
      );
}

class CyberSoundWaveBar extends StatefulWidget {
  final bool isPlaying;
  const CyberSoundWaveBar({super.key, this.isPlaying = true});

  @override
  State<CyberSoundWaveBar> createState() => _CyberSoundWaveBarState();
}

class _CyberSoundWaveBarState extends State<CyberSoundWaveBar>
    with SingleTickerProviderStateMixin {
  late final AnimationController _ctrl =
      AnimationController(vsync: this, duration: const Duration(milliseconds: 800));

  @override
  void initState() {
    super.initState();
    if (widget.isPlaying) _ctrl.repeat(reverse: true);
  }

  @override
  void didUpdateWidget(covariant CyberSoundWaveBar oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.isPlaying && !oldWidget.isPlaying) {
      _ctrl.repeat(reverse: true);
    } else if (!widget.isPlaying && oldWidget.isPlaying) {
      _ctrl.stop();
      _ctrl.value = 0.5;
    }
  }

  @override
  void dispose() {
    _ctrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AnimatedBuilder(
        animation: _ctrl,
        builder: (_, __) {
          final v = _ctrl.value;
          return Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              _bar(4 + 8 * v, kNeonCyan),
              const SizedBox(width: 2),
              _bar(12 - 7 * v, kNeonFuchsia),
              const SizedBox(width: 2),
              _bar(6 + 6 * (1 - v), kNeonPurple),
            ],
          );
        },
      );

  Widget _bar(double h, Color c) => Container(
        width: 2.5,
        height: h.clamp(3.0, 14.0),
        decoration: BoxDecoration(
          color: c,
          borderRadius: BorderRadius.circular(2),
          boxShadow: [
            BoxShadow(color: c.withOpacity(0.6), blurRadius: 4),
          ],
        ),
      );
}

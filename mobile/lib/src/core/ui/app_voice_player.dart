import 'dart:math' as math;

import 'package:general/src/core/index.dart';

/// The look of a voice note, like a messenger: play/pause at the start, a waveform with a dot that moves, the length
/// (and the time of the message) under it, a speed chip, and the sender's picture with a small microphone at the end.
/// It does not know where the sound comes from; the caller feeds [playing], [position] and [duration] and acts on
/// [onToggle] / [onSeek] / [onSpeedChange] / [onRetry]. [mine] is for a bubble filled with the accent (on-accent ink).
///
/// [avatar] null draws no picture; a string is the image URL (empty draws the letters of [avatarName]).
/// [amplitudes] are values 0..1; without them a fixed shape is drawn from [seed]. [onSpeedChange] non-null shows the
/// speed chip (1x, 1.5x, 2x in turn) and gets the next speed. [failed] swaps the button for a retry button.
class AppVoicePlayer extends StatelessWidget {
  const AppVoicePlayer({
    super.key,
    required this.playing,
    required this.position,
    required this.duration,
    required this.onToggle,
    this.onSeek,
    this.loading = false,
    this.failed = false,
    this.onRetry,
    this.mine = false,
    this.avatar,
    this.avatarName = '',
    this.amplitudes,
    this.seed = 0,
    this.speed = 1,
    this.onSpeedChange,
    this.timeLabel,
    this.playLabel,
    this.pauseLabel,
    this.retryLabel,
  });

  static const double _width = 260;
  static const int _bars = 38;

  final bool playing;
  final Duration position;
  final Duration duration;
  final VoidCallback onToggle;
  final ValueChanged<Duration>? onSeek;
  final bool loading;
  final bool failed;
  final VoidCallback? onRetry;
  final bool mine;
  final String? avatar;
  final String avatarName;
  final List<double>? amplitudes;
  final int seed;
  final double speed;
  final ValueChanged<double>? onSpeedChange;

  /// The time of the message (already formatted), shown at the far end under the wave.
  final String? timeLabel;

  /// Screen-reader names of the buttons; pass translated text.
  final String? playLabel;
  final String? pauseLabel;
  final String? retryLabel;

  static const List<double> speeds = [1, 1.5, 2];

  static String format(Duration d) => '${d.inMinutes}:${d.inSeconds.remainder(60).toString().padLeft(2, '0')}';

  static String speedText(double s) => '${s == s.roundToDouble() ? s.round() : s}x';

  /// The speed after [s] in the 1 / 1.5 / 2 cycle.
  static double nextSpeed(double s) {
    final i = speeds.indexOf(s);
    return speeds[(i + 1) % speeds.length];
  }

  /// A fixed, pleasant wave of [count] bars from [seed] (the same seed always gives the same wave).
  static List<double> seededWave(int seed, int count) {
    final r = math.Random(seed);
    return [for (var i = 0; i < count; i++) 0.2 + 0.8 * (0.5 + 0.5 * math.sin(i * 0.55 + seed)) * (0.35 + 0.65 * r.nextDouble())];
  }

  @override
  Widget build(BuildContext context) {
    final Color ink = mine ? AppRole.onAccent : AppRole.textPrimary;
    final Color soft = mine ? AppRole.onAccent : AppRole.textSecondary;
    final Color played = mine ? AppRole.onAccent : AppRole.accentEdge;
    final Color idle = mine ? AppRole.onAccent.withValues(alpha: 0.45) : AppRole.textSecondary.withValues(alpha: 0.55);
    final int total = duration.inMilliseconds;
    final double value = total <= 0 ? 0 : (position.inMilliseconds / total).clamp(0.0, 1.0);
    final bool rtl = Directionality.of(context) == TextDirection.rtl;

    Widget button;
    if (failed) {
      button = AppIconButton(
        icon: Icons.refresh_rounded,
        semanticLabel: retryLabel ?? '',
        color: AppRole.dangerText,
        onPressed: onRetry,
      );
    } else if (loading) {
      button = SizedBox(
        key: const ValueKey('voice_loading'),
        width: 40.w,
        height: 40.w,
        child: Padding(
          padding: EdgeInsets.all(10.w),
          child: CircularProgressIndicator(strokeWidth: 2.5, valueColor: AlwaysStoppedAnimation(played)),
        ),
      );
    } else {
      button = AppIconButton(
        icon: playing ? Icons.pause_rounded : Icons.play_arrow_rounded,
        semanticLabel: (playing ? pauseLabel : playLabel) ?? '',
        color: ink,
        onPressed: onToggle,
      );
    }

    // No LayoutBuilder anywhere: the player must answer intrinsic sizes (it sits in an IntrinsicWidth
    // message shell). The bar count is fixed and the width is read when a gesture happens.
    final List<double> shape = _resample(amplitudes ?? seededWave(seed, _bars), _bars);
    final bool seekable = onSeek != null && total > 0 && !loading && !failed;
    final Widget wave = Builder(
      builder: (waveContext) {
        double width() => (waveContext.size?.width ?? 0) <= 0 ? 1 : waveContext.size!.width;
        return GestureDetector(
          key: const ValueKey('voice_wave'),
          behavior: HitTestBehavior.opaque,
          onTapDown: seekable ? (d) => _seek(d.localPosition.dx, width(), rtl, total) : null,
          onHorizontalDragUpdate: seekable ? (d) => _seek(d.localPosition.dx, width(), rtl, total) : null,
          child: SizedBox(
            height: 28.h,
            child: CustomPaint(
              painter: _WavePainter(shape, value, played, idle, rtl, loading || failed),
            ),
          ),
        );
      },
    );

    final Widget under = Row(
      children: [
        Text(
          format(playing || position > Duration.zero ? position : duration),
          key: const ValueKey('voice_time'),
          style: context.bodySmall.colorExt(soft),
        ),
        if (onSpeedChange != null) ...[
          AppSpace.sm.wBox,
          Semantics(
            button: true,
            label: speedText(speed),
            child: InkWell(
              key: const ValueKey('voice_speed'),
              borderRadius: BorderRadius.circular(AppRadius.full),
              onTap: () => onSpeedChange!(nextSpeed(speed)),
              child: Container(
                constraints: BoxConstraints(minHeight: 24.h, minWidth: 40.w),
                alignment: Alignment.center,
                padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.sm.w),
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(AppRadius.full),
                  border: Border.all(color: soft),
                ),
                child: Text(speedText(speed), style: context.bodySmall.w600.colorExt(ink)),
              ),
            ),
          ),
        ],
        const Spacer(),
        if (timeLabel != null && timeLabel!.isNotEmpty)
          Flexible(
            child: Padding(
              padding: EdgeInsetsDirectional.only(start: AppSpace.xs.w),
              child: Text(timeLabel!, key: const ValueKey('voice_clock'), maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodySmall.colorExt(soft)),
            ),
          ),
      ],
    );

    return SizedBox(
      width: _width.w,
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          button,
          AppSpace.xs.wBox,
          Expanded(
            child: Padding(
              padding: EdgeInsetsDirectional.only(top: AppSpace.sm.h),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [wave, AppSpace.xs.hBox, under],
              ),
            ),
          ),
          if (avatar != null) ...[AppSpace.sm.wBox, _Face(url: avatar!, name: avatarName, mine: mine)],
        ],
      ),
    );
  }

  void _seek(double dx, double w, bool rtl, int total) {
    final double f = (rtl ? 1 - dx / w : dx / w).clamp(0.0, 1.0);
    onSeek!(Duration(milliseconds: (f * total).round()));
  }

  static List<double> _resample(List<double> src, int n) {
    if (src.isEmpty) return List.filled(n, 0.3);
    return [for (var i = 0; i < n; i++) src[(i * src.length / n).floor().clamp(0, src.length - 1)].clamp(0.0, 1.0)];
  }
}

class _Face extends StatelessWidget {
  const _Face({required this.url, required this.name, required this.mine});

  final String url;
  final String name;
  final bool mine;

  @override
  Widget build(BuildContext context) {
    final double size = 44.w;
    return SizedBox(
      key: const ValueKey('voice_avatar'),
      width: size,
      height: size,
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          UserImage(
            imageSize: size,
            borderRadius: BorderRadius.circular(AppRadius.full),
            boxFit: BoxFit.cover,
            displayName: name,
            image: url,
          ),
          PositionedDirectional(
            end: -4.w,
            bottom: -2.h,
            child: Container(
              key: const ValueKey('voice_mic'),
              padding: EdgeInsets.all(2.w),
              decoration: BoxDecoration(color: mine ? AppRole.accent : AppRole.surface, shape: BoxShape.circle),
              child: Icon(Icons.mic_rounded, size: 14.w, color: mine ? AppRole.onAccent : AppRole.accentEdge),
            ),
          ),
        ],
      ),
    );
  }
}

class _WavePainter extends CustomPainter {
  _WavePainter(this.bars, this.value, this.played, this.idle, this.rtl, this.quiet);

  final List<double> bars;
  final double value;
  final Color played;
  final Color idle;
  final bool rtl;
  final bool quiet;

  @override
  void paint(Canvas canvas, Size size) {
    final int n = bars.length;
    final double step = size.width / n;
    final double barW = math.min(2.5.w, step * 0.6);
    final Paint on = Paint()..color = played;
    final Paint off = Paint()..color = idle;
    for (var i = 0; i < n; i++) {
      final double cx = (i + 0.5) * step;
      final double x = rtl ? size.width - cx : cx;
      final double h = math.max(3.0, bars[i] * size.height);
      final bool done = (i + 0.5) / n <= value;
      canvas.drawRRect(
        RRect.fromRectAndRadius(
          Rect.fromCenter(center: Offset(x, size.height / 2), width: barW, height: h),
          Radius.circular(barW / 2),
        ),
        done && !quiet ? on : off,
      );
    }
    if (!quiet && value > 0) {
      final double cx = value * size.width;
      canvas.drawCircle(Offset(rtl ? size.width - cx : cx, size.height / 2), 5.w, on);
    }
  }

  @override
  bool shouldRepaint(_WavePainter o) =>
      o.value != value || o.bars != bars || o.played != played || o.idle != idle || o.rtl != rtl || o.quiet != quiet;
}

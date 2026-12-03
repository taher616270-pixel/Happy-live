import 'package:general/src/core/index.dart';

// The look of recording a voice note, in two stages. Nothing here records, measures a drag or counts time: the caller
// feeds the values (dragOffset, progress, elapsed, amplitudes, paused) and handles the callbacks.
//
//   Holding:  AppRecordMicButton (grows, follows the finger) + AppRecordLockPill above it + AppRecordSlideBar in place of
//             the text field.
//   Locked:   AppRecordLockedPanel, a panel from the bottom (wave and time, delete, pause/resume, send).

String _clock(Duration d) => AppVoicePlayer.format(d);

/// The microphone button while the finger is down: it grows ([held]) and sits under the finger ([dragOffset], the finger's
/// movement since the press, in logical pixels, already in screen directions).
class AppRecordMicButton extends StatelessWidget {
  const AppRecordMicButton({
    super.key,
    this.held = false,
    this.dragOffset = Offset.zero,
    this.semanticLabel,
    this.heldScale = 1.6,
  });

  final bool held;
  final Offset dragOffset;
  final String? semanticLabel;
  final double heldScale;

  @override
  Widget build(BuildContext context) {
    final double size = AppSize.rowMin;
    return Semantics(
      label: semanticLabel,
      button: true,
      child: Transform.translate(
        key: const ValueKey('record_mic_move'),
        offset: dragOffset,
        child: AnimatedScale(
          key: const ValueKey('record_mic_scale'),
          scale: held ? heldScale : 1,
          duration: const Duration(milliseconds: 150),
          child: Container(
            width: size,
            height: size,
            decoration: BoxDecoration(
              color: AppRole.accent,
              shape: BoxShape.circle,
              border: Border.all(color: AppRole.primaryEdge, width: 1.5),
            ),
            child: Icon(Icons.mic_rounded, color: AppRole.onAccent, size: AppSize.icon.w),
          ),
        ),
      ),
    );
  }
}

/// The vertical pill above the held microphone: an open lock and an arrow up. As [progress] (0 to 1, how far the finger
/// went up) grows, the pill shortens, the arrow fades and at 1 the lock closes.
class AppRecordLockPill extends StatelessWidget {
  const AppRecordLockPill({super.key, required this.progress});

  final double progress;

  @override
  Widget build(BuildContext context) {
    final double p = progress.clamp(0.0, 1.0);
    final bool locked = p >= 1;
    return Container(
      key: const ValueKey('record_lock_pill'),
      width: AppSize.avatarSm.w,
      height: (AppSize.avatarLg + AppSpace.xxxl).h * (1 - 0.25 * p),
      padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
      decoration: BoxDecoration(
        color: AppRole.surface,
        borderRadius: BorderRadius.circular(AppRadius.full),
        border: Border.all(color: AppRole.border),
      ),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Icon(
            locked ? Icons.lock_rounded : Icons.lock_open_rounded,
            key: ValueKey(locked ? 'record_lock_closed' : 'record_lock_open'),
            size: AppSize.icon.w,
            color: AppRole.textPrimary,
          ),
          Opacity(
            opacity: 1 - p,
            child: Icon(Icons.keyboard_arrow_up_rounded, size: AppSize.icon.w, color: AppRole.textSecondary),
          ),
        ],
      ),
    );
  }
}

/// The bar that takes the place of the text field while holding: a red microphone, the time and "slide to cancel" with an
/// arrow pointing the cancel way (toward the start side, so it flips in RTL). [cancelProgress] (0 to 1) moves the hint away
/// and fades it, so at 1 the hint is gone.
class AppRecordSlideBar extends StatelessWidget {
  const AppRecordSlideBar({super.key, required this.elapsed, required this.slideLabel, this.cancelProgress = 0});

  final Duration elapsed;
  final String slideLabel;
  final double cancelProgress;

  @override
  Widget build(BuildContext context) {
    final double p = cancelProgress.clamp(0.0, 1.0);
    final bool rtl = Directionality.of(context) == TextDirection.rtl;
    return Container(
      key: const ValueKey('record_slide_bar'),
      padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.md.h),
      decoration: BoxDecoration(color: AppRole.surfaceSunken, borderRadius: BorderRadius.circular(AppRadius.xl.r)),
      child: Row(
        children: [
          Icon(Icons.mic_rounded, key: const ValueKey('record_dot'), size: AppSize.icon.w, color: AppRole.dangerText),
          SizedBox(width: AppSpace.sm.w),
          Text(_clock(elapsed), key: const ValueKey('record_time'), style: AppText.body(context)),
          SizedBox(width: AppSpace.sm.w),
          Expanded(
            child: Transform.translate(
            offset: Offset((rtl ? 1 : -1) * p * AppSpace.xxxl.w, 0),
            child: Opacity(
              key: const ValueKey('record_slide_hint'),
              opacity: 1 - p,
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(
                    // A `matchTextDirection` glyph: Icon mirrors it under RTL by itself, so it is not picked by the direction here
                    // (picking it as well drew it backwards). It is drawn pointing the way the hint slides: toward the start side.
                    Icons.chevron_left_rounded,
                    key: ValueKey(rtl ? 'record_arrow_right' : 'record_arrow_left'),
                    size: AppSize.icon.w,
                    color: AppRole.textSecondary,
                  ),
                  Flexible(
                    child: Text(slideLabel, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.body(context, color: AppRole.textSecondary)),
                  ),
                ],
              ),
            ),
            ),
          ),
          SizedBox(width: AppSpace.md.w),
        ],
      ),
    );
  }
}

/// The panel that replaces the write box once the recording is locked: the wave and the time on one line, and under it
/// a red delete button, the pause/resume button and send. [amplitudes] are the recent loudness values (0 to 1), newest last.
class AppRecordLockedPanel extends StatelessWidget {
  const AppRecordLockedPanel({
    super.key,
    required this.elapsed,
    required this.amplitudes,
    required this.paused,
    required this.onDelete,
    required this.onTogglePause,
    required this.onSend,
    this.deleteLabel,
    this.pauseLabel,
    this.resumeLabel,
    this.sendLabel,
  });

  final Duration elapsed;
  final List<double> amplitudes;
  final bool paused;
  final VoidCallback onDelete;
  final VoidCallback onTogglePause;
  final VoidCallback onSend;

  /// Names of the buttons; pass translated text. The pause/resume button shows its own name as text.
  final String? deleteLabel;
  final String? pauseLabel;
  final String? resumeLabel;
  final String? sendLabel;

  @override
  Widget build(BuildContext context) {
    final String toggleLabel = (paused ? resumeLabel : pauseLabel) ?? '';
    return Container(
      key: const ValueKey('record_locked_panel'),
      padding: EdgeInsets.all(AppSpace.lg.w),
      decoration: BoxDecoration(
        color: AppRole.surface,
        borderRadius: BorderRadiusDirectional.vertical(top: Radius.circular(AppRadius.sheet.r)),
      ),
      child: SafeArea(
        top: false,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              children: [
                Expanded(child: _Wave(amplitudes: amplitudes, paused: paused)),
                SizedBox(width: AppSpace.md.w),
                Text(_clock(elapsed), key: const ValueKey('record_time'), style: AppText.heading(context)),
              ],
            ),
            SizedBox(height: AppSpace.lg.h),
            Row(
              children: [
                Material(
                  color: AppRole.danger.withValues(alpha: 0.14),
                  shape: const CircleBorder(),
                  child: IconButton(
                    key: const ValueKey('record_delete'),
                    tooltip: deleteLabel,
                    onPressed: onDelete,
                    icon: Icon(Icons.delete_outline_rounded, color: AppRole.dangerText),
                  ),
                ),
                SizedBox(width: AppSpace.md.w),
                Expanded(
                  child: Material(
                    color: AppRole.surfaceSunken,
                    borderRadius: BorderRadius.circular(AppRadius.full),
                    child: InkWell(
                      key: const ValueKey('record_toggle'),
                      borderRadius: BorderRadius.circular(AppRadius.full),
                      onTap: onTogglePause,
                      child: Padding(
                        padding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Icon(
                              paused ? Icons.mic_rounded : Icons.pause_rounded,
                              key: ValueKey(paused ? 'record_icon_resume' : 'record_icon_pause'),
                              color: AppRole.textPrimary,
                            ),
                            SizedBox(width: AppSpace.sm.w),
                            Text(toggleLabel, style: AppText.body(context)),
                          ],
                        ),
                      ),
                    ),
                  ),
                ),
                SizedBox(width: AppSpace.md.w),
                Semantics(
                  button: true,
                  label: sendLabel ?? '',
                  excludeSemantics: true,
                  onTap: onSend,
                  child: Material(
                    key: const ValueKey('record_send'),
                    color: AppRole.accent,
                    shape: CircleBorder(side: BorderSide(color: AppRole.primaryEdge, width: 1.5)),
                    child: InkWell(
                      customBorder: const CircleBorder(),
                      onTap: onSend,
                      child: SizedBox(
                        width: AppSize.rowMin,
                        height: AppSize.rowMin,
                        child: Icon(Icons.send_rounded, color: AppRole.onAccent, size: AppSize.icon.w),
                      ),
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _Wave extends StatelessWidget {
  const _Wave({required this.amplitudes, required this.paused});

  final List<double> amplitudes;
  final bool paused;

  @override
  Widget build(BuildContext context) {
    final double bar = 3.w, gap = 2.w, maxH = 28.h, dot = 3.w;
    return SizedBox(
      key: const ValueKey('record_wave'),
      height: maxH,
      child: LayoutBuilder(
        builder: (context, box) {
          final int count = (box.maxWidth / (bar + gap)).floor().clamp(1, 400);
          final Color ink = paused ? AppRole.textSecondary : AppRole.textPrimary;
          final List<double> shown = amplitudes.length > count ? amplitudes.sublist(amplitudes.length - count) : amplitudes;
          return Row(
            mainAxisAlignment: MainAxisAlignment.end,
            children: [
              for (int i = 0; i < count - shown.length; i++)
                Padding(
                  padding: EdgeInsets.only(left: gap / 2, right: gap / 2),
                  child: Container(width: dot, height: dot, decoration: BoxDecoration(color: AppRole.border, shape: BoxShape.circle)),
                ),
              for (final v in shown)
                Padding(
                  padding: EdgeInsets.only(left: gap / 2, right: gap / 2),
                  child: Container(
                    width: bar,
                    height: (v.clamp(0.0, 1.0) * maxH).clamp(dot, maxH),
                    decoration: BoxDecoration(color: ink, borderRadius: BorderRadius.circular(bar)),
                  ),
                ),
            ],
          );
        },
      ),
    );
  }
}

import 'package:general/src/core/index.dart';

/// One step of [AppTimeline]: what happened, when, and an optional note (the reason a request was refused).
class AppTimelineStep {
  const AppTimelineStep({required this.title, this.time, this.note, this.tone = AppMiniLabelTone.accent, this.done = true});

  final String title;
  final String? time;
  final String? note;

  /// Colours the dot: accent for a step that went through, warning for the one being waited on, danger for a refusal.
  final AppMiniLabelTone tone;

  /// False draws the dot hollow (a step still ahead).
  final bool done;
}

/// A vertical list of steps joined by a line (sent, under review, accepted or refused). Order is as given, top to bottom.
class AppTimeline extends StatelessWidget {
  const AppTimeline({super.key, required this.steps});

  final List<AppTimelineStep> steps;

  static const double dot = 20;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (var i = 0; i < steps.length; i++)
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                SizedBox(
                  width: dot.w,
                  child: Column(
                    children: [
                      _Dot(step: steps[i]),
                      if (i < steps.length - 1) Expanded(child: Container(key: ValueKey('app_timeline_line_$i'), width: 2.w, color: AppRole.borderStrong)),
                    ],
                  ),
                ),
                AppSpace.md.wBox,
                Expanded(
                  child: Padding(
                    padding: EdgeInsets.only(bottom: i < steps.length - 1 ? AppSpace.lg.h : 0),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(steps[i].title, style: context.bodyMedium.size(15).w700.colorExt(steps[i].done ? AppRole.textPrimary : AppRole.textSecondary)),
                        if (steps[i].time != null) Text(steps[i].time!, style: AppText.caption(context)),
                        if (steps[i].note != null) ...[
                          AppSpace.xs.hBox,
                          Text(steps[i].note!, style: AppText.preview(context, color: steps[i].tone == AppMiniLabelTone.danger ? AppRole.dangerText : AppRole.textSecondary)),
                        ],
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
}

class _Dot extends StatelessWidget {
  const _Dot({required this.step});

  final AppTimelineStep step;

  @override
  Widget build(BuildContext context) {
    final Color c = switch (step.tone) {
      AppMiniLabelTone.warning => AppRole.warning,
      AppMiniLabelTone.danger => AppRole.danger,
      AppMiniLabelTone.neutral => AppRole.borderStrong,
      _ => AppRole.accentEdge,
    };
    return Container(
      width: AppTimeline.dot.w,
      height: AppTimeline.dot.w,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: step.done ? c : ColorManager.transparent,
        border: Border.all(color: c, width: 2),
      ),
      child: step.done
          ? Icon(
              step.tone == AppMiniLabelTone.danger ? Icons.close_rounded : Icons.check_rounded,
              size: 14.w,
              color: ColorManager.readableInk(AppRole.textPrimary, [c]),
            )
          : null,
    );
  }
}

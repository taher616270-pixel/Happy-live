import 'package:general/src/core/index.dart';

/// Where the card's subject stands: [running] and [upcoming] read at full ink, [ended] fades the art only.
enum AppEventCardState { running, upcoming, ended }

/// A wide list card: an art tile at the start, the title, a one-line sentence, a state chip with a countdown line, and a chevron that
/// follows the reading direction. The whole card is one button. Every word is given by the caller already translated (the card
/// translates nothing and counts nothing); [countdown] is the finished sentence ("Ends in 6 days 19 hours").
///
/// The state sets the chip only: [AppEventCardState.running] takes the accent chip, the others the neutral one. An [AppEventCardState.ended]
/// card draws its [art] at half saturation and 60% opacity; the text keeps its full ink (faded text would fail the contrast floor).
class AppEventCard extends StatelessWidget {
  const AppEventCard({
    super.key,
    required this.title,
    required this.art,
    required this.state,
    required this.stateLabel,
    this.subtitle,
    this.countdown,
    this.onTap,
  });

  final String title;
  final String? subtitle;

  /// Drawn inside a 64 dp square on the 80 dp art tile, contained. A picture or an icon.
  final Widget art;
  final AppEventCardState state;

  /// The chip text: the state in words.
  final String stateLabel;
  final String? countdown;
  final VoidCallback? onTap;

  static const double _artTile = 80;
  static const double _art = 64;
  static const double _minHeight = 104;
  static const double _chipGap = 8;

  /// The art at half saturation: a luminance-weighted blend between grey and the colour.
  static const ColorFilter _desaturate = ColorFilter.matrix(<double>[
    0.6063, 0.3575, 0.0361, 0, 0, //
    0.1063, 0.8575, 0.0361, 0, 0, //
    0.1063, 0.3575, 0.5361, 0, 0, //
    0, 0, 0, 1, 0,
  ]);

  @override
  Widget build(BuildContext context) {
    final ended = state == AppEventCardState.ended;
    Widget artView = SizedBox(width: _art.w, height: _art.w, child: FittedBox(fit: BoxFit.contain, child: art));
    if (ended) {
      artView = Opacity(opacity: 0.6, child: ColorFiltered(colorFilter: _desaturate, child: artView));
    }
    final text = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(title, maxLines: 2, overflow: TextOverflow.ellipsis, style: AppText.title(context)),
        if (subtitle != null && subtitle!.isNotEmpty) Text(subtitle!, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.preview(context)),
        SizedBox(height: _chipGap.h),
        Row(
          children: [
            AppChip(label: stateLabel, tone: running ? AppChipTone.accent : AppChipTone.neutral),
            if (countdown != null && countdown!.isNotEmpty) ...[
              SizedBox(width: AppSpace.sm.w),
              Icon(Icons.schedule_outlined, size: 16.w, color: AppRole.textSecondary),
              SizedBox(width: AppSpace.xs.w),
              Flexible(child: Text(countdown!, maxLines: 2, overflow: TextOverflow.ellipsis, style: AppText.preview(context))),
            ],
          ],
        ),
      ],
    );
    return Semantics(
      button: onTap != null,
      excludeSemantics: true,
      label: [title, stateLabel, if (countdown != null) countdown!].join(', '),
      onTap: onTap,
      child: AppCard(
        child: Material(
          type: MaterialType.transparency,
          child: InkWell(
            onTap: onTap,
            focusColor: AppRole.focusRing.withValues(alpha: 0.12),
            overlayColor: WidgetStateProperty.resolveWith(
              (states) => states.contains(WidgetState.pressed) ? AppRole.textPrimary.withValues(alpha: 0.08) : null,
            ),
            child: ConstrainedBox(
              constraints: BoxConstraints(minHeight: _minHeight.h),
              child: Padding(
                padding: EdgeInsets.all(AppSpace.md.w),
                child: Row(
                  children: [
                    Container(
                      width: _artTile.w,
                      height: _artTile.w,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(color: AppRole.accentSoft, borderRadius: BorderRadius.circular(AppRadius.md.r)),
                      child: artView,
                    ),
                    SizedBox(width: AppSpace.md.w),
                    Expanded(child: text),
                    SizedBox(width: AppSpace.sm.w),
                    ForwardChevron(size: 20.w, color: AppRole.textSecondary),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }

  bool get running => state == AppEventCardState.running;
}

/// The loading shape of [AppEventCard]: the same card, an art tile and three bars.
class AppEventCardSkeleton extends StatelessWidget {
  const AppEventCardSkeleton({super.key});

  @override
  Widget build(BuildContext context) {
    return AppCard(
      child: ConstrainedBox(
        constraints: BoxConstraints(minHeight: AppEventCard._minHeight.h),
        child: Padding(
          padding: EdgeInsets.all(AppSpace.md.w),
          child: Row(
            children: [
              AppSkeleton(width: AppEventCard._artTile.w, height: AppEventCard._artTile.w, radius: AppRadius.md),
              SizedBox(width: AppSpace.md.w),
              Expanded(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    AppSkeleton(width: 140.w, height: 16.h),
                    SizedBox(height: AppSpace.sm.h),
                    AppSkeleton(width: 200.w, height: 12.h),
                    SizedBox(height: 10.h),
                    AppSkeleton(width: 64.w, height: 24.h, radius: AppRadius.full),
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

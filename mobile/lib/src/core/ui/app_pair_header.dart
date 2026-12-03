import 'package:general/src/core/index.dart';

/// The head of a page about a pair: the owner's picture at the start, the partner's at the
/// end, and a round mark over the middle where they meet. Without a partner the end is a dashed circle that says what to do; the pair
/// chip and the "since" line sit under the names. Nothing here loads or navigates: the caller passes the pictures, the texts and the taps.
class AppPairHeader extends StatelessWidget {
  const AppPairHeader({
    super.key,
    required this.startName,
    required this.startImage,
    required this.mark,
    this.endName,
    this.endImage,
    this.emptyLabel,
    this.chipLabel,
    this.sinceLabel,
    this.onEndTap,
    this.semanticsLabel,
    this.footer,
  });

  final String startName;
  final String startImage;

  /// The round mark over the middle (the product's 40 dp picture).
  final Widget mark;

  /// The partner; null [endName] draws the dashed "no partner chosen" circle with [emptyLabel].
  final String? endName;
  final String? endImage;
  final String? emptyLabel;
  final String? chipLabel;
  final String? sinceLabel;
  final VoidCallback? onEndTap;
  final String? semanticsLabel;

  /// Anything that belongs to this pair and sits inside its card under the names (the pair's level, for one).
  final Widget? footer;

  static const double _photo = 96;
  static const double _mark = 56;

  bool get _hasEnd => endName != null;

  Widget _photoCircle(BuildContext context, {required String name, required String image, VoidCallback? onTap}) {
    final double size = _photo.w;
    return GestureDetector(
      onTap: onTap,
      behavior: HitTestBehavior.opaque,
      child: Container(
        width: size,
        height: size,
        decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: AppRole.surface, width: 3)),
        child: ClipOval(
          child: UserImage(imageSize: size, boxFit: BoxFit.cover, displayName: name, image: image),
        ),
      ),
    );
  }

  Widget _label(BuildContext context, String text, {required Color color, bool strong = true}) => SizedBox(
    width: 140.w,
    child: Directionality(
      textDirection: Directionality.of(context),
      child: Text(
        text,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        textAlign: TextAlign.center,
        style: (strong ? AppText.body(context).w600 : AppText.caption(context)).colorExt(color),
      ),
    ),
  );

  @override
  Widget build(BuildContext context) {
    // The head of the page wears what the top bar wears: while a named theme is chosen its header gradient and ink (PageHeaderPaint, the one source of the bar);
    // without one the panel's own soft card, as before.
    final PageHeaderPaint? paint = PageHeaderPaint.of(ColorManager.palette.isDark ? Brightness.dark : Brightness.light);
    final Color ink = paint?.ink ?? AppRole.textPrimary;
    // The quiet ink: the theme's own idle ink on its header (held 4.5:1 on it by the theme), and without a theme the page ink faded only as far as it still reads on the card.
    final Color softInk = paint == null
        ? ColorManager.fadedInk(AppRole.textPrimary, over: [AppRole.surface, Color.alphaBlend(AppRole.accentSoft, AppRole.surface)], alpha: 0.7)
        : paint.idle;
    final Widget start = Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        _photoCircle(context, name: startName, image: startImage),
        SizedBox(height: AppSpace.sm.h),
        _label(context, startName, color: ink),
      ],
    );

    final Widget end = Column(
      key: ValueKey(endName ?? '_none'),
      mainAxisSize: MainAxisSize.min,
      children: [
        if (_hasEnd)
          _photoCircle(context, name: endName!, image: endImage ?? '', onTap: onEndTap)
        else
          GestureDetector(
            onTap: onEndTap,
            behavior: HitTestBehavior.opaque,
            child: AppDashedBox(
              key: const ValueKey('pair_empty_end'),
              width: _photo.w,
              height: _photo.w,
              radius: _photo.w / 2,
              color: paint == null ? AppRole.borderStrong : softInk,
              child: Icon(Icons.add_rounded, size: 32.w, color: softInk),
            ),
          ),
        SizedBox(height: AppSpace.sm.h),
        _hasEnd ? _label(context, endName!, color: ink) : _label(context, emptyLabel ?? '', color: ink, strong: false),
      ],
    );

    final Widget markCircle = Opacity(
      opacity: _hasEnd ? 1 : 0.55,
      child: Container(
        width: _mark.w,
        height: _mark.w,
        padding: EdgeInsets.all(8.w),
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: AppRole.surface,
          border: Border.all(color: AppRole.border),
          boxShadow: [BoxShadow(color: AppRole.textPrimary.withValues(alpha: 0.12), blurRadius: 8, offset: const Offset(0, 2))],
        ),
        child: mark,
      ),
    );

    return Semantics(
      container: true,
      label: semanticsLabel,
      child: Container(
        width: double.infinity,
        padding: EdgeInsetsDirectional.fromSTEB(AppSpace.lg.w, 20.h, AppSpace.lg.w, AppSpace.lg.h),
        decoration: BoxDecoration(
          borderRadius: AppRadius.lg.radius,
          border: paint == null ? Border.all(color: AppRole.border) : null,
          gradient: paint?.gradient ??
              LinearGradient(
                begin: Alignment.topCenter,
                end: const Alignment(0, 0.4),
                colors: [AppRole.accentSoft, AppRole.surface],
              ),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Stack(
              alignment: Alignment.topCenter,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    start,
                    AnimatedSwitcher(
                      duration: MediaQuery.disableAnimationsOf(context) ? Duration.zero : const Duration(milliseconds: 200),
                      child: end,
                    ),
                  ],
                ),
                Positioned(top: ((_photo - _mark) / 2).h, child: markCircle),
              ],
            ),
            if (_hasEnd && (chipLabel != null || sinceLabel != null)) ...[
              SizedBox(height: AppSpace.md.h),
              Wrap(
                alignment: WrapAlignment.center,
                crossAxisAlignment: WrapCrossAlignment.center,
                spacing: AppSpace.sm.w,
                children: [
                  if (chipLabel != null) AppChip(label: chipLabel!, tone: AppChipTone.accent),
                  if (sinceLabel != null) Text(sinceLabel!, style: AppText.caption(context).colorExt(softInk)),
                ],
              ),
            ],
            if (_hasEnd && footer != null) ...[SizedBox(height: AppSpace.md.h), footer!],
          ],
        ),
      ),
    );
  }
}

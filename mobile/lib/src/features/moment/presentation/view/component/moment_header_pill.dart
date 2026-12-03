import 'package:general/src/core/index.dart';

/// The ink a moments header writes in: the theme header's own ink (named theme) or the panel's header ink, the same one AppBarWidget uses for its back arrow and title.
Color momentHeaderInk() =>
    PageHeaderPaint.of(
      ColorManager.palette.isDark ? Brightness.dark : Brightness.light,
    )?.ink ??
    AppRole.onBar;

/// A pill action inside a moments header (Send, Post): drawn in the header's ink, never a colour of its own, so it reads under every theme.
class MomentHeaderPill extends StatelessWidget {
  const MomentHeaderPill({
    super.key,
    required this.label,
    required this.onTap,
    this.enabled = true,
    this.dim = false,
  });

  final String label;
  final VoidCallback? onTap;
  final bool enabled;

  /// Looks idle (half ink) while still tappable, for a form that is not ready yet.
  final bool dim;

  @override
  Widget build(BuildContext context) {
    final ink = momentHeaderInk();
    return Opacity(
      opacity: enabled && !dim ? 1 : 0.5,
      child: Material(
        color: ink.withValues(alpha: 0.2),
        shape: const StadiumBorder(),
        child: InkWell(
          customBorder: const StadiumBorder(),
          onTap: enabled ? onTap : null,
          child: Padding(
            padding: EdgeInsetsDirectional.symmetric(
              horizontal: AppSpace.lg.w,
              vertical: AppSpace.xs.h,
            ),
            child: TextWidget(
              label,
              style: AppText.body(context).colorExt(ink),
            ),
          ),
        ),
      ),
    );
  }
}

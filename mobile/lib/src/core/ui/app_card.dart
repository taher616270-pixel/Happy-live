import 'package:general/src/core/index.dart';

/// The one card surface of the app: the palette card colour, a hairline border and the card radius.
class AppCard extends StatelessWidget {
  const AppCard({
    super.key,
    required this.child,
    this.padding,
    this.onTap,
    this.margin,
  });

  final Widget child;
  final EdgeInsetsGeometry? padding;
  final EdgeInsetsGeometry? margin;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    Widget body = Container(
      width: double.infinity,
      margin: margin,
      clipBehavior: Clip.antiAlias,
      padding: padding,
      decoration: ColorManager.cardDecoration(
        borderRadius: BorderRadius.circular(AppRadius.lg.r),
        border: Border.all(color: AppRole.border),
      ),
      child: child,
    );
    if (onTap != null) {
      body = GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: onTap,
        child: body,
      );
    }
    return body;
  }
}

/// A hairline divider in the kit border colour.
class AppDivider extends StatelessWidget {
  const AppDivider({super.key, this.indent = 0, this.color, this.thickness = 1});

  /// Inset from the start edge, so a divider can start under the row text.
  final double indent;

  /// Overrides the kit border colour (screens that paint their own backdrop).
  final Color? color;
  final double thickness;

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsetsDirectional.only(start: indent.w),
        child: Divider(height: 1, thickness: thickness, color: color ?? AppRole.border),
      );
}

/// A titled group: an optional small heading over a card of rows with dividers between them.
class AppSection extends StatelessWidget {
  const AppSection({super.key, this.title, required this.children});

  final String? title;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (title != null)
          Padding(
            padding: EdgeInsetsDirectional.only(
              start: AppSpace.lg.w,
              bottom: AppSpace.sm.h,
            ),
            child: Text(
              title!,
              style: context.bodyMedium
                  .size(13)
                  .w500
                  .colorExt(AppRole.textSecondary),
            ),
          ),
        AppCard(
          child: Column(
            children: [
              for (var i = 0; i < children.length; i++) ...[
                if (i > 0) const AppDivider(),
                children[i],
              ],
            ],
          ),
        ),
      ],
    );
  }
}

import 'package:general/src/core/index.dart';

/// An owned or sold item in a grid (a bag item, a store item): the card of the one design. A [image] box (100 x 110) with the [title] under it and a small
/// [subtitle] (how long it lasts), a [preview] icon in the top corner (tap: [onPreview]), the focus-ring border while [selected], an optional [mark] in
/// the opposite corner ("In use") and, while [loadingProgress] is not null, a dark cover with a progress line (the item's file is being fetched).
/// Draws what it is told and knows no item type, no bloc and no screen: the screen decides what [onTap] does.
class AppItemTile extends StatelessWidget {
  const AppItemTile({
    super.key,
    required this.image,
    required this.title,
    required this.onTap,
    this.subtitle,
    this.selected = false,
    this.mark,
    this.preview,
    this.onPreview,
    this.loadingProgress,
    this.imageBackdrop = false,
  });

  /// The picture, drawn in a 100 x 110 box (fit it with `BoxFit.contain`).
  final Widget image;

  /// Draws the sunken field colour behind the picture, so a pale one still reads on the light card.
  final bool imageBackdrop;
  final String title;
  final String? subtitle;
  final VoidCallback? onTap;
  final bool selected;

  /// A short mark in the start corner ("In use"); null draws none.
  final String? mark;

  /// The icon of the preview button (the end corner); null draws no button but keeps its space, so tiles in a row line up.
  final Widget? preview;
  final VoidCallback? onPreview;

  /// 0 to 1 while the item is being fetched; null when it is not.
  final double? loadingProgress;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Container(
        margin: context.paddingAll(5),
        decoration: BoxDecoration(
          borderRadius: 15.radius,
          border: selected ? Border.all(color: AppRole.focusRing, width: 2) : null,
          color: ColorManager.surfaceCardColor,
        ),
        child: Stack(
          children: [
            Column(
              mainAxisAlignment: MainAxisAlignment.start,
              children: [
                Align(
                  alignment: AlignmentDirectional.topEnd,
                  child: preview == null ? const SizedBox(height: kMinInteractiveDimension) : IconButton(onPressed: onPreview, icon: preview!),
                ),
                SizedBox(width: 100.w, height: 110.h, child: imageBackdrop ? ClipRRect(borderRadius: 15.radius, child: ColoredBox(color: AppRole.surfaceSunken, child: image)) : image),
                Padding(
                  padding: context.paddingSymmetric(horizontal: 6),
                  child: Text(
                    title,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    textAlign: TextAlign.center,
                    style: context.bodyMedium.size(14).w600.colorExt(ColorManager.textPrimary),
                  ),
                ),
                Flexible(
                  child: Padding(
                    padding: context.paddingAll(3),
                    child: TextWidget(
                      subtitle ?? '',
                      isTranslate: false,
                      maxLines: 2,
                      textAlign: TextAlign.center,
                      style: context.bodyMedium.size(12).w600.colorExt(ColorManager.secondaryText),
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ),
                20.wBox,
              ],
            ),
            if (mark != null) PositionedDirectional(top: AppSpace.sm.h, start: AppSpace.sm.w, child: AppMiniLabel(label: mark!, tone: AppMiniLabelTone.success)),
            if (loadingProgress != null)
              Stack(
                children: [
                  Container(decoration: BoxDecoration(color: AppRole.shadow(0.45), borderRadius: 15.radius)),
                  Positioned.fill(
                    child: Center(
                      child: Padding(
                        padding: EdgeInsets.symmetric(horizontal: AppSpace.xl.w),
                        child: AppProgress.linear(value: loadingProgress!, color: AppRole.onDark),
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

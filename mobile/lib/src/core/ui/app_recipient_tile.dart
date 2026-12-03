import 'package:general/src/core/index.dart';

/// The result of looking up a recipient by number: a 48 picture (a person is a circle, an agency a square), the name, a line under it (the UID or ID), a
/// type chip, and, when [selected] is given, a radio mark so two results of the same number can be told apart. The chosen one gets a 2 px accent edge.
/// [AppUserRow] cannot carry this (its picture is always a circle and it has no edge) and [AppRadioRow] has no picture.
class AppRecipientTile extends StatelessWidget {
  const AppRecipientTile({
    super.key,
    required this.name,
    required this.line,
    this.image = '',
    this.person = true,
    this.chip,
    this.selected,
    this.onTap,
  });

  final String name;

  /// "UID: 123" or "ID: 45"; drawn left to right.
  final String line;
  final String image;
  final bool person;
  final Widget? chip;

  /// Null: a single result, no radio. True / false: one of several.
  final bool? selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final bool on = selected == true;
    final radius = BorderRadius.circular(AppRadius.lg.r);
    return Semantics(
      inMutuallyExclusiveGroup: selected != null,
      checked: selected,
      child: Material(
        color: AppRole.surface,
        shape: RoundedRectangleBorder(borderRadius: radius, side: BorderSide(color: on ? AppRole.accentEdge : AppRole.border, width: on ? 2 : 1)),
        child: InkWell(
          onTap: onTap,
          borderRadius: radius,
          child: Padding(
            padding: EdgeInsets.all(AppSpace.md.r),
            child: Row(
              children: [
                person
                    ? UserImage(imageSize: 48.w, image: image, displayName: name, boxFit: BoxFit.cover)
                    : EntityImage(image: image, size: 48.w, name: name, boxFit: BoxFit.cover),
                AppSpace.md.wBox,
                Expanded(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(name, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.size(15).w700.colorExt(AppRole.textPrimary)),
                      Text(line, textDirection: TextDirection.ltr, maxLines: 1, overflow: TextOverflow.ellipsis, style: AppText.preview(context)),
                      if (chip != null) ...[AppSpace.xs.hBox, Align(alignment: AlignmentDirectional.centerStart, child: chip!)],
                    ],
                  ),
                ),
                if (selected != null) ...[
                  AppSpace.sm.wBox,
                  Icon(on ? Icons.radio_button_checked_rounded : Icons.radio_button_unchecked_rounded, size: AppSize.icon.w, color: on ? AppRole.accentEdge : AppRole.borderStrong),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

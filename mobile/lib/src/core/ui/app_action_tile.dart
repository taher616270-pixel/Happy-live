import 'package:general/src/core/index.dart';

/// A big action button of a home screen (transfer, withdraw): an icon in a soft accent square and a bold label, on the card surface with a hairline.
/// Two sit side by side, so it is as wide as the space it is given. A null [onTap] fades it (a frozen account).
class AppActionTile extends StatelessWidget {
  const AppActionTile({super.key, required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final radius = BorderRadius.circular(20.r);
    return Opacity(
      opacity: onTap == null ? 0.5 : 1,
      child: Semantics(
        button: true,
        enabled: onTap != null,
        child: Material(
          color: AppRole.surface,
          shape: RoundedRectangleBorder(borderRadius: radius, side: BorderSide(color: AppRole.border)),
          child: InkWell(
            onTap: onTap,
            borderRadius: radius,
            child: Container(
              constraints: BoxConstraints(minHeight: 68.h),
              padding: EdgeInsetsDirectional.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.sm.h),
              child: Row(
                children: [
                  Container(
                    width: 44.w,
                    height: 44.w,
                    decoration: BoxDecoration(color: AppRole.accentSoft, borderRadius: BorderRadius.circular(AppRadius.md.r)),
                    child: Icon(icon, size: AppSize.icon.w, color: AppRole.actionInk),
                  ),
                  AppSpace.md.wBox,
                  Expanded(
                    child: FittedBox(
                      fit: BoxFit.scaleDown,
                      alignment: AlignmentDirectional.centerStart,
                      child: Text(label, maxLines: 1, softWrap: false, style: context.bodyMedium.size(17).w800.colorExt(AppRole.textPrimary)),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

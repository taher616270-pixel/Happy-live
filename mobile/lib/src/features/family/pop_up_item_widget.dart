import 'package:general/src/core/index.dart';

PopupMenuItem popUpItemWidget({
  required String title,
  bool showNotificationNum = false,
  IconData? icon, // Make the icon nullable
  VoidCallback? onTap,
  BuildContext? context,
  String? numOfRequests,
}) {
  return PopupMenuItem(
    onTap: onTap,
    child: Row(
      children: [
        if (icon != null)
          Stack(
            clipBehavior: Clip.none,
            children: [
              Icon(
                icon,
                size: 20.w,
                color: AppRole.textPrimary,
              ),
              if (showNotificationNum && numOfRequests != 0.toString())
                PositionedDirectional(
                  top: -8,
                  end: -3,
                  child: Container(
                    margin: context?.paddingOnly(bottom: AppSpace.sm, start: AppSpace.sm),
                    padding: context?.paddingAll(AppSpace.xs),
                    decoration: BoxDecoration(
                      color: AppRole.dangerFill,
                      shape: BoxShape.circle,
                    ),
                    child: Center(
                      child: TextWidget(
                        numOfRequests ?? "",
                        style: AppText.micro(context!, color: AppRole.onDark),
                      ),
                    ),
                  ),
                )
            ],
          ),
        if (icon != null) AppSpace.xs.wBox, // Add spacing only if the icon exists
        Text(
          title,
          style: context!.bodyMedium.colorExt(ColorManager.textPrimary),
        ),
      ],
    ),
  );
}

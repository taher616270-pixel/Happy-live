import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';

/// One person in the list the bag sends an item to: picture, name and ID, and what ends the row (the send button).
class BagUserRow extends StatelessWidget {
  const BagUserRow({
    required this.user,
    this.endIcon,
    super.key,
    this.select,
    this.margin,
  });

  final UserEntity user;
  final Widget? endIcon;
  final VoidCallback? select;
  final EdgeInsetsGeometry? margin;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: margin ?? context.paddingSymmetric(vertical: AppSpace.xs, horizontal: AppSpace.sm),
      padding: context.paddingAll(AppSpace.xs),
      child: InkWell(
        onTap: select,
        child: Row(
          children: [
            UserImage(
              borderRadius: AppRadius.full.radius,
              imageSize: 60.h,
              image: user.profile?.image ?? '',
              displayName: '${user.name}',
            ),
            AppSpace.sm.wBox,
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                ConstrainedBox(
                  constraints: BoxConstraints(maxWidth: 170.w, minWidth: 1.w),
                  child: Text(
                    '${user.name}',
                    overflow: TextOverflow.ellipsis,
                    style: AppText.title(context, color: ColorManager.textPrimary),
                  ),
                ),
                AppSpace.xs.hBox,
                PublicIdView(
                  value: user.shownId,
                  extras: user.extras,
                  copyable: true,
                  textStyle: AppText.micro(context, color: ColorManager.secondaryText),
                  plainColor: ColorManager.secondaryText,
                  mainAxisAlignment: MainAxisAlignment.start,
                ),
              ],
            ),
            const Spacer(),
            endIcon ?? const SizedBox(),
          ],
        ),
      ),
    );
  }
}

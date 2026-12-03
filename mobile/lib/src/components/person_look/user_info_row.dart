import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';


class UserInfoRow extends StatelessWidget {
  final UserEntity user;
  final Widget? endIcon;
  final bool? shimmerName;
  final VoidCallback? select;
  final EdgeInsetsGeometry? margin;
  final EdgeInsetsGeometry? padding;

  const UserInfoRow({
    required this.user,
    this.endIcon,
    super.key,
    this.shimmerName,
    this.margin,
    this.padding,
    this.select,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: margin ?? context.paddingSymmetric(vertical: 5, horizontal: 10),
      padding: padding ?? context.paddingAll(5),
      decoration: BoxDecoration(
        borderRadius: 8.radius,
      ),
      child: InkWell(
        onTap: select ??
            (Methods.canOpenUserProfile
                ? () {
                    Methods().userProfileNavigator(
                      context: context,
                      //isPushAndRemoveUntil: true,
                      userId: '${user.id}',
                    );
                  }
                : null),
        child: Column(
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.center,
              mainAxisAlignment: MainAxisAlignment.start,
              children: [
                UserImage(
                  borderRadius: 50.radius,
                  imageSize: 60.h,
                  image: user.profile?.image ?? '',
                  displayName: '${user.name}',
                ),
                10.wBox,
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    ConstrainedBox(
                      constraints: BoxConstraints(
                        maxWidth: 170.w,
                        minWidth: 1.w,
                      ),
                      child: Text(
                        '${user.name}',
                        overflow: TextOverflow.ellipsis,
                        style: context.bodyMedium.w600
                            .size(14)
                            .colorExt(ColorManager.textPrimary),
                      ),
                    ),
                    5.hBox,
                    IdentityRow(
                      dense: true,
                      copyable: true,
                      alignment: WrapAlignment.start,
                      subject: IdentitySubject(userId: '${user.id}', publicId: user.shownId, extras: user.extras),
                    ),
                  ],
                ),
                const Spacer(),
                endIcon ?? const SizedBox()
              ],
            ),
            // 5.hBox,
            // const Padding(
            //   padding: EdgeInsets.symmetric(horizontal: 10.0),
            //   child: Divider(
            //     thickness: 0.7,
            //     color: ColorManager.grey,
            //   ),
            // )
          ],
        ),
      ),
    );
  }
}

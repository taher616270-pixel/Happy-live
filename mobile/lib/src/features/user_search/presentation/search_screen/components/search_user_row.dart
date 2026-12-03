import '../../../../../core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';

class SearchUserRow extends StatelessWidget {
  final UserEntity user;
  final Widget? endIcon;
  final void Function()? onTap;
  const SearchUserRow({
    required this.user,
    this.endIcon,
    this.onTap,
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    final image = EndPoints.getImage(user.profile?.image ?? '');
    return AppUserRow(
      name: user.name ?? '',
      image: image,
      onImageTap: user.profile?.image?.isNotEmpty == true
          ? () => AppImageViewer.show(context, url: image)
          : null,
      nameWidget: GradientNameText(
        width: 170.w,
        color: AppRole.textPrimary,
        shimmer: false,
        text: user.name ?? '',
        textStyle: context.bodyLarge.copyWith(
          fontSize: 14.sp,
          fontWeight: FontWeight.w600,
        ),
      ),
      id: PublicIdView(
        animate: false,
        value: user.shownId,
        extras: user.extras,
        copyable: true,
        textStyle: context.bodyMedium
            .size(11)
            .w500
            .colorExt(AppRole.textSecondary),
        plainColor: AppRole.textSecondary,
        mainAxisAlignment: MainAxisAlignment.start,
      ),
      trailing: endIcon,
      onTap: onTap ??
          (Methods.canOpenUserProfile
              ? () => Methods().userProfileNavigator(
                    context: context,
                    userId: '${user.id}',
                  )
              : null),
    );
  }
}

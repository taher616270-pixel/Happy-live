part of '../family_requests_page.dart';

class _UserInfoRowBody extends StatelessWidget {
  final UserEntity userEntity;
  final Widget? endIcon;

  const _UserInfoRowBody({
    required this.userEntity,
    this.endIcon,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () {
        Methods().userProfileNavigator(
            context: context,
            userId: userEntity.id.toString(),
            user_: userEntity);
      },
      child: Container(
        padding: context.paddingSymmetric(horizontal: AppSpace.sm, vertical: AppSpace.sm),
        margin: context.paddingAll(AppSpace.xs),
        decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(AppRadius.sm.r),
            border:
            Border.all(width: 1, color: ColorManager.cardBorderColor)),
        child: Padding(
          padding: context.paddingSymmetric(horizontal: AppSpace.xs),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.center,
            mainAxisAlignment: MainAxisAlignment.start,
            children: [
              UserImage(
                image: userEntity.profile!.image!,
                displayName: userEntity.name ?? '',
                boxFit: BoxFit.cover,
                imageSize: 45.w,
              ),
              AppSpace.sm.wBox,
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  TextWidget(
                    userEntity.name ?? "",
                    style: context.bodyLarge.w700
                        .colorExt(ColorManager.textPrimary.withValues(alpha: (0.7 ))),
                  ),
                  DecoratedIdView(animate: false, value: userEntity.shownId, color: userEntity.imageColorEntity?.color, animation: userEntity.imageColorEntity?.animation, copyable: true != false, textStyle: AppText.micro(context, color: ColorManager.secondaryText).copyWith(height: 0.1)),
                ],
              ),
              const Spacer(),
              endIcon ?? const SizedBox(),
            ],
          ),
        ),
      ),
    );
  }
}

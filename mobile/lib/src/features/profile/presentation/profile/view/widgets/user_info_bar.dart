part of 'package:general/src/features/profile/presentation/profile/view/profile_screen.dart';

class UserInfoRow extends StatelessWidget {
  final UserEntity user_;

  const UserInfoRow({required this.user_, super.key});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap:
          () => Methods().userProfileNavigator(
            context: context,
            user_: user_,
            userId:
                user_.id.toString() == MyDataModel.getInstance().id.toString()
                    ? null
                    : user_.id.toString(),
          ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          ProfileUserImage(
            key: const ValueKey("profile_image_default_theme"),
            user: user_,
          ),
          10.wBox,
          Expanded(child: _UserDetails(user: user_)),
        ],
      ),
    );
  }
}

class ProfileUserImage extends StatelessWidget {
  final UserEntity user;

  const ProfileUserImage({super.key, required this.user});

  @override
  Widget build(BuildContext context) {
    return UserImage(
      imageSize: 75.w,
      borderRadius: 60.radius,
      boxFit: BoxFit.cover,
      displayName: user.name ?? '',
      overlay: ProfileAvatarOverlay.of(user.extras)?.url,
      overlayType: ProfileAvatarOverlay.of(user.extras)?.type,
      overlaySize: ProfileAvatarOverlayMetrics.overlayFor(75.w),
      image: EndPoints.getImage(user.profile?.image ?? ''),
    );
  }
}

class _UserDetails extends StatelessWidget {
  final UserEntity user;
  const _UserDetails({required this.user});

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        15.hBox,
        _UserNameRow(
          key: const ValueKey("user_name_default_theme"),
          user: user,
        ),
        // Limited data: the flag and the ID, then the level plates large (no age, no VIP mark, no medals), then the badges (two lines, then
        // scroll), then the status.
        _UserIdentityRow(key: const ValueKey("id_default_theme"), user: user),
        _UserLevelsRow(key: const ValueKey("levels_default_theme"), user: user),
        IdentityTags(
          key: const ValueKey("badges_default_theme"),
          subject: profileIdentitySubject(user),
          topGap: AppSpace.sm.h,
        ),
        _UserBioRow(user: user),
      ],
    );
  }
}

class _UserNameRow extends StatelessWidget {
  final UserEntity user;
  const _UserNameRow({super.key, required this.user});

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.start,
      children: [
        (() {
          final shimmers = ProfileNameLook.of(user.extras).shimmers;
          final tint =
              ProfileNameLook.of(user.extras).nameTint ??
              ColorManager.textPrimary;

          return FittedBox(
            child: GradientNameText(
              width: 150.w,
              shimmer: shimmers,
              text: '${user.name}',
              color: tint,
              mainAxisAlignment: MainAxisAlignment.start,
              textAlign: TextAlign.center,
              textStyle: context.bodyMedium.w600.size(15).colorExt(tint),
            ),
          );
        }()),
        const Spacer(),
        // The header actions (the bell) sit in this corner; editing is inside the profile page.
        const MenuActionsSlot(),
      ],
    );
  }
}

class _UserIdentityRow extends StatelessWidget {
  final UserEntity user;

  const _UserIdentityRow({super.key, required this.user});

  @override
  Widget build(BuildContext context) {
    return IdentityRow(
      subject: profileIdentitySubject(user),
      dense: true,
      marks: false,
      showAge: false,
      alignment: WrapAlignment.start,
    );
  }
}

/// The level plates alone, large: the marks row without the lead mark (the VIP shows on the avatar frame).
class _UserLevelsRow extends StatelessWidget {
  final UserEntity user;

  const _UserLevelsRow({super.key, required this.user});

  @override
  Widget build(BuildContext context) {
    return IdentityRow(
      subject: profileIdentitySubject(user),
      dense: true,
      chips: false,
      leadMarks: false,
      markHeight: IdentityTokens.meMark,
      markMinHeight: IdentityTokens.meMarkMin,
      wrapMarks: true,
      markRunGap: IdentityTokens.meMarkRunGap,
      topGap: AppSpace.sm.h,
      alignment: WrapAlignment.start,
    );
  }
}

class _UserBioRow extends StatelessWidget {
  final UserEntity user;
  const _UserBioRow({required this.user});

  @override
  Widget build(BuildContext context) {
    return Row(
      children: [
        Icon(Icons.edit, size: 10, color: AppRole.textSecondary),
        3.wBox,
        ConstrainedBox(
          constraints: BoxConstraints(minWidth: 50.w, maxWidth: 160.w),
          child: TextWidget(
            user.bio?.isEmpty == true
                ? ProfileStrings.bio.tr()
                : (user.bio ?? ""),
            overflow: TextOverflow.ellipsis,
            style: context.bodyMedium
                .size(10)
                .bold
                .colorExt(ColorManager.secondaryText),
          ),
        ),
      ],
    );
  }
}

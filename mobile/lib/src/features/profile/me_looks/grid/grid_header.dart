import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/core/base/profile_header_action.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/components/person_look/plate_image.dart';
import 'package:general/src/components/person_look/name_plate.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_metrics.dart';
import 'package:general/src/features/profile/presentation/common/profile_identity_subject.dart';

class GridProfileHeader extends StatelessWidget {
  final MyDataEntity data;

  const GridProfileHeader({super.key, required this.data});

  /// Quick-edit the username: opens the same bottom sheet the full edit screen
  /// uses, through the `user.edit` place.
  void _editName(BuildContext context) {
    PlaceActions.fire('user.edit', {
      'op': 'sheet',
      'context': context,
      'content': '${data.name}',
      'isUsername': true,
    });
  }

  /// Quick-edit the status/bio: reuses the same bottom sheet (isUsername: false).
  void _editBio(BuildContext context) {
    PlaceActions.fire('user.edit', {
      'op': 'sheet',
      'context': context,
      'content': '${data.bio}',
      'isUsername': false,
    });
  }

  /// Quick-edit the profile photo: reuses the bloc's pick → crop → save flow.
  void _editPhoto(BuildContext context) {
    PlaceActions.fire('user.edit', {'op': 'photo'});
  }

  @override
  Widget build(BuildContext context) {
    final user = MyDataModel.getInstance().convertMyDataEntityToUserEntity(
      data,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.center,
      children: [
        16.hBox,
        Padding(
          padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              // Avatar with a photo quick-edit badge.
              SizedBox(
                height: (user.extras.text('frame') != null && user.extras.text('frame') != '') ? 130.w : 80.w,
                child: Stack(
                  clipBehavior: Clip.none,
                  alignment: Alignment.center,
                  children: [
                    InkWell(
                      onTap:
                          () => Methods().userProfileNavigator(
                            context: context,
                            user_: user,
                            userId:
                                user.id.toString() ==
                                        MyDataModel.getInstance().id.toString()
                                    ? null
                                    : user.id.toString(),
                          ),
                      child: UserImage(
                        image: user.profile?.image ?? '',
                        displayName: user.name,
                        imageSize: 80.w,
                        borderRadius: 40.radius,
                        overlay: user.extras.text('frame') ?? '',
                        overlayType: user.extras.text('frame_type') ?? '',
                        overlaySize:
                            (user.extras.text('frame') != null && user.extras.text('frame') != '')
                                ? 130.w
                                : 80.w,
                        boxFit: BoxFit.fill,
                      ),
                    ),
                    Positioned(
                      right: 0,
                      bottom: 0,
                      child: _QuickEditBadge(onTap: () => _editPhoto(context)),
                    ),
                  ],
                ),
              ),
              8.hBox,
              Column(
                children: [
                  // Name + Level badge + name quick-edit.
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Flexible(
                        child: Text(
                          user.name ?? '',
                          style: TextStyle(
                            color: ColorManager.textPrimary,
                            fontSize: 20.sp,
                            fontWeight: FontWeight.w700,
                          ),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                      const ProfileHeaderActions(),
                      // at least 8dp between the arrow and the name-edit pencil
                      8.wBox,
                      if ((UserTiers.of(user.extras).senderPlate ?? '').isNotEmpty)
                        PlateImage(
                          boxFit: BoxFit.contain,
                          image: UserTiers.of(user.extras).senderPlate ?? "",
                        ),
                      4.wBox,
                      _QuickEditPencil(onTap: () => _editName(context)),
                    ],
                  ),
                  4.hBox,
                  // VIP + ID row
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      if (UserLook.of(user.extras).exists && UserLook.of(user.extras).grade != 0) ...[
                        NamePlate(
                          image: UserLook.of(user.extras).emblem,
                          width: 35.w,
                          boxFit: BoxFit.contain,
                        ),
                        6.wBox,
                      ],
                      DecoratedIdView(
                        value: user.shownId,
                        color: user.imageColorEntity?.color,
                        animation: user.imageColorEntity?.animation,
                        plainColor: AppRole.textSecondary,
                        mainAxisAlignment: MainAxisAlignment.start,
                        textStyle: TextStyle(
                          color: ColorManager.secondaryText,
                          fontSize: 13.sp,
                        ),
                      ),
                    ],
                  ),
                  8.hBox,
                  // Status / bio + bio quick-edit.
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Flexible(
                        child: Text(
                          (data.bio ?? '').isNotEmpty
                              ? data.bio!
                              : StringManager.status.tr(),
                          textAlign: TextAlign.center,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            color: ColorManager.secondaryText,
                            fontSize: 13.sp,
                          ),
                        ),
                      ),
                      4.wBox,
                      _QuickEditPencil(onTap: () => _editBio(context)),
                    ],
                  ),
                  // the badges the user switched on, under the status (two lines, then scroll)
                  IdentityTags(subject: profileIdentitySubject(user), topGap: AppSpace.sm.h, alignment: WrapAlignment.center),
                ],
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Small circular pencil used for inline name/bio quick-edit.
class _QuickEditPencil extends StatelessWidget {
  final VoidCallback onTap;

  const _QuickEditPencil({required this.onTap});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(MeRadius.twenty.r),
      child: Padding(
        padding: EdgeInsets.all(MeSpace.two.r),
        child: Icon(Icons.edit, size: 16.sp, color: AppRole.textSecondary),
      ),
    );
  }
}

/// Camera badge anchored on the avatar for photo quick-edit.
class _QuickEditBadge extends StatelessWidget {
  final VoidCallback onTap;

  const _QuickEditBadge({required this.onTap});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(MeRadius.twenty.r),
      child: Container(
        padding: EdgeInsets.all(MeSpace.five.r),
        decoration: BoxDecoration(
          color: AppRole.accent,
          shape: BoxShape.circle,
          border: Border.all(color: AppRole.surface, width: 1.5),
        ),
        child: Icon(
          Icons.photo_camera_outlined,
          size: 14.sp,
          color: AppRole.onAccent,
        ),
      ),
    );
  }
}

/// Stats row: متابعين | المتابعون | الأصدقاء | مشاهدات
class GridStatsRow extends StatelessWidget {
  final MyDataEntity data;

  const GridStatsRow({super.key, required this.data});

  @override
  Widget build(BuildContext context) {
    final user = MyDataModel.getInstance().convertMyDataEntityToUserEntity(
      data,
    );

    return Container(
      margin: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      padding: EdgeInsets.symmetric(vertical: AppSpace.md.h),
      decoration: BoxDecoration(
        gradient: ColorManager.bodyBackgroundGradient,
        borderRadius: BorderRadius.circular(AppRadius.md.r),
      ),
      // Order (RTL reading): متابعين | المتابعون | الأصدقاء | مشاهدات
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceAround,
        children: [
          if (PlaceActions.available('social.relations'))
          _StatItem(
            count: '${user.extras.integer('number_of_fans') ?? 0}',
            label: MeStrings.followers.tr(),
            onTap: () {
              PlaceActions.fire('social.relations', {'op': 'open', 'context': context, 'tab': 'followers'});
            },
          ),
          if (PlaceActions.available('social.relations'))
          _StatItem(
            count: '${user.extras.integer('number_of_followings') ?? 0}',
            label: MeStrings.following.tr(),
            onTap: () {
              PlaceActions.fire('social.relations', {'op': 'open', 'context': context, 'tab': 'following'});
            },
          ),
          if (PlaceActions.available('social.relations'))
          _StatItem(
            count: '${user.extras.integer('number_of_friends') ?? 0}',
            label: MeStrings.friends.tr(),
            onTap: () {
              PlaceActions.fire('social.relations', {'op': 'open', 'context': context, 'tab': 'friends'});
            },
          ),
          // Total views = reels + moments + profile views (backend total_views).
          // Read straight from MyDataEntity; falls back to 0 when absent/null.
          // Display-only: there is no dedicated views screen.
          _StatItem(
            count: '${data.extras.integer('total_views') ?? 0}',
            label: StringManager.views.tr(),
            onTap: () {},
          ),
        ],
      ),
    );
  }
}

class _StatItem extends StatelessWidget {
  final String count;
  final String label;
  final VoidCallback onTap;

  const _StatItem({
    required this.count,
    required this.label,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Column(
        children: [
          Text(
            count,
            style: TextStyle(
              color: ColorManager.textPrimary,
              fontSize: 18.sp,
              fontWeight: FontWeight.w700,
            ),
          ),
          4.hBox,
          Text(
            label,
            style: TextStyle(color: ColorManager.secondaryText, fontSize: 12.sp),
          ),
        ],
      ),
    );
  }
}

import 'package:general/src/features/profile/presentation/common/profile_identity_subject.dart';
import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/features/profile/me_looks/me_colors.dart';
import 'package:general/src/core/base/profile_header_action.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/components/person_look/plate_image.dart';
import 'package:general/src/components/person_look/name_plate.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_metrics.dart';

/// Chips (NEXO light profile) header: avatar LEFT, name/ID/flag/edit to its
/// side, per the design brief's light-lavender profile card. Bloc wiring
/// (quick-edit name/bio/photo via the `user.edit` place) is copied unchanged
/// from [GridProfileHeader] — only the layout (avatar+details as a ROW
/// instead of a centered COLUMN) and colors (the chips look's) differ.
class ChipsProfileHeader extends StatelessWidget {
  final MyDataEntity data;

  const ChipsProfileHeader({super.key, required this.data});

  void _editName(BuildContext context) {
    PlaceActions.fire('user.edit', {
      'op': 'sheet',
      'context': context,
      'content': '${data.name}',
      'isUsername': true,
    });
  }

  void _editPhoto(BuildContext context) {
    PlaceActions.fire('user.edit', {'op': 'photo'});
  }

  @override
  Widget build(BuildContext context) {
    final user = MyDataModel.getInstance().convertMyDataEntityToUserEntity(data);

    return Container(
      margin: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.lg.h, AppSpace.lg.w, MeSpace.none),
      padding: EdgeInsets.all(AppSpace.lg.r),
      decoration: BoxDecoration(
        color: ColorManager.surfaceCardColor,
        borderRadius: BorderRadius.circular(MeRadius.twenty.r),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            height: (user.extras.text('frame') != null && user.extras.text('frame') != '') ? 100.w : 64.w,
            width: (user.extras.text('frame') != null && user.extras.text('frame') != '') ? 100.w : 64.w,
            child: Stack(
              clipBehavior: Clip.none,
              alignment: Alignment.center,
              children: [
                InkWell(
                  onTap: () => Methods().userProfileNavigator(
                    context: context,
                    user_: user,
                    userId: user.id.toString() ==
                            MyDataModel.getInstance().id.toString()
                        ? null
                        : user.id.toString(),
                  ),
                  child: UserImage(
                    image: user.profile?.image ?? '',
                    displayName: user.name,
                    imageSize: 64.w,
                    borderRadius: 32.radius,
                    overlay: user.extras.text('frame') ?? '',
                    overlayType: user.extras.text('frame_type') ?? '',
                    overlaySize:
                        (user.extras.text('frame') != null && user.extras.text('frame') != '') ? 100.w : 64.w,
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
          12.wBox,
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Flexible(
                      child: Text(
                        user.name ?? '',
                        style: TextStyle(
                          color: ColorManager.textPrimary,
                          fontSize: 18.sp,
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
                    InkWell(
                      onTap: () => _editName(context),
                      borderRadius: BorderRadius.circular(MeRadius.twenty.r),
                      child: Padding(
                        padding: EdgeInsets.all(MeSpace.two.r),
                        child: Icon(
                          Icons.edit,
                          size: 14.sp,
                          color: ColorManager.secondaryText,
                        ),
                      ),
                    ),
                  ],
                ),
                6.hBox,
                Row(
                  children: [
                    PlaceView('user.flag', args: {
                      'user': user,
                      'height': 14.0,
                      'width': 20.0,
                      'cover': true,
                      'gap': 6.w,
                    }),
                    if (UserLook.of(user.extras).exists && UserLook.of(user.extras).grade != 0) ...[
                      NamePlate(
                        image: UserLook.of(user.extras).emblem,
                        width: 30.w,
                        boxFit: BoxFit.contain,
                      ),
                      6.wBox,
                    ],
                    Flexible(
                      child: DecoratedIdView(
                        value: user.shownId,
                        color: user.imageColorEntity?.color,
                        animation: user.imageColorEntity?.animation,
                        plainColor: ColorManager.secondaryText,
                        mainAxisAlignment: MainAxisAlignment.start,
                        textStyle: TextStyle(
                          color: ColorManager.secondaryText,
                          fontSize: 12.sp,
                        ),
                      ),
                    ),
                  ],
                ),
                // the badges the user switched on, under the name (two lines, then scroll)
                IdentityTags(subject: profileIdentitySubject(user), topGap: AppSpace.sm.h),
              ],
            ),
          ),
          InkWell(
            onTap: () => PlaceActions.fire('user.edit', {'op': 'page', 'context': context}),
            borderRadius: BorderRadius.circular(MeRadius.twenty.r),
            child: Padding(
              padding: EdgeInsets.all(AppSpace.xs.r),
              child: Icon(
                Icons.edit_note,
                color: ColorManager.secondaryText,
                size: 22.sp,
              ),
            ),
          ),
        ],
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
        padding: EdgeInsets.all(AppSpace.xs.r),
        decoration: BoxDecoration(
          gradient: LinearGradient(colors: MeColors.ctaRamp()),
          shape: BoxShape.circle,
          border: Border.all(color: AppRole.surface, width: 1.5),
        ),
        child: Icon(
          Icons.photo_camera_outlined,
          size: 12.sp,
          color: AppRole.onAccent,
        ),
      ),
    );
  }
}

/// Stats row: Visitors | Following | Followers, per the design brief.
class ChipsStatsRow extends StatelessWidget {
  final MyDataEntity data;

  const ChipsStatsRow({super.key, required this.data});

  @override
  Widget build(BuildContext context) {
    final user = MyDataModel.getInstance().convertMyDataEntityToUserEntity(data);
    // all three counters are the social feature's: without it no empty card is drawn
    if (!PlaceActions.available('social.relations')) return const SizedBox.shrink();

    return Container(
      margin: EdgeInsets.symmetric(horizontal: AppSpace.lg.w),
      padding: EdgeInsets.symmetric(vertical: MeSpace.fourteen.h),
      decoration: BoxDecoration(
        color: ColorManager.surfaceCardColor,
        borderRadius: BorderRadius.circular(AppRadius.lg.r),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceAround,
        children: [
          if (PlaceActions.available('social.relations'))
          _StatItem(
            count: '${data.extras.integer('profile_visitors') ?? 0}',
            label: MeStrings.visitors.tr(),
            onTap: () {
              PlaceActions.fire('social.relations', {'op': 'open', 'context': context, 'tab': 'visitors'});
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
            count: '${user.extras.integer('number_of_fans') ?? 0}',
            label: MeStrings.followers.tr(),
            onTap: () {
              PlaceActions.fire('social.relations', {'op': 'open', 'context': context, 'tab': 'followers'});
            },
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

  const _StatItem({required this.count, required this.label, required this.onTap});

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
            style: TextStyle(
              color: ColorManager.secondaryText,
              fontSize: 12.sp,
            ),
          ),
        ],
      ),
    );
  }
}

import 'package:general/src/core/base/profile_header_action.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_id_chip.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/features/profile/me_looks/nuo/nuo_spec.dart';
import 'package:general/src/features/profile/me_looks/palette/palette_me_spec.dart';
import 'package:general/src/features/profile/personal_data/country_places.dart';
import 'package:general/src/features/profile/profile_me_looks.dart';
import 'package:general/src/features/profile/profile_reads.dart';

/// The theme's header behind the top, the daily check-in icon at the start, and the identity row: the picture, then the name with the flag, and under it the UID with the level.
/// A tap on the row opens the user's own profile page, as in the other looks and in Naddy Star (XD 11-30: "user's profile page isn't appear");
/// the edit page is the pencil of that page.
class NuoMeHeader extends StatelessWidget {
  const NuoMeHeader({super.key, required this.data});

  final MyDataEntity data;

  @override
  Widget build(BuildContext context) {
    final c = paletteMeColors();
    final user = MyDataModel.getInstance().convertMyDataEntityToUserEntity(data);
    final inset = MediaQuery.paddingOf(context).top;
    final checkIn = nuoEntry('daily_prize');
    final plate = ProfileTiers.of(user.extras).senderPlate;
    return Stack(
      children: [
        PositionedDirectional(top: 0, start: 0, end: 0, child: ThemeHeader(fadeTo: c.page)),
        Padding(
          padding: EdgeInsetsDirectional.only(start: NuoSizes.side.w, top: inset, end: NuoSizes.side.w),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              SizedBox(
                height: NuoSizes.touch.h + NuoSizes.gap.h,
                child: Align(
                  alignment: AlignmentDirectional.centerEnd,
                  child: checkIn == null
                      ? const SizedBox.shrink()
                      : InkResponse(
                          key: const ValueKey('nuo_me_checkin'),
                          onTap: () => checkIn.onTap(context),
                          child: SizedBox.square(dimension: NuoSizes.icon.sp, child: Builder(builder: checkIn.panelIconIn(ProfileMeSkins.nuo))),
                        ),
                ),
              ),
              InkWell(
                key: const ValueKey('nuo_me_identity'),
                onTap: () => Methods().userProfileNavigator(context: context, user_: user),
                child: Row(
                  children: [
                    ClipOval(
                      child: UserImage(
                        image: user.profile?.image ?? '',
                        displayName: user.name,
                        imageSize: NuoSizes.avatar.w,
                        borderRadius: BorderRadius.zero,
                        boxFit: BoxFit.cover,
                      ),
                    ),
                    SizedBox(width: NuoSizes.gap.w),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Flexible(
                                child: Text(
                                  user.name ?? '',
                                  key: const ValueKey('nuo_me_name'),
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(color: c.ink, fontSize: NuoSizes.name.sp, fontWeight: FontWeight.w800),
                                ),
                              ),
                              const ProfileHeaderActions(),
                              SizedBox(width: AppSpace.xs.w),
                              userFlag(context, user: user, height: 16.h, width: 24.w),
                            ],
                          ),
                          SizedBox(height: AppSpace.xs.h),
                          Row(
                            children: [
                              MeIdChip(key: const ValueKey('nuo_me_uid_copy'), id: user.shownId, prefix: 'UID:', textKey: const ValueKey('nuo_me_uid')),
                              if (plate.isNotEmpty) ...[
                                SizedBox(width: AppSpace.sm.w),
                                PlaceView('levels.badge', args: {'image': plate, 'height': 24.h, 'width': 48.w}),
                              ],
                            ],
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}

/// Following, fans, friends, visitors and charisma. Each of the first four opens its list through the `social.relations` place (no place, no counter); charisma is read from `profile.charisma`
/// and is not drawn until a feature fills it.
class NuoMeStats extends StatelessWidget {
  const NuoMeStats({super.key, required this.data});

  final MyDataEntity data;

  @override
  Widget build(BuildContext context) {
    final c = paletteMeColors();
    final user = MyDataModel.getInstance().convertMyDataEntityToUserEntity(data);
    final relations = PlaceActions.available('social.relations');
    final charisma = ProfileCharisma.of(user.extras);
    Widget item(String key, String count, String label, VoidCallback? onTap) => Expanded(
          child: InkWell(
            key: ValueKey(key),
            onTap: onTap,
            child: Padding(
              padding: EdgeInsets.symmetric(vertical: NuoSizes.gap.h),
              child: Column(
                children: [
                  Text(count, style: TextStyle(color: c.ink, fontSize: NuoSizes.statNumber.sp, fontWeight: FontWeight.w800)),
                  SizedBox(height: AppSpace.xs.h),
                  Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.inkMuted, fontSize: NuoSizes.statLabel.sp)),
                ],
              ),
            ),
          ),
        );
    void open(String tab) => PlaceActions.fire('social.relations', {'op': 'open', 'context': context, 'tab': tab});
    final items = [
      if (relations) item('nuo_me_following', '${user.extras.integer('number_of_followings')}', MeStrings.following.tr(), () => open('following')),
      if (relations) item('nuo_me_fans', '${user.extras.integer('number_of_fans')}', MeStrings.followers.tr(), () => open('followers')),
      if (relations) item('nuo_me_friends', '${user.extras.integer('number_of_friends') ?? 0}', MeStrings.friends.tr(), () => open('friends')),
      if (relations) item('nuo_me_visitors', '${data.extras.integer('profile_visitors') ?? 0}', MeStrings.visitors.tr(), () => open('visitors')),
      if (charisma != null) item('nuo_me_charisma', '$charisma', MeStrings.charisma.tr(), null),
    ];
    if (items.isEmpty) return const SizedBox.shrink();
    return Padding(padding: EdgeInsets.symmetric(horizontal: NuoSizes.side.w), child: Row(children: items));
  }
}

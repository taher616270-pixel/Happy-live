import 'package:general/src/features/profile/profile_reads.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/profile/presentation/common/profile_identity_subject.dart';
import 'package:general/src/features/profile/profile_strings.dart';
import 'package:general/src/features/profile/profile_time.dart';
import 'package:general/src/features/profile/profile_user_fields.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/profile/presentation/profile/view/page/user_profile/widget/user_images_carousel.dart';
import 'package:general/src/features/profile/presentation/common/profile_image_sizes.dart';
import 'package:general/src/features/profile/presentation/common/profile_full_cover.dart';

/// Header: Cover photo + Avatar with frame + Name + badges + ID + tags
class VisitorProfileHeader extends StatelessWidget {
  final UserEntity? user;
  final bool isMyProfile;

  /// The visited user's presence (null when the chat feature is absent); the
  /// page owns the watch and releases it.
  final ValueListenable<Map<String, Object?>>? presence;

  const VisitorProfileHeader({
    super.key,
    required this.user,
    required this.isMyProfile,
    this.presence,
  });

  /// "Last seen ..." on the phone's own clock (the day too when it is not today);
  /// "Offline" when the last-seen is unknown.
  String _lastSeenLabel(String? iso) {
    final at = ProfileTime.instant(iso);
    if (at == null) return StringManager.offline.tr();
    return ProfileStrings.lastSeenWithValue.tr(namedArgs: {'time': ProfileTime.lastSeen(at)});
  }

  @override
  Widget build(BuildContext context) {
    // At least a part of the screen high, and as high as its block when the block is taller (many badges, a medals row): nothing is cut off.
    return ConstrainedBox(
      constraints: BoxConstraints(minHeight: ScreenUtil().screenHeight * ProfileImageSizes.headerHeightFactor),
      child: Stack(
        alignment: AlignmentDirectional.bottomStart,
        children: [
          // The cover carousel swipes where the overlay does not cover it; the overlay widgets have their own gesture detectors.
          Positioned.fill(
            child: UserImagesCarousel(
              userData: user ?? const UserEntity(),
            ),
          ),
          SizedBox(
            width: double.infinity,
            child: ProfileIdentityScrim(
              child: Padding(
                padding: context.paddingSymmetric(horizontal: AppSpace.lg, vertical: AppSpace.sm),
                child: Column(
              // as tall as what it holds: in a page that gives it a bounded height a max Column would stretch the header over the whole screen
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  children: [
                    // Avatar with frame + the badges features add on it (cp partner...)
                    Builder(
                      builder: (context) {
                        final subject = <String, Object?>{
                          'id': '${user?.id ?? ''}',
                          'name': user?.name,
                          'image': user?.profile?.image,
                        };
                        final badges = ProfileAvatarMarks.entries();
                        final extraWidth = ProfileAvatarMarks.extraWidth(badges);

                        return SizedBox(
                          width: 100.w + extraWidth,
                          height: 100.h,
                          child: Stack(
                            clipBehavior: Clip.none,
                            children: [
                              Positioned(
                                left: 0,
                                bottom: 0,
                                child: GestureDetector(
                                  // a letter avatar has no picture to open
                                  onTap: (user?.profile?.image ?? '').isEmpty
                                      ? null
                                      : () => AppImageViewer.show(context, url: EndPoints.getImage(user?.profile?.image ?? '')),
                                  child: ProfileAvatarOverlay.of(user?.extras) != null
                                      ? UserImage(
                                          image: user?.profile?.image ?? '',
                                          displayName: user?.name,
                                          imageSize: 50.h,
                                          overlaySize: 100.w,
                                          overlay: ProfileAvatarOverlay.of(user?.extras)?.url,
                                          overlayType: ProfileAvatarOverlay.of(user?.extras)?.type,
                                          boxFit: BoxFit.cover,
                                          borderRadius: 60.radius,
                                        )
                                      : CircleAvatar(
                                          radius: 37.r,
                                          backgroundColor:
                                              ColorManager.surfaceCardColor,
                                          child: UserImage(
                                            image: user?.profile?.image ?? '',
                                            displayName: user?.name,
                                            imageSize: 70.h,
                                            overlaySize: 80.r,
                                            overlay: ProfileAvatarOverlay.of(user?.extras)?.url,
                                            overlayType: ProfileAvatarOverlay.of(user?.extras)?.type,
                                            boxFit: BoxFit.cover,
                                            borderRadius: 60.radius,
                                          ),
                                        ),
                                ),
                              ),
                              for (final badge in badges)
                                if (badge.get<Widget? Function(BuildContext, Map<String, Object?>)>('builder')!(context, subject)
                                    case final Widget w)
                                  Positioned(right: 0, bottom: 0, child: w),
                            ],
                          ),
                        );
                      },
                    ),
                    const Spacer(),
                  ],
                ),
                8.hBox,
                // Under the avatar, one block: the name with the tags beside it, the flag/age/ID line, the marks (VIP, levels), then the medals.
                // Each part another feature fills; a part nobody fills takes no space.
                IdentityHeaderBlock(
                  subject: profileIdentitySubject(user, ignoreHiddenFlag: true),
                  name: user?.name ?? '',
                  nameStyle: TextStyle(color: AppRole.onDark, fontSize: 18.sp, fontWeight: FontWeight.w700),
                ),
                // Presence is for visited profiles only and hidden by the last-active privacy; it follows the chat presence port.
                if (!isMyProfile &&
                    presence != null &&
                    !(user?.lastActiveHidden ?? false)) ...[
                  4.hBox,
                  ValueListenableBuilder<Map<String, Object?>>(
                    valueListenable: presence!,
                    builder: (context, state, _) {
                      return ListenableBuilder(
                        listenable: Places.entry('chats.presence', 'chats')?.get<Listenable>('ticker') ?? presence!,
                        builder: (context, _) {
                          return Text(
                            state['online'] == true
                                ? StringManager.online.tr()
                                : _lastSeenLabel(state['lastSeen'] as String?),
                            style: TextStyle(
                              color: state['online'] != true
                                  ? AppRole.onDark.withValues(alpha: 0.7)
                                  : AppRole.success,
                              fontSize: 11.sp,
                              fontWeight: FontWeight.w500,
                            ),
                          );
                        },
                      );
                    },
                  ),
                ],
                4.hBox,
                // the cover's page dots sit under the block, on no row of it
                ProfileImageSizes.coverDotsBand.hBox,
              ],
            ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

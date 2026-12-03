import 'package:general/src/core/base/profile_header_action.dart';
import 'package:general/src/features/profile/presentation/common/profile_identity_subject.dart';
import 'package:general/src/components/id_look/decorated_id_view.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/components/person_look/name_plate.dart';
import 'package:general/src/components/person_look/plate_image.dart';
import 'package:general/src/components/person_look/user_look.dart';
import 'package:general/src/components/user_tiers/user_tiers.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/ui/ink_on_header.dart';
import 'package:general/src/core/ui/theme_header.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/features/profile/me_looks/mico/mico_metrics.dart';

/// The place the mico home fills with its band (`builder`, `ink`, `halo`, `heightInWidths`); without it there is no band and the header is plain.
const String micoBandPlace = 'mico.band';

/// The mico header: the wash with the edit button and the settings gear, the big round avatar in its ring (the photo is changed from the edit page), the name with its level plate
/// and VIP emblem, the ID in a translucent pill with its copy button, and the counters across the bottom. Every action is one the other
/// looks have, on the same places: the edit page, the photo pick, the profile of the user, the relations lists.
class MicoHeader extends StatelessWidget {
  final MyDataEntity data;

  const MicoHeader({super.key, required this.data});

  @override
  Widget build(BuildContext context) {
    final user = MyDataModel.getInstance().convertMyDataEntityToUserEntity(data);
    final frame = user.extras.text('frame') ?? '';
    final hasFrame = frame.isNotEmpty;

    final band = _Band.of(context);
    return AnnotatedRegion<SystemUiOverlayStyle>(
      // the status bar sits on the colour of the band: its icons are light, and the bar itself has no colour (the band is under it)
      value: band.height > 0
          ? const SystemUiOverlayStyle(statusBarColor: ColorManager.transparent, statusBarIconBrightness: Brightness.light, statusBarBrightness: Brightness.dark)
          : SystemUiOverlayStyle.dark.copyWith(statusBarColor: ColorManager.transparent),
      child: Stack(
      children: [
        // the band of the home, from the first pixel of the screen (under the status bar), fading into the page along the measured stops
        if (band.height > 0)
          PositionedDirectional(
            top: 0,
            start: 0,
            end: 0,
            child: PlaceView(micoBandPlace, args: {'height': band.height, 'page': AppRole.surface}),
          ),
        Container(
          width: double.infinity,
          padding: EdgeInsets.only(bottom: MicoMetrics.twenty.h),
          child: Column(
            children: [
              // everything above the name stays on the band: the name, the ID and the counters start below the band's end (ink on the page, not on the colour)
              ConstrainedBox(
                constraints: BoxConstraints(minHeight: band.height),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    SizedBox(height: MediaQuery.paddingOf(context).top),
                    // the icon sits 20 below the status bar, in the full colour of the band (not in the fade), as on the real one
                    Padding(
                      padding: EdgeInsetsDirectional.only(start: MicoMetrics.eight.w, end: MicoMetrics.eight.w),
                      child: Row(
                        children: [
                          // as on the real one: the two buttons at the far side of the bar, the settings gear last
                          const Spacer(),
                          _BandIcon(
                            icon: Icons.edit_outlined,
                            band: band,
                            onTap: () => PlaceActions.fire('user.edit', {'op': 'page', 'context': context}),
                          ),
                          _BandIcon(
                            key: const Key('mico.header.settings'),
                            icon: Icons.settings_outlined,
                            band: band,
                            onTap: () => context.pushNamedRoute(Routes.settingsScreen),
                          ),
                        ],
                      ),
                    ),
          Stack(
            clipBehavior: Clip.none,
            alignment: Alignment.center,
            children: [
              SizedBox(
                height: hasFrame ? 112.w : 81.w,
                width: hasFrame ? 112.w : 81.w,
                child: Center(
                  child: InkWell(
                    onTap: () => Methods().userProfileNavigator(
                      context: context,
                      user_: user,
                      userId: user.id.toString() == MyDataModel.getInstance().id.toString() ? null : user.id.toString(),
                    ),
                    // the page-coloured ring of the real one (white in the light look); an avatar with a frame wears the frame instead
                    child: DecoratedBox(
                      key: const Key('mico.header.avatar_ring'),
                      position: DecorationPosition.foreground,
                      decoration: hasFrame ? const BoxDecoration() : BoxDecoration(shape: BoxShape.circle, border: Border.all(color: AppRole.surface, width: 3.w)),
                      child: UserImage(
                        image: user.profile?.image ?? '',
                        displayName: user.name,
                        imageSize: 81.w,
                        borderRadius: 41.radius,
                        overlay: frame,
                        overlayType: user.extras.text('frame_type') ?? '',
                        overlaySize: hasFrame ? 112.w : 81.w,
                        boxFit: BoxFit.fill,
                      ),
                    ),
                  ),
                ),
              ),
            ],
          ),
                  ],
                ),
              ),
          MicoMetrics.g10.hBox,
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Flexible(
                child: Padding(
                  padding: EdgeInsets.symmetric(horizontal: MicoMetrics.eight.w),
                  child: Text(
                    user.name ?? '',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    // the name is the strongest ink of the page (the real one draws it near black), not the panel's mid grey of body text
                    style: TextStyle(color: ColorManager.inkOn(AppRole.surface), fontSize: MicoMetrics.f20.sp, fontWeight: FontWeight.w800),
                  ),
                ),
              ),
              const ProfileHeaderActions(),
              if ((UserTiers.of(user.extras).senderPlate ?? '').isNotEmpty)
                PlateImage(boxFit: BoxFit.contain, image: UserTiers.of(user.extras).senderPlate ?? ''),
              if (UserLook.of(user.extras).exists && UserLook.of(user.extras).grade != 0) ...[
                MicoMetrics.g4.wBox,
                NamePlate(image: UserLook.of(user.extras).emblem, width: 30.w, boxFit: BoxFit.contain),
              ],
            ],
          ),
          MicoMetrics.g6.hBox,
          _IdPill(user: user),
          IdentityTags(subject: profileIdentitySubject(user), topGap: AppSpace.sm.h, alignment: WrapAlignment.center),
          MicoMetrics.g18.hBox,
          _StatsRow(data: data, user: user),
            ],
          ),
        ),
      ],
    ));
  }
}

/// The band of the home as the "me" page reads it from the `mico.band` place: how tall it is, and the ink and halo a word or an icon wears on it. A client
/// without the home's mico look has no band: the height is 0 and the icon is dark.
class _Band {
  const _Band({required this.height, required this.ink, required this.halo});

  final double height;
  final Color ink;
  final List<Shadow> halo;

  static _Band of(BuildContext context) {
    final inWidths = Places.read<double>(micoBandPlace, 'heightInWidths');
    if (inWidths == null) return _Band(height: 0, ink: AppRole.textPrimary, halo: const []);
    return _Band(
      height: MediaQuery.sizeOf(context).width * inWidths,
      ink: inkOnHeader(Places.read<Color>(micoBandPlace, 'ink') ?? AppRole.textPrimary),
      halo: Places.read<List<Shadow>>(micoBandPlace, 'halo') ?? const [],
    );
  }
}

/// An icon on the band: the band's ink with its halo, no disc behind it, at the size an icon on the band keeps (22 or more).
class _BandIcon extends StatelessWidget {
  const _BandIcon({super.key, required this.icon, required this.band, required this.onTap});

  final IconData icon;
  final _Band band;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => InkResponse(
        onTap: onTap,
        child: SizedBox(
          width: 48,
          height: 44,
          child: Center(child: Icon(icon, size: 24.sp, color: band.ink, shadows: band.halo)),
        ),
      );
}

/// The ID line (it carries its own copy mark) as plain text (the line carries its own copy mark); a tap on it copies it.
class _IdPill extends StatelessWidget {
  final UserEntity user;

  const _IdPill({required this.user});

  @override
  Widget build(BuildContext context) {
    final id = user.shownId;
    return GestureDetector(
      onTap: () {
        Clipboard.setData(ClipboardData(text: id));
        AppToast.success(context, StringManager.theTextHasBeenCopied.tr());
      },
      child: Container(
        // plain text on the page, as the real one draws it: no pill behind the line
        padding: EdgeInsets.symmetric(horizontal: MicoMetrics.twelve.w, vertical: MicoMetrics.five.h),
        child: ConstrainedBox(constraints: BoxConstraints(minHeight: 12.sp * 1.4423), child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            PlaceView('user.flag', args: {'user': user, 'height': 12.0, 'width': 18.0, 'cover': true, 'gap': 6.w}),
            DecoratedIdView(
              value: user.shownId,
              color: user.imageColorEntity?.color,
              animation: user.imageColorEntity?.animation,
              plainColor: AppRole.textSecondary,
              mainAxisAlignment: MainAxisAlignment.start,
              textStyle: TextStyle(color: AppRole.textSecondary, fontSize: MicoMetrics.f12.sp, fontWeight: FontWeight.w600),
            ),
          ],
        )),
      ),
    );
  }
}

/// Visitors | Following | Followers | Friends: each opens its list through the `social.relations` place (no place, no counter).
class _StatsRow extends StatelessWidget {
  final MyDataEntity data;
  final UserEntity user;

  const _StatsRow({required this.data, required this.user});

  @override
  Widget build(BuildContext context) {
    void open(String tab) => PlaceActions.fire('social.relations', {'op': 'open', 'context': context, 'tab': tab});
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceAround,
      children: [
        if (PlaceActions.available('social.relations')) ...[
          _StatItem(count: '${data.extras.integer('profile_visitors') ?? 0}', label: MeStrings.visitors.tr(), onTap: () => open('visitors')),
          _StatItem(count: '${user.extras.integer('number_of_followings') ?? 0}', label: MeStrings.following.tr(), onTap: () => open('following')),
          _StatItem(count: '${user.extras.integer('number_of_fans') ?? 0}', label: MeStrings.followers.tr(), onTap: () => open('followers')),
          _StatItem(count: '${user.extras.integer('number_of_friends') ?? 0}', label: MeStrings.friends.tr(), onTap: () => open('friends')),
        ],
      ],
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
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(count, style: TextStyle(color: AppRole.textPrimary, fontSize: MicoMetrics.f18.sp, fontWeight: FontWeight.w800, fontStyle: FontStyle.italic)),
          MicoMetrics.g2.hBox,
          Text(label, style: TextStyle(color: AppRole.textSecondary, fontSize: MicoMetrics.f11.sp)),
        ],
      ),
    );
  }
}

import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/app_num.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_assets.dart';
import 'package:general/src/features/profile/me_looks/me_page.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/features/profile/me_looks/palette/palette_me_spec.dart';
import 'package:general/src/features/profile/profile_me_looks.dart';

/// The "me" page of the Snapy theme (`profile.me` = `snapy`, DESIGN.md 2.4, the reference app V-One): the wash with the avatar, the name and the ID with its copy mark; a visitors strip
/// laid on a card of three counters; two balance cards side by side (coins and diamonds, each with a white pill to act); the VIP strip over a card with the services in four columns.
/// Every colour is the FIXED colour of the Snapy palette ([paletteMeColors]); nothing here is a colour of its own. The rows are the ones the features register in the profile menu, the
/// balances are read from the wallet's place, the doors are theirs. Nuo keeps [paletteMeSpec].
MePageSpec get snapyMeSpec {
  final c = paletteMeColors();
  return MePageSpec(
    buildSlices: (context, data) => [
      PaletteMeHeader(data: data, countersBelow: false),
      SnapyVisitorsCard(data: data),
      const SnapyWalletPair(),
      const SnapyServices(),
    ],
    scaffoldBackgroundColor: c.page,
    headerBleeds: true,
    paintsOwnPage: true,
  );
}

abstract final class _Sizes {
  static const double side = 16;
  static const double gap = 12;
  static const double radius = 12;
  static const double stripHeight = 36;
  static const double statNumber = 18;
  static const double statLabel = 12;
  static const double walletHeight = 72;
  static const double pillRadius = 14;
  static const double circle = 46;
  static const double glyph = 28;
  static const double columns = 4;
  static const double label = 13;
  static const double title = 15;
  static const double chevron = 20;
  static const double near = 6;
  static const double hair = 3;
  static const double row = 10;
  static const double vipHeight = 56;
  static const double hex = 40;
  static const double stripWidth = 84;
}

/// The rows the services grid takes the picture of the design for; any other row of the menu draws its own icon in the same circle.
const Map<String, String> _servicePictures = {'mall': 'store', 'levels': 'rank', 'daily_prize': 'reward', 'vip': 'vip'};

String _servicePicture(String name) => switch (name) {
      'store' => MeAssets.snapyStore,
      'rank' => MeAssets.snapyRank,
      'reward' => MeAssets.snapyReward,
      _ => MeAssets.snapyVip,
    };

ProfileMenuEntry? _entry(String id) => profileMenuEntries.visible().where((e) => e.id == id).firstOrNull;

/// The strip "Visitors >" (the colour of the header, its ink the palette's tab ink) laid on a white card of the three counters: Following, Followers, Friends. Each opens its list
/// through the `social.relations` place (no place, no card).
class SnapyVisitorsCard extends StatelessWidget {
  const SnapyVisitorsCard({super.key, required this.data});

  final MyDataEntity data;

  @override
  Widget build(BuildContext context) {
    if (!PlaceActions.available('social.relations')) return const SizedBox.shrink();
    final c = paletteMeColors();
    final user = MyDataModel.getInstance().convertMyDataEntityToUserEntity(data);
    void open(String tab) => PlaceActions.fire('social.relations', {'op': 'open', 'context': context, 'tab': tab});
    Widget item(String count, String label, String tab) => Expanded(
          child: InkWell(
            onTap: () => open(tab),
            child: Padding(
              padding: EdgeInsets.symmetric(vertical: _Sizes.gap.h),
              child: Column(
                children: [
                  Text(count, style: TextStyle(color: c.ink, fontSize: _Sizes.statNumber.sp, fontWeight: FontWeight.w800)),
                  Text(label, style: TextStyle(color: c.inkMuted, fontSize: _Sizes.statLabel.sp)),
                ],
              ),
            ),
          ),
        );
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: _Sizes.side.w),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(_Sizes.radius.r),
        child: DecoratedBox(
          decoration: BoxDecoration(color: c.card),
          child: Column(
            children: [
              InkWell(
                key: const ValueKey('snapy_me_visitors'),
                onTap: () => open('visitors'),
                child: Container(
                  height: _Sizes.stripHeight.h,
                  color: c.headerTop,
                  padding: EdgeInsets.symmetric(horizontal: _Sizes.side.w),
                  child: Row(
                    children: [
                      Expanded(child: Text(MeStrings.visitors.tr(), style: TextStyle(color: c.onHeader, fontSize: _Sizes.title.sp, fontWeight: FontWeight.w700))),
                      Icon(Icons.chevron_right, color: c.onHeader, size: _Sizes.chevron.sp),
                    ],
                  ),
                ),
              ),
              Row(
                children: [
                  item('${user.extras.integer('number_of_followings') ?? 0}', MeStrings.following.tr(), 'following'),
                  item('${user.extras.integer('number_of_fans') ?? 0}', MeStrings.followers.tr(), 'followers'),
                  item('${user.extras.integer('number_of_friends') ?? 0}', MeStrings.friends.tr(), 'friends'),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Two balance cards side by side: coins on the colour of the header and diamonds on a soft rose, both with the palette's dark ink, the coins with a white "Recharge" pill (withdrawing is the agencies', not the wallet's: no pill on the diamonds) in the
/// link colour. The number is read live from the `wallet.balance` place; a tap opens the wallet (the diamonds tab for the second). Drawn while the wallet registers its row in the profile menu.
class SnapyWalletPair extends StatelessWidget {
  const SnapyWalletPair({super.key});

  /// The wallet's diamonds tab (the user diamonds).
  static const int _diamondsTab = 1;

  @override
  Widget build(BuildContext context) {
    if (_entry('wallet') == null) return const SizedBox.shrink();
    final c = paletteMeColors();
    final rose = Color.alphaBlend(AppRole.danger.withValues(alpha: 0.18), c.card);
    Widget card({required Key key, required Color fill, required Color ink, required String title, required Widget glyph, required String balance, String? pill, required int? tab}) => Expanded(
          child: InkWell(
            onTap: () => Places.call('wallet.open', {'context': context, if (tab != null) 'tab': tab}),
            borderRadius: BorderRadius.circular(_Sizes.radius.r),
            child: Container(
              key: key,
              constraints: BoxConstraints(minHeight: _Sizes.walletHeight.h),
              padding: EdgeInsets.symmetric(horizontal: _Sizes.gap.w, vertical: _Sizes.near.h),
              decoration: BoxDecoration(color: fill, borderRadius: BorderRadius.circular(_Sizes.radius.r)),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            glyph,
                            SizedBox(width: _Sizes.near.w),
                            Expanded(
                              child: ValueListenableBuilder<Map<String, Object?>?>(
                                valueListenable: PlaceValue.listenable<Map<String, Object?>>('wallet.balance', 'snapshot'),
                                builder: (context, snapshot, _) => Text(
                                  AppNum.toInt64(snapshot?[balance]).toString(),
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(color: ink, fontSize: _Sizes.statNumber.sp, fontWeight: FontWeight.w800),
                                ),
                              ),
                            ),
                          ],
                        ),
                        Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: ink, fontSize: _Sizes.label.sp)),
                        SizedBox(height: _Sizes.near.h),
                        if (pill != null)
                          Container(
                            padding: EdgeInsets.symmetric(horizontal: _Sizes.gap.w, vertical: _Sizes.hair.h),
                            decoration: BoxDecoration(color: c.card, borderRadius: BorderRadius.circular(_Sizes.pillRadius.r)),
                            child: Text(pill, style: TextStyle(color: c.link, fontSize: _Sizes.statLabel.sp, fontWeight: FontWeight.w700)),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        );
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: _Sizes.side.w),
      child: IntrinsicHeight(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
          card(
            key: const ValueKey('snapy_me_coins'),
            fill: c.headerTop,
            ink: c.onHeader,
            title: MeStrings.coins.tr(),
            glyph: PlaceWidget('wallet.coin_icon', args: {'size': 22.sp}),
            balance: 'coins',
            pill: MeStrings.recharge.tr(),
            tab: null,
          ),
          SizedBox(width: _Sizes.gap.w),
          card(
            key: const ValueKey('snapy_me_diamonds'),
            fill: rose,
            ink: c.ink,
            title: MeStrings.diamonds.tr(),
            glyph: PlaceWidget('wallet.coin_icon', args: {'kind': 'userDiamond', 'size': 22.sp}),
            balance: 'diamonds',
            tab: _diamondsTab,
          ),
          ],
        ),
      ),
    );
  }
}

/// The VIP strip over the services card: the strip is the VIP row (its title and its door), the card is the rest of the menu in four columns, a coloured circle with the picture of the
/// design (or the row's own icon) over its name, then Settings. A row a closed feature does not register is not there and the grid reflows.
class SnapyServices extends StatelessWidget {
  const SnapyServices({super.key});

  @override
  Widget build(BuildContext context) {
    final c = paletteMeColors();
    final vip = _entry('vip');
    final showVip = vip != null && vip.visible?.call(context) != false;
    final entries = [
      for (final e in profileMenuEntries.visible())
        if (e.placement == ProfileMenuPlacement.menu && e.id != 'wallet' && e.spotIn(const ProfileMenuSkin(profileMeSnapy)) != ProfileMenuSpot.hidden && e.visible?.call(context) != false) e,
    ];
    Widget tile({required Key key, required Widget icon, required String label, required VoidCallback onTap}) => InkWell(
          key: key,
          onTap: onTap,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: _Sizes.circle.w,
                height: _Sizes.circle.w,
                decoration: BoxDecoration(color: c.row, shape: BoxShape.circle),
                alignment: Alignment.center,
                child: SizedBox.square(dimension: _Sizes.glyph.sp, child: IconTheme(data: IconThemeData(color: c.link, size: _Sizes.glyph.sp), child: icon)),
              ),
              SizedBox(height: _Sizes.near.h),
              Text(label, maxLines: 2, textAlign: TextAlign.center, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.ink, fontSize: _Sizes.label.sp)),
            ],
          ),
        );
    final tiles = <Widget>[
      for (final e in entries)
        tile(
          key: ValueKey('snapy_me_row_${e.id}'),
          icon: _servicePictures.containsKey(e.id)
              ? Image.asset(_servicePicture(_servicePictures[e.id]!), fit: BoxFit.contain, errorBuilder: (ctx, _, __) => Builder(builder: e.iconBuilder))
              : Builder(builder: e.iconBuilder),
          label: e.titleKey.tr(),
          onTap: () => e.onTap(context),
        ),
      tile(
        key: const ValueKey('snapy_me_row_settings'),
        icon: const Icon(Icons.settings_outlined),
        label: StringManager.settings.tr(),
        onTap: () => context.pushNamedRoute(Routes.settingsScreen),
      ),
    ];
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: _Sizes.side.w),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(_Sizes.radius.r),
        child: DecoratedBox(
          decoration: BoxDecoration(color: c.card),
          child: Column(
            children: [
              if (showVip)
                InkWell(
                  key: const ValueKey('snapy_me_vip'),
                  onTap: () => vip.onTap(context),
                  child: SizedBox(
                    height: _Sizes.vipHeight.h,
                    child: ColoredBox(
                      color: c.row,
                      child: Row(
                        children: [
                          SizedBox(width: _Sizes.row.w),
                          const _VipCrownHex(),
                          Expanded(
                            child: Text(
                              MeStrings.getVipEnjoy.tr(),
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              textAlign: TextAlign.center,
                              style: TextStyle(color: c.ink, fontSize: _Sizes.title.sp, fontWeight: FontWeight.w700),
                            ),
                          ),
                          const _VipViewStrip(),
                        ],
                      ),
                    ),
                  ),
                ),
              Padding(
                padding: EdgeInsets.symmetric(horizontal: _Sizes.near.w, vertical: _Sizes.gap.h),
                child: GridView(
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  padding: EdgeInsets.zero,
                  // a tile is the circle and two lines of the label: its height follows the person's text size, a fixed ratio overflowed at a large one
                  gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: _Sizes.columns.toInt(),
                    mainAxisSpacing: _Sizes.gap.h,
                    crossAxisSpacing: 4.w,
                    mainAxisExtent: _Sizes.circle.w + _Sizes.near.h + MediaQuery.textScalerOf(context).scale(_Sizes.label.sp) * 3.0,
                  ),
                  children: tiles,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The crown of the VIP strip: a crown on a dark hexagon (the design's mark), drawn here so no picture is needed.
class _VipCrownHex extends StatelessWidget {
  const _VipCrownHex();

  @override
  Widget build(BuildContext context) {
    final c = paletteMeColors();
    return SizedBox(
      key: const ValueKey('snapy_me_vip_hex'),
      width: _Sizes.hex.w,
      height: _Sizes.hex.w,
      child: ClipPath(
        clipper: const _HexClipper(),
        child: ColoredBox(color: c.ink, child: Icon(Icons.workspace_premium_rounded, color: AppRole.amber, size: (_Sizes.hex * 0.6).sp)),
      ),
    );
  }
}

class _HexClipper extends CustomClipper<Path> {
  const _HexClipper();

  @override
  Path getClip(Size size) {
    final w = size.width, h = size.height;
    return Path()
      ..moveTo(w * 0.5, 0)
      ..lineTo(w, h * 0.25)
      ..lineTo(w, h * 0.75)
      ..lineTo(w * 0.5, h)
      ..lineTo(0, h * 0.75)
      ..lineTo(0, h * 0.25)
      ..close();
  }

  @override
  bool shouldReclip(covariant CustomClipper<Path> oldClipper) => false;
}

/// The dark strip at the end of the VIP bar with "View >", its inner edge slanted. The strip sits on the end edge of the bar, so its
/// slant is mirrored by the text direction.
class _VipViewStrip extends StatelessWidget {
  const _VipViewStrip();

  @override
  Widget build(BuildContext context) {
    final c = paletteMeColors();
    final rtl = Directionality.of(context) == TextDirection.rtl;
    return SizedBox(
      key: const ValueKey('snapy_me_vip_strip'),
      width: _Sizes.stripWidth.w,
      child: ClipPath(
        clipper: _SlantClipper(slantOnRight: rtl),
        child: ColoredBox(
          color: c.ink,
          child: Padding(
            padding: EdgeInsetsDirectional.only(start: _Sizes.row.w, end: _Sizes.stripWidth.w * 0.3),
            child: Align(
              alignment: AlignmentDirectional.centerStart,
              child: Text('${MeStrings.view.tr()} ${rtl ? '<' : '>'}', maxLines: 1, style: TextStyle(color: c.card, fontSize: _Sizes.label.sp, fontWeight: FontWeight.w600)),
            ),
          ),
        ),
      ),
    );
  }
}

class _SlantClipper extends CustomClipper<Path> {
  const _SlantClipper({required this.slantOnRight});

  final bool slantOnRight;

  @override
  Path getClip(Size size) {
    final w = size.width, h = size.height;
    final cut = w * 0.3;
    return slantOnRight
        ? (Path()
          ..moveTo(0, 0)
          ..lineTo(w, 0)
          ..lineTo(w - cut, h)
          ..lineTo(0, h)
          ..close())
        : (Path()
          ..moveTo(w, 0)
          ..lineTo(0, 0)
          ..lineTo(cut, h)
          ..lineTo(w, h)
          ..close());
  }

  @override
  bool shouldReclip(covariant _SlantClipper oldClipper) => oldClipper.slantOnRight != slantOnRight;
}

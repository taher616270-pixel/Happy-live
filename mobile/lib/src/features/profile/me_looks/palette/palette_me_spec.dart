import 'dart:ui' show Brightness;

import 'package:general/src/core/base/profile_header_action.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/app_num.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_id_chip.dart';
import 'package:general/src/features/profile/me_looks/me_page.dart';
import 'package:general/src/features/profile/profile_me_looks.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';

/// The "me" page of the gift themes Nuo and Snapy (`profile.me` = `nuo` / `snapy`, DESIGN.md 1.4): a wash at the top (the palette's header colour into the page), the
/// avatar, the name and ID and the four counters on the page in the palette's ink, the wallet as a wide card in the accent, VIP and the wealth level side by side, and
/// the rows of the menu in one white card. Every colour is the FIXED colour of the theme chosen ([themeColors]); the shape is the same for both themes. The page is the
/// profile's: the rows are the ones the features register in the profile menu, the balance is read from the wallet's place, the destinations are theirs.
MePageSpec get paletteMeSpec {
  final c = paletteMeColors();
  return MePageSpec(
    buildSlices: (context, data) => [
      PaletteMeHeader(data: data),
      const PaletteMeWallet(),
      const PaletteMePair(),
      const PaletteMeRows(),
    ],
    scaffoldBackgroundColor: c.page,
    // the wash starts at the top of the screen, under the status bar
    headerBleeds: true,
    // the page is the theme's own fixed colour: the panel's header band is not painted behind it
    paintsOwnPage: true,
  );
}

/// The theme's colours for the look in force (the snapy page reads them too); a palette that is not registered (it cannot be while the look is chosen) reads the panel's roles instead.
ThemeColors paletteMeColors() =>
    themeColors(ColorManager.palette.isDark ? Brightness.dark : Brightness.light) ??
    ThemeColors(
      page: AppRole.surface,
      card: AppRole.surface,
      row: AppRole.surfaceSunken,
      ink: AppRole.textPrimary,
      inkMuted: AppRole.textSecondary,
      headerTop: AppRole.accent,
      headerEnd: AppRole.surface,
      onHeader: AppRole.onAccent,
      onHeaderIdle: AppRole.onAccent,
      navBar: AppRole.surface,
      navOn: AppRole.actionInk,
      navOff: AppRole.textSecondary,
      accent: AppRole.accent,
      onAccent: AppRole.onAccent,
      link: AppRole.actionInk,
      decor: AppRole.accent,
    );

abstract final class _Sizes {
  static const double washInWidths = 0.34;
  static const double avatar = 92;
  static const double avatarRing = 3;
  static const double side = 16;
  static const double gap = 12;
  static const double cardRadius = 12;
  static const double walletHeight = 75;
  static const double pairHeight = 68;
  static const double rowHeight = 52;
  static const double iconBox = 24;
  static const double statNumber = 18;
  static const double statLabel = 12;
  static const double nameSize = 20;
  static const double rowText = 15;
  static const double idSize = 13;
  static const double touch = 44;
  static const double tiny = 4;
}

ProfileMenuEntry? _entry(String id) => profileMenuEntries.visible().where((e) => e.id == id).firstOrNull;

/// The wash, the avatar, the name, the ID and the counters. The wash is [ThemeColors.headerTop] into [ThemeColors.headerEnd] into the page; the only ink on the colour is the
/// edit icon ([ThemeColors.onHeader]), the name and the numbers are on the page and wear the palette's ink.
class PaletteMeHeader extends StatelessWidget {
  const PaletteMeHeader({super.key, required this.data, this.countersBelow = true});

  final MyDataEntity data;

  /// The four counters under the ID; the snapy page draws its own in a card, so it leaves them out and gets the ID with its copy mark.
  final bool countersBelow;

  @override
  Widget build(BuildContext context) {
    final c = paletteMeColors();
    final user = MyDataModel.getInstance().convertMyDataEntityToUserEntity(data);
    final wash = MediaQuery.sizeOf(context).width * _Sizes.washInWidths;
    final inset = MediaQuery.paddingOf(context).top;
    return Stack(
      children: [
        PositionedDirectional(
          key: const ValueKey('palette_me_wash'),
          top: 0,
          start: 0,
          end: 0,
          height: wash + inset,
          child: DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [c.headerTop, c.headerEnd, c.page], stops: const [0, 0.7, 1]),
            ),
          ),
        ),
        Column(
          children: [
            SizedBox(height: inset),
            Padding(
              padding: EdgeInsetsDirectional.only(end: _Sizes.gap.w),
              child: Row(
                children: [
                  const Spacer(),
                  InkResponse(
                    onTap: () => PlaceActions.fire('user.edit', {'op': 'page', 'context': context}),
                    child: SizedBox(
                      width: _Sizes.touch,
                      height: _Sizes.touch,
                      child: Center(child: Icon(Icons.edit_outlined, size: _Sizes.iconBox.sp, color: c.onHeader)),
                    ),
                  ),
                ],
              ),
            ),
            // the picture opens the user's own public profile, as a visitor sees it (the way every other look does)
            InkResponse(
              key: const ValueKey('palette_me_avatar'),
              onTap: () => Methods().userProfileNavigator(
                context: context,
                user_: user,
                userId: user.id.toString() == MyDataModel.getInstance().id.toString() ? null : user.id.toString(),
              ),
              child: Container(
                height: _Sizes.avatar.w,
                width: _Sizes.avatar.w,
                decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: c.card, width: _Sizes.avatarRing)),
                child: ClipOval(
                  child: UserImage(
                    image: user.profile?.image ?? '',
                    displayName: user.name,
                    imageSize: _Sizes.avatar.w,
                    borderRadius: BorderRadius.zero,
                    boxFit: BoxFit.cover,
                  ),
                ),
              ),
            ),
            SizedBox(height: _Sizes.gap.h),
            Padding(
              padding: EdgeInsets.symmetric(horizontal: _Sizes.side.w),
              child: Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Flexible(
                    child: Text(
                      user.name ?? '',
                      key: const ValueKey('palette_me_name'),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(color: c.ink, fontSize: _Sizes.nameSize.sp, fontWeight: FontWeight.w800),
                    ),
                  ),
                  const ProfileHeaderActions(),
                ],
              ),
            ),
            if (countersBelow) ...[
              MeIdChip(key: const ValueKey('palette_me_id_below_copy'), id: user.shownId, prefix: 'ID:'),
              SizedBox(height: _Sizes.gap.h),
              _Stats(data: data, user: user, ink: c.ink, muted: c.inkMuted),
            ] else
              InkWell(
                key: const ValueKey('palette_me_id_copy'),
                onTap: () {
                  Clipboard.setData(ClipboardData(text: user.shownId));
                  AppToast.success(context, StringManager.theTextHasBeenCopied.tr());
                },
                child: Padding(
                  padding: EdgeInsets.symmetric(horizontal: _Sizes.gap.w, vertical: _Sizes.tiny.h),
                  child: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(Icons.copy_rounded, size: _Sizes.idSize.sp, color: c.inkMuted),
                      SizedBox(width: _Sizes.tiny.w),
                      Text(user.shownId, style: TextStyle(color: c.inkMuted, fontSize: _Sizes.idSize.sp)),
                    ],
                  ),
                ),
              ),
          ],
        ),
      ],
    );
  }
}

/// Visitors | Following | Followers | Friends: each opens its list through the `social.relations` place (no place, no counter).
class _Stats extends StatelessWidget {
  const _Stats({required this.data, required this.user, required this.ink, required this.muted});

  final MyDataEntity data;
  final UserEntity user;
  final Color ink;
  final Color muted;

  @override
  Widget build(BuildContext context) {
    if (!PlaceActions.available('social.relations')) return const SizedBox.shrink();
    void open(String tab) => PlaceActions.fire('social.relations', {'op': 'open', 'context': context, 'tab': tab});
    Widget item(String count, String label, String tab) => InkWell(
          onTap: () => open(tab),
          child: SizedBox(
            height: _Sizes.touch.h,
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Text(count, style: TextStyle(color: ink, fontSize: _Sizes.statNumber.sp, fontWeight: FontWeight.w800)),
                Text(label, style: TextStyle(color: muted, fontSize: _Sizes.statLabel.sp)),
              ],
            ),
          ),
        );
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceAround,
      children: [
        item('${data.extras.integer('profile_visitors') ?? 0}', MeStrings.visitors.tr(), 'visitors'),
        item('${user.extras.integer('number_of_followings') ?? 0}', MeStrings.following.tr(), 'following'),
        item('${user.extras.integer('number_of_fans') ?? 0}', MeStrings.followers.tr(), 'followers'),
        item('${user.extras.integer('number_of_friends') ?? 0}', MeStrings.friends.tr(), 'friends'),
      ],
    );
  }
}

/// The wallet as a wide card in the accent, the ink on it the palette's dark one (4.5:1): the coins balance read live from the wallet's place, a tap opens the wallet.
/// Drawn while the wallet registers its row in the profile menu.
class PaletteMeWallet extends StatelessWidget {
  const PaletteMeWallet({super.key});

  @override
  Widget build(BuildContext context) {
    if (_entry('wallet') == null) return const SizedBox.shrink();
    final c = paletteMeColors();
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: _Sizes.side.w),
      child: InkWell(
        onTap: () => Places.call('wallet.open', {'context': context}),
        borderRadius: BorderRadius.circular(_Sizes.cardRadius.r),
        child: Container(
          key: const ValueKey('palette_me_wallet'),
          height: _Sizes.walletHeight.h,
          padding: EdgeInsets.symmetric(horizontal: _Sizes.side.w),
          decoration: BoxDecoration(color: c.accent, borderRadius: BorderRadius.circular(_Sizes.cardRadius.r)),
          child: Row(
            children: [
              PlaceWidget('wallet.coin_icon', args: {'size': 32.sp}),
              SizedBox(width: _Sizes.gap.w),
              Expanded(
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(MeStrings.rechargeCoins.tr(), maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.onAccent, fontSize: _Sizes.rowText.sp, fontWeight: FontWeight.w700)),
                    ValueListenableBuilder<Map<String, Object?>?>(
                      valueListenable: PlaceValue.listenable<Map<String, Object?>>('wallet.balance', 'snapshot'),
                      builder: (context, snapshot, _) => Text(
                        AppNum.toInt64(snapshot?['coins']).toString(),
                        key: const ValueKey('palette_me_coins'),
                        style: TextStyle(color: c.onAccent, fontSize: _Sizes.nameSize.sp, fontWeight: FontWeight.w800),
                      ),
                    ),
                  ],
                ),
              ),
              Icon(Icons.chevron_right, color: c.onAccent, size: _Sizes.iconBox.sp),
            ],
          ),
        ),
      ),
    );
  }
}

/// VIP and the wealth level side by side: the rows the VIP and the levels register in the profile menu (no row, no card). One is the bar colour with white ink, the other the
/// accent with its dark ink, so the screen carries the two colours of the palette and no more.
class PaletteMePair extends StatelessWidget {
  const PaletteMePair({super.key});

  @override
  Widget build(BuildContext context) {
    final c = paletteMeColors();
    final vip = _entry('vip');
    final levels = _entry('levels');
    Widget card(ProfileMenuEntry e, Color fill, Color ink, Key key) => Expanded(
          child: InkWell(
            onTap: () => e.onTap(context),
            borderRadius: BorderRadius.circular(_Sizes.cardRadius.r),
            child: Container(
              key: key,
              height: _Sizes.pairHeight.h,
              padding: EdgeInsets.symmetric(horizontal: _Sizes.side.w),
              decoration: BoxDecoration(color: fill, borderRadius: BorderRadius.circular(_Sizes.cardRadius.r)),
              alignment: AlignmentDirectional.centerStart,
              child: Text(e.titleKey.tr(), maxLines: 2, overflow: TextOverflow.ellipsis, style: TextStyle(color: ink, fontSize: _Sizes.rowText.sp, fontWeight: FontWeight.w700)),
            ),
          ),
        );
    final cards = [
      if (vip != null && vip.visible?.call(context) != false) card(vip, c.navBar, c.onHeader, const ValueKey('palette_me_vip')),
      if (levels != null && levels.visible?.call(context) != false) card(levels, c.accent, c.onAccent, const ValueKey('palette_me_levels')),
    ];
    if (cards.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: _Sizes.side.w),
      child: Row(children: [for (var i = 0; i < cards.length; i++) ...[if (i > 0) SizedBox(width: _Sizes.gap.w), cards[i]]]),
    );
  }
}

/// The rows of the profile menu in one card: an icon in the link colour, the name, an arrow. The wallet, VIP and levels are the cards above, so they are not here; Settings is last.
class PaletteMeRows extends StatelessWidget {
  const PaletteMeRows({super.key});

  static const Set<String> _own = {'wallet', 'vip', 'levels'};

  /// The icon of a row: its own.
  Widget _rowIcon(ProfileMenuEntry e, ProfileMenuSkin skin) {
    return Builder(builder: e.iconBuilder);
  }

  @override
  Widget build(BuildContext context) {
    final c = paletteMeColors();
    // the look in force (nuo or snapy) decides which rows it does not draw: a row hidden in it is not here
    final skin = ProfileMenuSkin(Look.idOf(profileMePoint) ?? profileMeNuo);
    final entries = [
      for (final e in profileMenuEntries.visible())
        if (e.placement == ProfileMenuPlacement.menu && !_own.contains(e.id) && e.spotIn(skin) != ProfileMenuSpot.hidden && e.visible?.call(context) != false) e,
    ];
    Widget row({required Widget icon, required String label, required VoidCallback onTap, required Key key}) => InkWell(
          key: key,
          onTap: onTap,
          child: SizedBox(
            height: _Sizes.rowHeight.h,
            child: Padding(
              padding: EdgeInsets.symmetric(horizontal: _Sizes.side.w),
              child: Row(
                children: [
                  SizedBox.square(dimension: _Sizes.iconBox.sp, child: IconTheme(data: IconThemeData(color: c.link, size: _Sizes.iconBox.sp), child: icon)),
                  SizedBox(width: _Sizes.gap.w),
                  Expanded(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: c.ink, fontSize: _Sizes.rowText.sp))),
                  Icon(Icons.chevron_right, color: c.inkMuted, size: _Sizes.iconBox.sp),
                ],
              ),
            ),
          ),
        );
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: _Sizes.side.w),
      child: DecoratedBox(
        decoration: BoxDecoration(color: c.card, borderRadius: BorderRadius.circular(_Sizes.cardRadius.r)),
        child: Column(
          children: [
            for (final e in entries) row(key: ValueKey('palette_me_row_${e.id}'), icon: _rowIcon(e, skin), label: e.titleKey.tr(), onTap: () => e.onTap(context)),
            row(key: const ValueKey('palette_me_row_settings'), icon: const Icon(Icons.settings_outlined), label: StringManager.settings.tr(), onTap: () => context.pushNamedRoute(Routes.settingsScreen)),
          ],
        ),
      ),
    );
  }
}


import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/profile/me_looks/me_assets.dart';

/// The looks of the page `profile.me` besides the classic one that draw the base's [profileMenuEntries] as rows. The classic card is not here.
enum MeMenuSkin {
  /// The header-art look (grid of icons under the header).
  headerArt,

  /// The L-shaped menu grid.
  grid,

  /// Wealth/VIP chips, quick tiles and list.
  chips,

  /// The gradient header, two balance buttons, the VIP banner and the three-column tile grid.
  mico,
}

/// Where a look draws a row inside its own layout.
enum MeMenuSpot {
  standard,

  /// Before every base row.
  first,

  /// Just after the charge-agency row (the grid look).
  afterChargeAgency,

  /// The look does not draw the row.
  hidden,
}

/// What one look draws for one registered menu row. A field left `null` draws
/// the row's own value (the base card's).
class MeMenuLook {
  const MeMenuLook({this.spot = MeMenuSpot.standard, this.icon, this.titleKey});

  final MeMenuSpot spot;
  final WidgetBuilder? icon;
  final String? titleKey;
}

/// The artwork a tile of the mico look draws: a little 3D scene, untinted, drawn larger than a glyph would be (the subject has air
/// around it). A missing file leaves the row's own icon.
WidgetBuilder _micoArt(String image, WidgetBuilder fallback) => (context) => Image.asset(
      image,
      width: 52.sp,
      height: 52.sp,
      fit: BoxFit.contain,
      errorBuilder: (c, _, __) => fallback(c),
    );

Widget _asset(String image, double size) =>
    ImageWidget(image: image, height: size, width: size, boxFit: BoxFit.contain);

/// How each look draws the rows other features register, keyed by the row's
/// `id`. The features register one row, for the base card; this table is the
/// looks' side of it, so a feature knows nothing about any look. A row that is
/// absent here, or a look absent from its map, draws at [MeMenuSpot.standard]
/// with the row's own icon and title.
final Map<String, Map<MeMenuSkin, MeMenuLook>> _looks = {
  'agency': {
    MeMenuSkin.headerArt: MeMenuLook(
      spot: MeMenuSpot.first,
      icon: (_) => _asset(MeAssets.icMeAgency, 25),
      titleKey: MeStrings.agency,
    ),
    MeMenuSkin.grid: MeMenuLook(
      icon: (_) => _asset(MeAssets.icMeAgency, 25),
      titleKey: MeStrings.agency,
    ),
    MeMenuSkin.chips: const MeMenuLook(titleKey: MeStrings.agency),
    MeMenuSkin.mico: MeMenuLook(icon: _micoArt(MeAssets.micoAgency, (_) => const Icon(Icons.apartment_outlined))),
  },
  'charge_agency': {
    MeMenuSkin.headerArt: MeMenuLook(
      spot: MeMenuSpot.first,
      icon: (_) => _asset(MeAssets.icMeAgency, 25),
    ),
    MeMenuSkin.grid: MeMenuLook(
      icon: (_) => _asset(MeAssets.icMeAgency, 25),
    ),
  },
  'cp': {
    for (final skin in MeMenuSkin.values)
      skin: const MeMenuLook(spot: MeMenuSpot.hidden),
  },
  'family': {
    MeMenuSkin.headerArt: MeMenuLook(
      spot: MeMenuSpot.first,
      icon: (_) => _asset(MeAssets.icMeFamily, 30),
    ),
    MeMenuSkin.grid: MeMenuLook(
      spot: MeMenuSpot.first,
      icon: (_) => _asset(MeAssets.icMeFamily, 30),
    ),
    MeMenuSkin.chips: MeMenuLook(
      icon: (_) => Icon(Icons.groups_outlined, color: AppRole.actionInk),
    ),
    MeMenuSkin.mico: MeMenuLook(icon: _micoArt(MeAssets.micoFamily, (_) => const Icon(Icons.groups_outlined))),
  },
  // the bag's row is the mico look's tile only (the mall registers it for every look; the others reach the bag from the store)
  'bag': {
    for (final skin in [MeMenuSkin.headerArt, MeMenuSkin.grid, MeMenuSkin.chips]) skin: const MeMenuLook(spot: MeMenuSpot.hidden),
    MeMenuSkin.mico: MeMenuLook(icon: _micoArt(MeAssets.micoBag, (_) => const Icon(Icons.inventory_2_outlined))),
  },
  'invite_code': {
    MeMenuSkin.headerArt: MeMenuLook(
      spot: MeMenuSpot.first,
      icon: (_) => _asset(MeAssets.icMeInvitation, 30),
    ),
    MeMenuSkin.grid: MeMenuLook(
      spot: MeMenuSpot.afterChargeAgency,
      icon: (_) => _asset(MeAssets.icMeInvitation, 30),
    ),
    MeMenuSkin.chips: MeMenuLook(
      icon: (_) => _asset(MeAssets.icMeInvitation, 30),
    ),
    MeMenuSkin.mico: MeMenuLook(icon: _micoArt(MeAssets.micoInvite, (_) => const Icon(Icons.person_add_alt_outlined))),
  },
  // The complaint row each look drew by hand: naqi among its second icons (now with the others), asri at the
  // end of its grid, zujaji in its list.
  'customer_service': {
    MeMenuSkin.headerArt: MeMenuLook(
      icon: (_) => _asset(MeAssets.icMeFeedback, 40),
    ),
    MeMenuSkin.grid: MeMenuLook(
      spot: MeMenuSpot.afterChargeAgency,
      icon: (_) => _asset(MeAssets.icMeSupport, 30),
    ),
    MeMenuSkin.chips: MeMenuLook(
      icon: (_) => Icon(Icons.support_agent_outlined, color: AppRole.actionInk),
    ),
    MeMenuSkin.mico: MeMenuLook(icon: _micoArt(MeAssets.micoSupport, (_) => const Icon(Icons.support_agent_outlined))),
  },
  'mall': {
    for (final skin in [MeMenuSkin.headerArt, MeMenuSkin.grid])
      skin: MeMenuLook(icon: (_) => _asset(MeAssets.icMeShop, 40)),
    MeMenuSkin.mico: MeMenuLook(icon: _micoArt(MeAssets.micoStore, (_) => const Icon(Icons.storefront_outlined))),
  },
  'levels': {
    MeMenuSkin.mico: MeMenuLook(icon: _micoArt(MeAssets.micoWealth, (_) => const Icon(Icons.diamond_outlined))),
  },
  'daily_prize': {
    MeMenuSkin.mico: MeMenuLook(icon: _micoArt(MeAssets.micoTasks, (_) => const Icon(Icons.assignment_outlined))),
  },
  'medals': {
    MeMenuSkin.mico: MeMenuLook(icon: _micoArt(MeAssets.micoBadge, (_) => const Icon(Icons.emoji_events_outlined))),
  },
  'vip': {
    for (final skin in [MeMenuSkin.headerArt, MeMenuSkin.grid])
      skin: MeMenuLook(icon: (_) => _asset(MeAssets.icMeVip, 40)),
  },
};

MeMenuLook _lookOf(ProfileMenuEntry entry, MeMenuSkin skin) =>
    _looks[entry.id]?[skin] ?? const MeMenuLook();

/// Where [skin] draws [entry].
MeMenuSpot meMenuSpot(ProfileMenuEntry entry, MeMenuSkin skin) =>
    _lookOf(entry, skin).spot;

/// The icon [skin] draws for [entry].
WidgetBuilder meMenuIcon(ProfileMenuEntry entry, MeMenuSkin skin) =>
    _lookOf(entry, skin).icon ?? entry.iconBuilder;

/// The title key [skin] draws for [entry].
String meMenuTitle(ProfileMenuEntry entry, MeMenuSkin skin) =>
    _lookOf(entry, skin).titleKey ?? entry.titleKey;

/// The open menu rows [skin] draws at [spot], in order. The per-user `visible`
/// condition is still the skin's call (it needs a context).
List<ProfileMenuEntry> meMenuEntriesAt(MeMenuSkin skin, MeMenuSpot spot) =>
    profileMenuEntries
        .visible()
        .where((e) =>
            e.placement == ProfileMenuPlacement.menu &&
            meMenuSpot(e, skin) == spot)
        .toList(growable: false);

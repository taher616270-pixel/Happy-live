import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/profile/me_looks/me_assets.dart';
import 'package:general/src/features/profile/me_looks/me_menu_table.dart';
import 'package:general/src/features/profile/me_looks/me_strings.dart';
import 'package:general/src/features/profile/me_looks/mico/mico_metrics.dart';
import 'package:general/src/features/profile/me_looks/mico/mico_ramps.dart';

/// The rows the mico look draws as its own shapes (the wallet and the agency are the two big buttons, the VIP the banner), so the grid leaves them out.
const Set<String> _notTiles = {'wallet', 'vip', 'agency'};

/// The order Mico always drew its tiles in; a row it does not name follows, in the registry's order, and Settings is last.
const List<String> _order = [
  'levels',
  'bag',
  'family',
  'mall',
  'daily_prize',
  'medals',
  'badges',
  'charge_agency',
  'invite_code',
  'customer_service',
];

/// The rows that carry the little "New" ribbon in the design.
const Set<String> _fresh = {'daily_prize', 'mall', 'family'};

/// The three-column tile grid of the mico "me" tab: a quiet rounded card per row, a big picture over its name, and the "New" ribbon on the
/// corner of the few rows that carry one. The tiles are the rows the features register in the profile menu (a row whose feature is closed, or
/// that the user may not see, is simply not there and the grid reflows), drawn with the mico picture and spot [meMenuIcon] and [meMenuSpot] give
/// them, then Settings.
class MicoTileGrid extends StatelessWidget {
  final MyDataEntity data;

  const MicoTileGrid({super.key, required this.data});

  int _rank(ProfileMenuEntry e) {
    final i = _order.indexOf(e.id);
    return i < 0 ? _order.length : i;
  }

  @override
  Widget build(BuildContext context) {
    final entries = [
      for (final e in profileMenuEntries.visible())
        if (e.placement == ProfileMenuPlacement.menu &&
            !_notTiles.contains(e.id) &&
            meMenuSpot(e, MeMenuSkin.mico) != MeMenuSpot.hidden &&
            e.visible?.call(context) != false)
          e,
    ]..sort((a, b) => _rank(a).compareTo(_rank(b)));
    final tiles = <_Tile>[
      for (final e in entries)
        _Tile(
          icon: meMenuIcon(e, MeMenuSkin.mico),
          label: meMenuTitle(e, MeMenuSkin.mico).tr(),
          isNew: _fresh.contains(e.id),
          onTap: () => e.onTap(context),
        ),
      _Tile(
        icon: (_) => Image.asset(MeAssets.micoSettings, width: 52.sp, height: 52.sp, fit: BoxFit.contain),
        label: StringManager.settings.tr(),
        isNew: false,
        onTap: () => context.pushNamedRoute(Routes.settingsScreen),
      ),
    ];

    return Padding(
      padding: EdgeInsets.symmetric(horizontal: MicoMetrics.eight.w),
      child: GridView.builder(
        shrinkWrap: true,
        physics: const NeverScrollableScrollPhysics(),
        padding: EdgeInsets.zero,
        itemCount: tiles.length,
        gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
          crossAxisCount: 3,
          mainAxisSpacing: 5.h,
          crossAxisSpacing: 5.w,
          childAspectRatio: 1.155,
        ),
        itemBuilder: (context, index) => tiles[index],
      ),
    );
  }
}

class _Tile extends StatelessWidget {
  final WidgetBuilder icon;
  final String label;
  final bool isNew;
  final VoidCallback onTap;

  const _Tile({required this.icon, required this.label, required this.isNew, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(MicoMetrics.five.r),
      child: Container(
        decoration: BoxDecoration(color: MicoRamps.tile, borderRadius: BorderRadius.circular(MicoMetrics.five.r)),
        // The ribbon is clipped to the rounded corner, so it reads as part of the card and not a sticker over it.
        child: ClipRRect(
          borderRadius: BorderRadius.circular(MicoMetrics.five.r),
          child: Stack(
            children: [
              Center(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    SizedBox(height: MicoMetrics.fiftyTwo.sp, child: Center(child: icon(context))),
                    MicoMetrics.g8.hBox,
                    Padding(
                      padding: EdgeInsets.symmetric(horizontal: MicoMetrics.six.w),
                      child: Text(
                        label,
                        textAlign: TextAlign.center,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(color: AppRole.textPrimary, fontSize: MicoMetrics.f11.sp, fontWeight: FontWeight.w600),
                      ),
                    ),
                  ],
                ),
              ),
              if (isNew)
                PositionedDirectional(
                  top: 0,
                  end: 0,
                  child: Container(
                    padding: EdgeInsets.symmetric(horizontal: MicoMetrics.eight.w, vertical: MicoMetrics.two.h),
                    decoration: BoxDecoration(
                      color: AppRole.danger,
                      borderRadius: BorderRadiusDirectional.only(bottomStart: Radius.circular(MicoMetrics.ten.r)),
                    ),
                    child: Text(
                      MeStrings.newTag.tr(),
                      style: TextStyle(color: AppRole.onDark, fontSize: MicoMetrics.f9.sp, fontWeight: FontWeight.w800),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

/// The card of tiles above the list card: every menu entry a feature registered in `profileMenuEntries` (any spot, in `order`) that
/// did not ask to be a list row, drawn as a big icon with its name under it. A feature needs no code here to get a tile.
class MenuGridCard extends StatelessWidget {
  const MenuGridCard({super.key});

  static const int maxColumns = 4;

  /// Under this width (dp) the tiles are three in a row.
  static const double narrowWidth = 340;
  static const double cellMinHeight = 88;
  static const double iconBox = 52;

  static List<ProfileMenuEntry> tilesIn(BuildContext context) {
    final registered = profileMenuEntries.visible();
    return [
      for (final e in registered)
        if (e.placement == ProfileMenuPlacement.menu &&
            e.shape == ProfileMenuShape.grid &&
            e.spotIn(const ProfileMenuSkin('classic')) != ProfileMenuSpot.hidden &&
            e.visible?.call(context) != false)
          e,
    ];
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<FetchUserDataBloc, FetchUserDataState>(
      bloc: di<FetchUserDataBloc>(),
      buildWhen: (prev, curr) => prev.userEntity?.extras != curr.userEntity?.extras,
      builder: (context, _) {
        final tiles = tilesIn(context);
        if (tiles.isEmpty) return const SizedBox.shrink();
        final wide = MediaQuery.sizeOf(context).width >= narrowWidth;
        final perRow = wide ? maxColumns : maxColumns - 1;
        final columns = tiles.length < perRow ? tiles.length : perRow;
        return AppCard(
          padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.xl.h, AppSpace.lg.w, AppSpace.lg.h),
          child: Column(
            children: [
              for (var start = 0; start < tiles.length; start += columns) ...[
                if (start > 0) SizedBox(height: AppSpace.sm.h),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    for (var i = start; i < start + columns; i++) ...[
                      if (i > start) SizedBox(width: AppSpace.sm.w),
                      Expanded(child: i < tiles.length ? _Tile(entry: tiles[i]) : const SizedBox.shrink()),
                    ],
                  ],
                ),
              ],
            ],
          ),
        );
      },
    );
  }
}

/// One tile: a fixed icon box (the picture drawn to fit it whatever box its feature gave it), the name under it.
class _Tile extends StatelessWidget {
  const _Tile({required this.entry});

  final ProfileMenuEntry entry;

  Widget _panelIcon(BuildContext context, ProfileMenuSkin skin) {
    final key = entry.iconKey;
    if (key == null) return _icon(entry.iconIn(skin)(context));
    return AppFeatureIcon(iconKey: key, size: MenuGridCard.iconBox.w, fallback: (c) => _icon(entry.iconIn(skin)(c)));
  }

  static Widget _icon(Widget drawn) {
    final side = MenuGridCard.iconBox.w;
    if (drawn is ImageWidget) {
      return ImageWidget(image: drawn.image, color: drawn.color, height: side, width: side, boxFit: BoxFit.contain);
    }
    return FittedBox(fit: BoxFit.contain, child: drawn);
  }

  @override
  Widget build(BuildContext context) {
    const skin = ProfileMenuSkin('classic');
    return InkWell(
      onTap: () => entry.onTap(context),
      child: ConstrainedBox(
        constraints: BoxConstraints(minHeight: MenuGridCard.cellMinHeight.h),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            SizedBox(width: MenuGridCard.iconBox.w, height: MenuGridCard.iconBox.w, child: _panelIcon(context, skin)),
            SizedBox(height: AppSpace.sm.h),
            Text(
              entry.titleIn(skin).tr(),
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              textAlign: TextAlign.center,
              style: context.bodyMedium.size(AppText.minSize).w600.copyWith(height: 1.3).colorExt(AppRole.textPrimary),
            ),
          ],
        ),
      ),
    );
  }
}

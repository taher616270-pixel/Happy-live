import 'dart:async';

import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_country_page.dart';
import 'package:general/src/features/room/home_looks/mico/mico_palette.dart';

/// The mico Explore tab: the countries as a three-column grid of tiles (the flag over the name); a tap opens that country's page. The countries
/// are the profile feature's list (the `country.picker` place), asked for here the first time the tab is built; the order is the server's.
/// The tile is drawn on the page, so its fill and ink are panel roles; only the mark of the pressed tile is mico's own colour.
class MicoExploreBody extends StatefulWidget {
  const MicoExploreBody({super.key});

  /// How long an empty list reads as "still loading" before the tab says there are no countries.
  static const Duration patience = Duration(seconds: 8);

  static const int columns = 3;
  static const double side = 12;
  static const double gap = 8;
  static const double top = 8;
  static const double tileHeight = 72;
  static const int skeletons = 24;

  @override
  State<MicoExploreBody> createState() => _MicoExploreBodyState();
}

class _MicoExploreBodyState extends State<MicoExploreBody> with AutomaticKeepAliveClientMixin {
  Timer? _patience;
  bool _gaveUp = false;

  @override
  bool get wantKeepAlive => true;

  @override
  void initState() {
    super.initState();
    PlaceActions.fire('country.picker', {'op': 'ensure_loaded'});
    _wait();
  }

  void _wait() {
    _patience?.cancel();
    _patience = Timer(MicoExploreBody.patience, () {
      if (mounted) setState(() => _gaveUp = true);
    });
  }

  @override
  void dispose() {
    _patience?.cancel();
    super.dispose();
  }

  void _retry() {
    PlaceActions.fire('country.picker', {'op': 'reload'});
    setState(() => _gaveUp = false);
    _wait();
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    return ValueListenableBuilder<List<Map<String, Object?>>>(
      valueListenable: PlaceValue.list<Map<String, Object?>>('country.picker', 'items'),
      builder: (context, countries, _) {
        if (countries.isEmpty && _gaveUp) {
          return AppEmptyState(
            key: const ValueKey('mico_explore_empty'),
            title: HomeLooksStrings.noCountriesAvailable.tr(),
            actionLabel: StringManager.tryAgain.tr(),
            onAction: _retry,
          );
        }
        final count = countries.isEmpty ? MicoExploreBody.skeletons : countries.length;
        return GridView.builder(
          key: const ValueKey('mico_explore_grid'),
          padding: EdgeInsets.fromLTRB(MicoExploreBody.side.w, MicoExploreBody.top.h, MicoExploreBody.side.w, HomeLooksSpace.ninety.h),
          physics: const AlwaysScrollableScrollPhysics(),
          gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: MicoExploreBody.columns,
            mainAxisSpacing: MicoExploreBody.gap.h,
            crossAxisSpacing: MicoExploreBody.gap.w,
            mainAxisExtent: MicoExploreBody.tileHeight.h,
          ),
          itemCount: count,
          itemBuilder: (context, index) => countries.isEmpty ? const _TileSkeleton() : MicoCountryTile(country: countries[index]),
        );
      },
    );
  }
}

class _TileSkeleton extends StatelessWidget {
  const _TileSkeleton();

  @override
  Widget build(BuildContext context) => const AppSkeleton(radius: MicoCountryTile.radius);
}

/// One country tile: the flag over the name, 12 sp and two lines at the most (it shrinks to 11 before it cuts). Pressed, it wears the mico mark.
class MicoCountryTile extends StatefulWidget {
  const MicoCountryTile({super.key, required this.country});

  /// The plain values the `country.picker` place carries: `id`, `name`, `nameEn`, `iso`, `photo`.
  final Map<String, Object?> country;

  static const double radius = 12;
  static const double flagWidth = 30;
  static const double flagHeight = 22;
  static const double flagRadius = 4;
  static const double flagTop = 10;
  static const double nameGap = 6;
  static const double nameSize = 12;
  static const double nameSidePad = 6;
  static const double border = 0.8;
  static const double pressedBorder = 1.5;

  /// The name in the language of the screen.
  static String nameOf(Map<String, Object?> country) {
    final local = country['name']?.toString() ?? '';
    final english = country['nameEn']?.toString() ?? '';
    if (AppLanguage.code == AppLanguage.fallbackCode) return english.isNotEmpty ? english : local;
    return local.isNotEmpty ? local : english;
  }

  @override
  State<MicoCountryTile> createState() => _MicoCountryTileState();
}

class _MicoCountryTileState extends State<MicoCountryTile> {
  bool _pressed = false;

  void _press(bool value) {
    if (_pressed != value) setState(() => _pressed = value);
  }

  @override
  Widget build(BuildContext context) {
    final name = MicoCountryTile.nameOf(widget.country);
    final surface = AppRole.surface;
    final mark = MicoPalette.markOn(surface);
    final nameWidth = (ScreenUtil().screenWidth - 2 * MicoExploreBody.side.w - 2 * MicoExploreBody.gap.w) / MicoExploreBody.columns - 2 * MicoCountryTile.nameSidePad.w;
    return Semantics(
      button: true,
      label: name,
      excludeSemantics: true,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTapDown: (_) => _press(true),
        onTapCancel: () => _press(false),
        onTapUp: (_) => _press(false),
        onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(builder: (_) => MicoCountryPage(country: widget.country))),
        child: Container(
          key: ValueKey('mico_country_${widget.country['id']}'),
          decoration: BoxDecoration(
            color: surface,
            borderRadius: BorderRadius.circular(MicoCountryTile.radius.r),
            border: Border.all(color: _pressed ? mark : AppRole.border, width: _pressed ? MicoCountryTile.pressedBorder : MicoCountryTile.border),
          ),
          padding: EdgeInsetsDirectional.only(top: MicoCountryTile.flagTop.h, start: MicoCountryTile.nameSidePad.w, end: MicoCountryTile.nameSidePad.w),
          child: Column(
            children: [
              SizedBox(
                width: MicoCountryTile.flagWidth.w,
                height: MicoCountryTile.flagHeight.h,
                child: PlaceView('user.flag', args: {
                  'iso': widget.country['iso'],
                  'photo': widget.country['photo'],
                  'width': MicoCountryTile.flagWidth.w,
                  'height': MicoCountryTile.flagHeight.h,
                  'radius': MicoCountryTile.flagRadius.r,
                  'cover': true,
                  'ignoreHidden': true,
                }),
              ),
              SizedBox(height: MicoCountryTile.nameGap.h),
              Expanded(
                child: FittedBox(
                  fit: BoxFit.scaleDown,
                  child: ConstrainedBox(
                    constraints: BoxConstraints(maxWidth: nameWidth),
                    child: Text(
                      name,
                      key: const ValueKey('mico_country_name'),
                      textAlign: TextAlign.center,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        color: _pressed ? mark : AppRole.textPrimary,
                        fontSize: MicoCountryTile.nameSize.sp,
                        fontWeight: FontWeight.w500,
                        height: 1.2,
                      ),
                    ),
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

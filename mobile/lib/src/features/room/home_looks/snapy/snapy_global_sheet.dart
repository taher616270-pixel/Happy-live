import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_explore_body.dart';
import 'package:general/src/features/room/home_looks/shared/countries_wait.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';

/// "Global" of the V-One theme's home opens this sheet from the top: the countries, and the page that is open stays the page: a pick filters its rooms in place
/// (the `country.picker` selection the rooms list already reads) and "Global" clears it. There is no second page. The countries are the profile feature's list, as the Explore tab's grid.
/// The reference also has a "Popular" group and a "Language" group; the server has no list for either, so the sheet carries the countries only.
Future<void> showSnapyGlobalSheet(BuildContext context, {HomeBloc? bloc}) => showGeneralDialog<void>(
      context: context,
      barrierLabel: HomeLooksStrings.global.tr(),
      barrierDismissible: true,
      barrierColor: AppRole.shadow(138 / 255),
      transitionDuration: const Duration(milliseconds: 220),
      pageBuilder: (context, _, __) => SnapyGlobalSheet(bloc: bloc),
      transitionBuilder: (context, animation, _, child) => SlideTransition(
        position: Tween<Offset>(begin: const Offset(0, -1), end: Offset.zero).animate(CurvedAnimation(parent: animation, curve: Curves.easeOutCubic)),
        child: child,
      ),
    );

class SnapyGlobalSheet extends StatefulWidget {
  const SnapyGlobalSheet({super.key, this.bloc});

  /// The home's bloc: the rooms of the picked country are asked of it (null: the app's one).
  final HomeBloc? bloc;

  static const double radius = 20;
  static const double maxHeightFraction = 0.75;
  static const double chipHeight = 40;

  @override
  State<SnapyGlobalSheet> createState() => _SnapyGlobalSheetState();
}

class _SnapyGlobalSheetState extends State<SnapyGlobalSheet> {
  @override
  void initState() {
    super.initState();
    PlaceActions.fire('country.picker', {'op': 'ensure_loaded'});
  }

  void _pick(Map<String, Object?>? country) {
    if (country == null) {
      PlaceActions.fire('country.picker', {'op': 'clear'});
    } else {
      PlaceActions.fire('country.picker', {'op': 'select', 'id': country['id']});
      (widget.bloc ?? di<HomeBloc>()).add(FilterPopularRoomsEvent(countryId: country['id'] as int?, isFirstPage: true));
    }
    Navigator.of(context).maybePop();
  }

  @override
  Widget build(BuildContext context) {
    final height = MediaQuery.sizeOf(context).height * SnapyGlobalSheet.maxHeightFraction;
    return Align(
      alignment: Alignment.topCenter,
      child: Material(
        color: AppRole.surface,
        borderRadius: BorderRadius.vertical(bottom: Radius.circular(SnapyGlobalSheet.radius.r)),
        child: ConstrainedBox(
          constraints: BoxConstraints(maxHeight: height),
          child: SafeArea(
            bottom: false,
            child: ValueListenableBuilder<Map<String, Object?>?>(
              valueListenable: PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected'),
              builder: (context, selected, _) => ValueListenableBuilder<List<Map<String, Object?>>>(
                valueListenable: PlaceValue.list<Map<String, Object?>>('country.picker', 'items'),
                builder: (context, countries, _) => ListView(
                  key: const ValueKey('snapy_global_sheet'),
                  shrinkWrap: true,
                  padding: EdgeInsets.fromLTRB(AppSpace.lg.w, HomeLooksSpace.twelve.h, AppSpace.lg.w, AppSpace.lg.h),
                  children: [
                    _Title(HomeLooksStrings.global.tr()),
                    Wrap(spacing: HomeLooksSpace.eight.w, runSpacing: HomeLooksSpace.eight.h, children: [
                      _Chip(key: const ValueKey('snapy_global_all'), label: HomeLooksStrings.global.tr(), selected: selected == null, onTap: () => _pick(null)),
                    ]),
                    SizedBox(height: AppSpace.lg.h),
                    _Title(HomeLooksStrings.globalCountryRegion.tr()),
                    if (countries.isEmpty)
                      Padding(padding: EdgeInsets.symmetric(vertical: AppSpace.lg.h), child: const CountriesWait())
                    else
                      Wrap(spacing: HomeLooksSpace.eight.w, runSpacing: HomeLooksSpace.eight.h, children: [
                        for (final c in countries)
                          _Chip(
                            key: ValueKey('snapy_global_country_${c['id']}'),
                            label: MicoCountryTile.nameOf(c),
                            flag: c,
                            selected: selected != null && selected['id'] == c['id'],
                            onTap: () => _pick(c),
                          ),
                      ]),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _Title extends StatelessWidget {
  const _Title(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.only(bottom: HomeLooksSpace.eight.h),
        child: Text(text, style: TextStyle(color: AppRole.textPrimary, fontSize: HomeLooksFont.seventeen.sp, fontWeight: FontWeight.w700)),
      );
}

class _Chip extends StatelessWidget {
  const _Chip({super.key, required this.label, required this.selected, required this.onTap, this.flag});

  final String label;
  final bool selected;
  final VoidCallback onTap;

  /// The country whose flag leads the chip (the plain values of the `country.picker` list); null: no flag.
  final Map<String, Object?>? flag;

  @override
  Widget build(BuildContext context) {
    final ink = selected ? AppRole.accent : AppRole.textPrimary;
    return Semantics(
      button: true,
      selected: selected,
      label: label,
      excludeSemantics: true,
      child: InkWell(
        borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r),
        onTap: onTap,
        child: Container(
          height: SnapyGlobalSheet.chipHeight.h,
          padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.twelve.w),
          decoration: BoxDecoration(
            color: selected ? AppRole.accent.withValues(alpha: 0.12) : AppRole.border.withValues(alpha: 0.25),
            border: Border.all(color: selected ? AppRole.accent : AppRole.border),
            borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r),
          ),
          child: Row(mainAxisSize: MainAxisSize.min, children: [
            if (flag != null) ...[
              SizedBox(
                width: 24.w,
                height: 18.h,
                child: PlaceView('user.flag', args: {'iso': flag!['iso'], 'photo': flag!['photo'], 'width': 24.w, 'height': 18.h, 'radius': 3.r, 'cover': true, 'ignoreHidden': true}),
              ),
              SizedBox(width: HomeLooksSpace.six.w),
            ],
            ConstrainedBox(
              constraints: BoxConstraints(maxWidth: 140.w),
              child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: ink, fontSize: HomeLooksFont.thirteen.sp, fontWeight: selected ? FontWeight.w700 : FontWeight.w500)),
            ),
          ]),
        ),
      ),
    );
  }
}

import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/shared/countries_wait.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';

/// The countries the rooms home filters by: the country tab of the home and the globe of the header-tabs look open it. The list is the
/// profile feature's world list (the `country.picker` place, as the V-One theme's Global sheet reads it): a pick selects that country there and asks
/// the home for its rooms. [withGlobal] leads with "Global", which clears the pick (a look whose list without a country is every room); without
/// it the tab's own country (`mine`) is the one marked while nothing is picked.
Future<void> showRoomCountrySheet(BuildContext context, {HomeBloc? bloc, bool withGlobal = false}) => showAppBottomSheet<void>(
      context,
      title: HomeLooksStrings.globalCountryRegion.tr(),
      height: MediaQuery.sizeOf(context).height * RoomCountrySheet.heightFraction,
      child: RoomCountrySheet(bloc: bloc, withGlobal: withGlobal),
    );

class RoomCountrySheet extends StatefulWidget {
  const RoomCountrySheet({super.key, this.bloc, this.withGlobal = false});

  /// The home's bloc: the rooms of the picked country are asked of it (null: the app's one).
  final HomeBloc? bloc;
  final bool withGlobal;

  static const double heightFraction = 0.7;

  @override
  State<RoomCountrySheet> createState() => _RoomCountrySheetState();
}

class _RoomCountrySheetState extends State<RoomCountrySheet> {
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

  static String _nameOf(Map<String, Object?> c) => AppLanguage.pickLocalized(c['name']?.toString(), c['nameEn']?.toString());

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<Map<String, Object?>?>(
      valueListenable: PlaceValue.listenable<Map<String, Object?>>('country.picker', 'selected'),
      builder: (context, selected, _) => ValueListenableBuilder<List<Map<String, Object?>>>(
        valueListenable: PlaceValue.list<Map<String, Object?>>('country.picker', 'items'),
        builder: (context, items, _) {
          if (items.isEmpty) return const CountriesWait();
          final countries = [
            for (final c in items)
              if (!isExcludedRegion(iso: c['iso']?.toString(), name: c['name']?.toString(), nameEn: c['nameEn']?.toString())) c,
          ];
          final markedId = selected?['id'] ?? (widget.withGlobal ? null : PlaceValue.map('country.picker', 'mine')['id']);
          final lead = widget.withGlobal ? 1 : 0;
          return ListView.builder(
            key: const ValueKey('room_country_sheet'),
            itemCount: lead + countries.length,
            itemBuilder: (context, index) {
              if (index < lead) {
                return AppListRow(
                  key: const ValueKey('room_country_global'),
                  icon: Icons.public,
                  title: HomeLooksStrings.global.tr(),
                  chevron: false,
                  trailing: selected == null ? Icon(Icons.check, color: AppRole.accentEdge) : null,
                  onTap: () => _pick(null),
                );
              }
              final c = countries[index - lead];
              return AppListRow(
                key: ValueKey('room_country_${c['id']}'),
                leading: PlaceView('user.flag', args: {'iso': c['iso'], 'photo': c['photo'], 'width': 27.w, 'height': 18.h, 'radius': 3.r, 'cover': true, 'ignoreHidden': true}),
                title: _nameOf(c),
                chevron: false,
                trailing: markedId != null && markedId == c['id'] ? Icon(Icons.check, color: AppRole.accentEdge) : null,
                onTap: () => _pick(c),
              );
            },
          );
        },
      ),
    );
  }
}

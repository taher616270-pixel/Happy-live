import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/core/base/theme_palette.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/room/data/room_active_countries_remote.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/domain/use_case/fetch_rooms_uc.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';
import 'package:general/src/features/room/presentation/home_rooms/enter_audio_room.dart';
import 'package:general/src/features/room/room_params.dart';

/// The Country tab of the Naddy Star theme's home: a strip of the countries that have an open room now (the user's own first, chosen when it is there), an arrow that opens the whole list as a
/// three-column panel over the page («البلد الموصى به»), and under the strip the rooms of the chosen country as square cards, two to a row. The countries are the server's active list
/// (`room-countries?with_rooms=1`: Arabic names, biggest first, without the excluded region); the rooms are the server's own country filter on the rooms list, paged as the home pages them.
class NuoCountryTab extends StatefulWidget {
  const NuoCountryTab({super.key, this.countries, this.loadRooms});

  /// The countries of the answer; a test hands them in (null = ask the server).
  final Future<List<ActiveCountry>> Function()? countries;

  /// One page of the rooms of a country (`countryId`, `page`); a test hands it in (null = the rooms list use case).
  final Future<({List<RoomEntity> rooms, int lastPage})> Function(int countryId, int page)? loadRooms;

  static const double chipHeight = 36;
  static const double chipSide = 14;
  static const double chipGap = 8;
  static const double arrowSide = 34;
  static const double panelColumns = 3;
  static const double cardGap = 12;

  @override
  State<NuoCountryTab> createState() => _NuoCountryTabState();
}

class _NuoCountryTabState extends State<NuoCountryTab> with AutomaticKeepAliveClientMixin {
  List<ActiveCountry> _countries = const [];
  bool _countriesLoading = true;
  bool _countriesFailed = false;
  int? _selected;
  bool _open = false;

  final List<RoomEntity> _rooms = [];
  final ScrollController _scroll = ScrollController();
  bool _roomsLoading = false;
  bool _roomsFailed = false;
  bool _paging = false;
  int _page = 1;
  int _lastPage = 1;
  int _ask = 0;

  @override
  bool get wantKeepAlive => true;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(() => handleScrollListener(controller: _scroll, currentPage: _page, lastPage: _lastPage, fun: () => _loadRooms(first: false)));
    _loadCountries();
  }

  @override
  void dispose() {
    _scroll.dispose();
    super.dispose();
  }

  int? get _mine {
    final id = PlaceValue.map('country.picker', 'mine')['id'];
    return id is int ? id : int.tryParse('$id');
  }

  Future<void> _loadCountries() async {
    setState(() {
      _countriesLoading = true;
      _countriesFailed = false;
    });
    try {
      final list = await (widget.countries ?? RoomActiveCountriesApi().fetch)();
      if (!mounted) return;
      final mine = _mine;
      // the user's own country comes first and is the chosen one when it has rooms open; with none of it, the biggest (the server's first)
      final ordered = [
        for (final c in list)
          if (c.id == mine) c,
        for (final c in list)
          if (c.id != mine) c,
      ];
      setState(() {
        _countries = ordered;
        _countriesLoading = false;
        _selected = ordered.isEmpty ? null : ordered.first.id;
      });
      if (_selected != null) _loadRooms(first: true);
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _countriesLoading = false;
        _countriesFailed = true;
      });
    }
  }

  Future<({List<RoomEntity> rooms, int lastPage})> _fetch(int countryId, int page) async {
    final custom = widget.loadRooms;
    if (custom != null) return custom(countryId, page);
    final result = await di<FetchRoomsUC>()(RoomsParameterUC(type: TypeGetRooms.popular, countryId: countryId, currentPage: page));
    return result.fold(
      (failure) => throw failure,
      (response) => (rooms: List<RoomEntity>.of(response.data ?? const <RoomEntity>[]), lastPage: response.paginates?.lastPage ?? page),
    );
  }

  Future<void> _loadRooms({required bool first}) async {
    final country = _selected;
    if (country == null || (!first && (_paging || _roomsLoading))) return;
    final ask = first ? ++_ask : _ask;
    final page = first ? 1 : _page + 1;
    setState(() {
      _roomsFailed = false;
      if (first) {
        _rooms.clear();
        _roomsLoading = true;
      } else {
        _paging = true;
      }
    });
    try {
      final got = await _fetch(country, page);
      // a slower answer of a country left behind must not land in the chosen one's list
      if (!mounted || ask != _ask) return;
      setState(() {
        _rooms.addAll(got.rooms);
        _page = page;
        _lastPage = got.lastPage;
        _roomsLoading = false;
        _paging = false;
      });
    } catch (_) {
      if (!mounted || ask != _ask) return;
      setState(() {
        _roomsLoading = false;
        _paging = false;
        _roomsFailed = _rooms.isEmpty;
      });
    }
  }

  void _choose(ActiveCountry country) {
    final changed = _selected != country.id;
    setState(() {
      _selected = country.id;
      _open = false;
    });
    if (changed) _loadRooms(first: true);
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    final c = paletteHomeColors();
    if (_countriesLoading) return const Center(key: ValueKey('nuo_country_loading'), child: AppLoading.inline());
    if (_countriesFailed) return AppErrorView(key: const ValueKey('nuo_country_error'), onRetry: _loadCountries);
    if (_countries.isEmpty) {
      return AppEmptyState(key: const ValueKey('nuo_country_none'), title: HomeLooksStrings.noRoomsInCountryTitle.tr(), message: HomeLooksStrings.noRoomsInCountryMessage.tr());
    }
    return Stack(
      children: [
        Column(
          children: [
            _Strip(countries: _countries, selected: _selected, open: _open, onPick: _choose, onToggle: () => setState(() => _open = !_open), colors: c),
            Expanded(child: _body(c)),
          ],
        ),
        if (_open) ...[
          Positioned.fill(
            top: NuoCountryTab.chipHeight.h + 2 * HomeLooksSpace.eight.h,
            child: GestureDetector(key: const ValueKey('nuo_country_scrim'), behavior: HitTestBehavior.opaque, onTap: () => setState(() => _open = false), child: ColoredBox(color: AppRole.shadow(138 / 255))),
          ),
          PositionedDirectional(top: 0, start: 0, end: 0, child: _Panel(countries: _countries, selected: _selected, onPick: _choose, onClose: () => setState(() => _open = false), colors: c)),
        ],
      ],
    );
  }

  Widget _body(ThemeColors c) {
    if (_roomsLoading) return const Center(key: ValueKey('nuo_country_rooms_loading'), child: AppLoading.inline());
    if (_roomsFailed) return AppErrorView(key: const ValueKey('nuo_country_rooms_error'), onRetry: () => _loadRooms(first: true));
    if (_rooms.isEmpty) {
      return AppEmptyState(key: const ValueKey('nuo_country_empty'), title: HomeLooksStrings.noRoomsInCountryTitle.tr(), message: HomeLooksStrings.noRoomsInCountryMessage.tr());
    }
    return RefreshIndicatorWidget(
      onRefresh: () => _loadRooms(first: true),
      child: GridView.builder(
        key: const ValueKey('nuo_country_rooms'),
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: EdgeInsets.fromLTRB(HomeLooksSpace.twelve.w, HomeLooksSpace.twelve.h, HomeLooksSpace.twelve.w, HomeLooksSpace.ninety.h),
        gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 2, crossAxisSpacing: NuoCountryTab.cardGap.w, mainAxisSpacing: NuoCountryTab.cardGap.h, childAspectRatio: 0.88),
        itemCount: _rooms.length,
        itemBuilder: (context, index) => RepaintBoundary(child: _RoomCard(key: ValueKey('nuo_country_room_${_rooms[index].id}'), room: _rooms[index], colors: c)),
      ),
    );
  }
}

/// A country's flag and name on a chip: the chosen one in the palette's accent (the gold), the rest on the row colour.
class _CountryChip extends StatelessWidget {
  const _CountryChip({required this.country, required this.on, required this.onTap, required this.colors, this.flag = false});

  final ActiveCountry country;
  final bool on;
  final VoidCallback onTap;
  final ThemeColors colors;

  /// Whether the flag is drawn before the name (the panel's chips have it; the strip's are the name alone, as the reference).
  final bool flag;

  @override
  Widget build(BuildContext context) => InkWell(
        key: ValueKey('nuo_country_chip_${country.id}'),
        borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r),
        onTap: onTap,
        child: Container(
          height: NuoCountryTab.chipHeight.h,
          padding: EdgeInsets.symmetric(horizontal: (flag ? HomeLooksSpace.eight : NuoCountryTab.chipSide).w),
          alignment: Alignment.center,
          decoration: BoxDecoration(color: on ? colors.accent : colors.row, borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r)),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (flag) ...[
                PlaceView('user.flag', args: {'iso': country.iso, 'photo': country.flag, 'width': 22.0, 'height': 15.0, 'radius': 3.0, 'cover': true, 'ignoreHidden': true}),
                SizedBox(width: HomeLooksSpace.eight.w),
              ],
              Flexible(child: Text(country.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: on ? colors.onAccent : colors.ink, fontSize: (flag ? HomeLooksFont.fourteen : HomeLooksFont.fifteen).sp, fontWeight: FontWeight.w700))),
            ],
          ),
        ),
      );
}

class _ArrowButton extends StatelessWidget {
  const _ArrowButton({required this.up, required this.onTap, required this.colors});

  final bool up;
  final VoidCallback onTap;
  final ThemeColors colors;

  @override
  Widget build(BuildContext context) => Semantics(
        button: true,
        child: InkWell(
          key: const ValueKey('nuo_country_arrow'),
          borderRadius: BorderRadius.circular(HomeLooksRadius.ten.r),
          onTap: onTap,
          child: Container(
            width: NuoCountryTab.arrowSide.w,
            height: NuoCountryTab.arrowSide.w,
            decoration: BoxDecoration(color: colors.accent, borderRadius: BorderRadius.circular(HomeLooksRadius.ten.r)),
            child: Icon(up ? Icons.arrow_drop_up_rounded : Icons.arrow_drop_down_rounded, color: colors.onAccent, size: 40.sp),
          ),
        ),
      );
}

/// The strip: the countries one after another to swipe along, the arrow at the end.
class _Strip extends StatelessWidget {
  const _Strip({required this.countries, required this.selected, required this.open, required this.onPick, required this.onToggle, required this.colors});

  final List<ActiveCountry> countries;
  final int? selected;
  final bool open;
  final ValueChanged<ActiveCountry> onPick;
  final VoidCallback onToggle;
  final ThemeColors colors;

  @override
  Widget build(BuildContext context) => Padding(
        padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.eight.w, vertical: HomeLooksSpace.eight.h),
        child: SizedBox(
          height: NuoCountryTab.chipHeight.h,
          child: Row(
            children: [
              Expanded(
                child: ListView.separated(
                  key: const ValueKey('nuo_country_strip'),
                  scrollDirection: Axis.horizontal,
                  itemCount: countries.length,
                  separatorBuilder: (_, __) => SizedBox(width: NuoCountryTab.chipGap.w),
                  itemBuilder: (context, i) => _CountryChip(country: countries[i], on: countries[i].id == selected, onTap: () => onPick(countries[i]), colors: colors),
                ),
              ),
              SizedBox(width: NuoCountryTab.chipGap.w),
              _ArrowButton(up: open, onTap: onToggle, colors: colors),
            ],
          ),
        ),
      );
}

/// The opened list: the title «البلد الموصى به» and the arrow up, then every country as a flag-and-name chip, three to a row; the page is dark under it until it is closed or a country is picked.
class _Panel extends StatelessWidget {
  const _Panel({required this.countries, required this.selected, required this.onPick, required this.onClose, required this.colors});

  final List<ActiveCountry> countries;
  final int? selected;
  final ValueChanged<ActiveCountry> onPick;
  final VoidCallback onClose;
  final ThemeColors colors;

  @override
  Widget build(BuildContext context) => Container(
        key: const ValueKey('nuo_country_panel'),
        constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.5),
        color: colors.page,
        padding: EdgeInsets.fromLTRB(HomeLooksSpace.eight.w, HomeLooksSpace.eight.h, HomeLooksSpace.eight.w, HomeLooksSpace.twelve.h),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            SizedBox(
              height: NuoCountryTab.chipHeight.h,
              child: Row(
                children: [
                  Expanded(child: Text(HomeLooksStrings.nuoRecommendedCountry.tr(), style: TextStyle(color: colors.ink, fontSize: HomeLooksFont.sixteen.sp))),
                  _ArrowButton(up: true, onTap: onClose, colors: colors),
                ],
              ),
            ),
            SizedBox(height: HomeLooksSpace.eight.h),
            Flexible(
              child: GridView.builder(
                key: const ValueKey('nuo_country_panel_grid'),
                shrinkWrap: true,
                padding: EdgeInsets.zero,
                gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
                  crossAxisCount: NuoCountryTab.panelColumns.toInt(),
                  crossAxisSpacing: NuoCountryTab.chipGap.w,
                  mainAxisSpacing: NuoCountryTab.chipGap.h,
                  mainAxisExtent: NuoCountryTab.chipHeight.h,
                ),
                itemCount: countries.length,
                itemBuilder: (context, i) => _CountryChip(country: countries[i], on: countries[i].id == selected, onTap: () => onPick(countries[i]), colors: colors, flag: true),
              ),
            ),
          ],
        ),
      );
}

/// A room as a square card: the picture with the people in the room at its corner, and under it the country flag and the name.
class _RoomCard extends StatelessWidget {
  const _RoomCard({super.key, required this.room, required this.colors});

  final RoomEntity room;
  final ThemeColors colors;

  @override
  Widget build(BuildContext context) => MultiTapCard(
        onTap: () => enterAudioRoom(context, room),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Expanded(
              child: Stack(
                fit: StackFit.expand,
                children: [
                  ClipRRect(
                    borderRadius: BorderRadius.circular(HomeLooksRadius.eighteen.r),
                    child: ImageViewWidget(url: (room.cover ?? '').isNotEmpty ? room.cover! : room.ownerImage ?? '', boxFit: BoxFit.cover, displayName: room.name ?? ''),
                  ),
                  PositionedDirectional(
                    start: HomeLooksSpace.eight.w,
                    bottom: HomeLooksSpace.eight.h,
                    child: Container(
                      key: ValueKey('nuo_country_viewers_${room.id}'),
                      padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.six.w, vertical: HomeLooksSpace.two.h),
                      decoration: BoxDecoration(color: AppRole.shadow(140 / 255), borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r)),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text('${room.visitorsCount ?? 0}', style: TextStyle(color: AppRole.onAccent, fontSize: HomeLooksFont.twelve.sp, fontWeight: FontWeight.w700)),
                          SizedBox(width: HomeLooksSpace.three.w),
                          Icon(Icons.bar_chart_rounded, color: AppRole.onAccent, size: 14.sp),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
            SizedBox(height: HomeLooksSpace.six.h),
            Row(
              children: [
                PlaceView('user.flag', args: {...room.countryFlagArgs, 'width': 22.0, 'height': 16.0, 'padEnd': 6.w}),
                Flexible(child: Text(room.name ?? '', maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: colors.ink, fontSize: HomeLooksFont.fourteen.sp, fontWeight: FontWeight.w700))),
              ],
            ),
          ],
        ),
      );
}

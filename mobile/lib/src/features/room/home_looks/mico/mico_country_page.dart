import 'package:general/src/core/base/handle_return.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/domain/use_case/fetch_rooms_uc.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_backdrop.dart';
import 'package:general/src/features/room/home_looks/mico/mico_band.dart';
import 'package:general/src/features/room/home_looks/mico/mico_explore_body.dart';
import 'package:general/src/features/room/home_looks/mico/mico_header_bar.dart';
import 'package:general/src/features/room/home_looks/mico/mico_lives_body.dart';
import 'package:general/src/features/room/home_looks/mico/mico_room_row.dart';
import 'package:general/src/features/room/room_params.dart';

/// The page of one country, opened from its tile on the Explore tab: the header on the band (the back arrow, the flag and the name) and the
/// country's voice rooms as the mico rows under it. The rooms are the server's own country filter (`country_id`) on the rooms list, paged as the
/// home pages them; nothing is filtered in the app.
///
/// The header is drawn at once from the tile's values, before any request. While the live feature is open the header has a second row with two
/// tabs (the voice rooms, the live streams of the country: the live feature's own country slice); with it closed the page is the rooms alone.
class MicoCountryPage extends StatefulWidget {
  const MicoCountryPage({super.key, required this.country});

  /// The plain values of the tile: `id`, `name`, `nameEn`, `iso`, `photo`.
  final Map<String, Object?> country;

  static const double rowHeight = 48;
  static const double backCell = 44;
  static const double backIcon = 24;
  static const double flagWidth = 26;
  static const double flagHeight = 19;
  static const double flagRadius = 3;
  static const double flagGap = 8;
  static const double nameSize = 20;
  static const double sideAir = 4;
  static const double listTop = 6;
  static const int skeletonRows = 6;
  static const double skeletonCover = 72;
  static const double skeletonRadius = 14;
  static const double skeletonSide = 12;
  static const double tabsSide = 16;

  @override
  State<MicoCountryPage> createState() => _MicoCountryPageState();
}

class _MicoCountryPageState extends State<MicoCountryPage> with SingleTickerProviderStateMixin {
  final List<RoomEntity> _rooms = [];
  final ScrollController _scroll = ScrollController();
  bool _loading = true;
  bool _failed = false;
  bool _paging = false;
  int _page = 1;
  int _lastPage = 1;

  int? get _countryId => widget.country['id'] is int ? widget.country['id'] as int : int.tryParse('${widget.country['id'] ?? ''}');

  /// The country's live streams, in the mico grid; null when the live feature is closed (then there is one list and no tab row).
  late final Widget? _live = MicoLivesBody.slice('country', countryId: _countryId);
  late final TabController _tabs;

  @override
  void initState() {
    super.initState();
    _tabs = TabController(length: _live == null ? 1 : 2, vsync: this);
    _scroll.addListener(_onScroll);
    _load(first: true);
  }

  void _onScroll() => handleScrollListener(controller: _scroll, currentPage: _page, lastPage: _lastPage, fun: () => _load(first: false));

  Future<void> _load({required bool first}) async {
    if (_paging) return;
    final page = first ? 1 : _page + 1;
    setState(() {
      _failed = false;
      if (first) {
        _loading = true;
      } else {
        _paging = true;
      }
    });
    final result = await di<FetchRoomsUC>()(RoomsParameterUC(type: TypeGetRooms.popular, countryId: _countryId, currentPage: page));
    if (!mounted) return;
    result.fold(
      (_) => setState(() {
        _loading = false;
        _paging = false;
        _failed = _rooms.isEmpty;
      }),
      (response) => setState(() {
        if (first) _rooms.clear();
        _rooms.addAll(response.data ?? const <RoomEntity>[]);
        _page = page;
        _lastPage = response.paginates?.lastPage ?? page;
        _loading = false;
        _paging = false;
      }),
    );
  }

  @override
  void dispose() {
    _scroll
      ..removeListener(_onScroll)
      ..dispose();
    _tabs.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final headerHeight = MediaQuery.paddingOf(context).top + (_live == null ? 1 : 2) * MicoCountryPage.rowHeight.h;
    final name = MicoCountryTile.nameOf(widget.country);
    final ink = MicoBand.ink;
    return MicoBackdrop(
      solidUntil: headerHeight,
      child: AppScaffold(
        showAppBar: false,
        backgroundColor: ColorManager.transparent,
        body: Column(
          children: [
            SizedBox(
              height: headerHeight,
              child: Padding(
                padding: EdgeInsets.only(top: MediaQuery.paddingOf(context).top),
                child: Column(children: [
                  SizedBox(
                    height: MicoCountryPage.rowHeight.h,
                    child: Row(
                  children: [
                    SizedBox(width: MicoCountryPage.sideAir.w),
                    InkResponse(
                      key: const ValueKey('mico_country_back'),
                      onTap: () => Navigator.of(context).maybePop(),
                      child: SizedBox(
                        width: MicoCountryPage.backCell.w,
                        height: MicoCountryPage.backCell.h,
                        child: Icon(Icons.arrow_back, color: ink, size: MicoCountryPage.backIcon.h, shadows: MicoBand.shadows, textDirection: Directionality.of(context)),
                      ),
                    ),
                    SizedBox(
                      width: MicoCountryPage.flagWidth.w,
                      height: MicoCountryPage.flagHeight.h,
                      child: PlaceView('user.flag', args: {
                        'iso': widget.country['iso'],
                        'photo': widget.country['photo'],
                        'width': MicoCountryPage.flagWidth.w,
                        'height': MicoCountryPage.flagHeight.h,
                        'radius': MicoCountryPage.flagRadius.r,
                        'cover': true,
                        'ignoreHidden': true,
                      }),
                    ),
                    SizedBox(width: MicoCountryPage.flagGap.w),
                    Expanded(
                      child: Text(
                        name,
                        key: const ValueKey('mico_country_title'),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(color: ink, fontSize: MicoCountryPage.nameSize.sp, fontWeight: FontWeight.w800, shadows: MicoBand.shadows),
                      ),
                    ),
                  ],
                ),
                  ),
                  if (_live != null)
                    SizedBox(
                      height: MicoCountryPage.rowHeight.h,
                      child: Padding(
                        padding: EdgeInsetsDirectional.symmetric(horizontal: MicoCountryPage.tabsSide.w),
                        child: MicoTabStrip(controller: _tabs, labels: [HomeLooksStrings.voiceRoomsTab.tr(), HomeLooksStrings.liveTab.tr()], ink: ink, idle: MicoBand.fadedInk),
                      ),
                    ),
                ]),
              ),
            ),
            Expanded(child: _live == null ? _body() : AppTabPages(controller: _tabs, children: [_body(), _live])),
          ],
        ),
      ),
    );
  }

  Widget _body() {
    if (_loading) return _skeleton();
    if (_failed) {
      return AppErrorView(key: const ValueKey('mico_country_error'), onRetry: () => _load(first: true));
    }
    if (_rooms.isEmpty) {
      return AppEmptyState(
        key: const ValueKey('mico_country_empty'),
        title: HomeLooksStrings.noRoomsInCountryTitle.tr(),
        message: HomeLooksStrings.noRoomsInCountryMessage.tr(),
      );
    }
    return RefreshIndicatorWidget(
      onRefresh: () => _load(first: true),
      child: ListView.builder(
        key: const ValueKey('mico_country_rooms'),
        controller: _scroll,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: EdgeInsets.only(top: MicoCountryPage.listTop.h, bottom: HomeLooksSpace.ninety.h),
        itemCount: _rooms.length + (_paging ? 1 : 0),
        itemBuilder: (context, index) => index >= _rooms.length
            ? const AppLoading.inline()
            : RepaintBoundary(child: MicoRoomRow(key: ValueKey('mico_country_room_${_rooms[index].id}'), roomEntity: _rooms[index])),
      ),
    );
  }

  Widget _skeleton() => ListView.builder(
        key: const ValueKey('mico_country_loading'),
        physics: const NeverScrollableScrollPhysics(),
        padding: EdgeInsets.only(top: MicoCountryPage.listTop.h),
        itemCount: MicoCountryPage.skeletonRows,
        itemBuilder: (context, _) => Padding(
          padding: EdgeInsetsDirectional.only(start: MicoCountryPage.skeletonSide.w, end: MicoCountryPage.skeletonSide.w, bottom: MicoRoomRow.gapBelow.h),
          child: AppSkeleton(height: MicoCountryPage.skeletonCover, radius: MicoCountryPage.skeletonRadius),
        ),
      );
}

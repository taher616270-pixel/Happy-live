import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_trending_body.dart';
import 'package:general/src/features/room/home_looks/nuo/nuo_rank_cards.dart';
import 'package:general/src/features/room/home_looks/nuo/nuo_room_podium.dart';
import 'package:general/src/features/room/home_looks/nuo/nuo_room_row.dart';
import 'package:general/src/features/room/home_looks/shared/palette_home_colors.dart';
import 'package:general/src/features/room/presentation/home_rooms/bloc/home_bloc.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The two lists of the Party tab: the rooms as the list comes (popular) and the rooms created in the last week (new, the server's `last_create`).
enum NuoPartyOrder { popular, fresh }

/// The Party tab of the Naddy Star theme's home: under the banner the three ranking cards and the two filter chips (Popular with its flame, New), then the rooms as rows, the first three of them
/// wearing the gold, blue and bronze frames. The rooms, the request state, the country filter and the refresh are the other homes' ([MicoTrendingBody]); the chip is the page's own choice of order.
class NuoPartyTab extends StatefulWidget {
  const NuoPartyTab({super.key, required this.bloc});

  final HomeBloc bloc;

  @override
  State<NuoPartyTab> createState() => _NuoPartyTabState();
}

class _NuoPartyTabState extends State<NuoPartyTab> {
  NuoPartyOrder _order = NuoPartyOrder.popular;
  bool _lastCreateListener = false;

  /// The new rooms are the server's list (created in the last week, set in the panel): asked when the chip is first chosen, paged by its own scroll controller.
  void _pick(NuoPartyOrder order) {
    if (order == NuoPartyOrder.fresh) {
      if (!widget.bloc.state.reqStateLastCreate.isLoaded) widget.bloc.add(const FetchLastCreateRoomsEvent(isLastCreateLoading: true, isFirstPage: true));
      if (!_lastCreateListener) {
        _lastCreateListener = true;
        widget.bloc.add(const LastCreateLAddListenerEvent());
      }
    }
    setState(() => _order = order);
  }

  @override
  void dispose() {
    if (_lastCreateListener) widget.bloc.add(const LastCreateRemoveListenerEvent());
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => MicoTrendingBody(
        bloc: widget.bloc,
        // the banner as wide as the rows (the banner the same size as the cards)
        bannerSide: NuoRoomRow.side,
        extraTop: Column(
          children: [
            const NuoRankCards(),
            _Chips(order: _order, onPick: _pick),
            NuoRoomPodium(bloc: widget.bloc, newRooms: _order == NuoPartyOrder.fresh),
          ],
        ),
        newRooms: _order == NuoPartyOrder.fresh,
        // the first three are the podium above (side by side, in their frames); the rows begin after them
        rowBuilder: (room, index) => index < NuoRoomPodium.places ? const SizedBox.shrink() : NuoRoomRow(key: ValueKey('nuo_room_${room.id}'), roomEntity: room),
      );
}

class _Chips extends StatelessWidget {
  const _Chips({required this.order, required this.onPick});

  final NuoPartyOrder order;
  final ValueChanged<NuoPartyOrder> onPick;

  @override
  Widget build(BuildContext context) {
    final c = paletteHomeColors();
    Widget chip(NuoPartyOrder value, String label, {Widget? lead}) {
      final on = order == value;
      return Padding(
        padding: EdgeInsetsDirectional.only(end: HomeLooksSpace.eight.w),
        child: InkWell(
          key: ValueKey('nuo_chip_${value.name}'),
          borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r),
          onTap: () => onPick(value),
          child: Container(
            padding: EdgeInsets.symmetric(horizontal: HomeLooksSpace.twelve.w, vertical: HomeLooksSpace.six.h),
            decoration: BoxDecoration(color: on ? c.accent : c.row, borderRadius: BorderRadius.circular(HomeLooksRadius.twenty.r)),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (lead != null) ...[lead, SizedBox(width: HomeLooksSpace.four.w)],
                Text(label.tr(), style: TextStyle(color: on ? c.onAccent : c.ink, fontSize: HomeLooksFont.thirteen.sp, fontWeight: FontWeight.w700)),
              ],
            ),
          ),
        ),
      );
    }

    return Padding(
      padding: EdgeInsetsDirectional.only(start: HomeLooksSpace.ten.w, top: HomeLooksSpace.two.h, bottom: HomeLooksSpace.four.h),
      child: Align(
        alignment: AlignmentDirectional.centerStart,
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            chip(
              NuoPartyOrder.popular,
              HomeLooksStrings.nuoPopular,
              lead: Image.asset(RoomAssets.naddyFlame, width: 16.h, height: 16.h, errorBuilder: (_, __, ___) => const SizedBox.shrink()),
            ),
            chip(NuoPartyOrder.fresh, HomeLooksStrings.nuoNew),
          ],
        ),
      ),
    );
  }
}

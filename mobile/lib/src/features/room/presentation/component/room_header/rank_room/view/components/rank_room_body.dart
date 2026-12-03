part of 'package:general/src/features/room/presentation/component/room_header/rank_room/view/rank_room_page.dart';

class _RankingRoomBody extends StatelessWidget {
  final TabController headerTabController;
  final TabController outerTabController;
  final EnterRoomModel roomData;
  final RoomTopBoard? dayUsersRank;
  final RequestState dayState;
  final RoomTopBoard? weekUsersRank;
  final RequestState weekState;
  final RoomTopBoard? monthUsersRank;
  final RequestState monthState;
  final int index;

  const _RankingRoomBody({
    required this.roomData,
    required this.headerTabController,
    required this.outerTabController,
    required this.dayUsersRank,
    required this.dayState,
    required this.weekUsersRank,
    required this.weekState,
    required this.monthUsersRank,
    required this.monthState,
    required this.index,
  });

  @override
  Widget build(BuildContext context) {
    return Column(
      children: [
        _TabBarBody(
          controller: headerTabController,
          index: index,
        ),
        _UsersBody(
          dataController: headerTabController,
          roomModel: roomData,
          dayState: dayState,
          dayUsersRank: dayUsersRank,
          weekState: weekState,
          weekUsersRank: weekUsersRank,
          monthState: monthState,
          monthUsersRank: monthUsersRank,
          outerTabController: outerTabController,
        ),
      ],
    );
  }
}

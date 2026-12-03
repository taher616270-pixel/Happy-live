import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/engine/models/enter_room_model.dart';
import 'package:general/src/features/room/presentation/share/bloc/share_room_bloc.dart';
import 'package:general/src/features/room/presentation/share/bloc/share_room_event.dart';
import 'package:general/src/features/room/presentation/share/bloc/share_room_state.dart';
import 'package:general/src/components/person_look/user_info_row.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_bloc.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_events.dart';
import 'package:general/src/features/user_search/presentation/search_screen/bloc/search_manager/search_states.dart';

part 'components/room_friends_card.dart';
part 'components/room_select_all_friends.dart';
part 'components/room_friends_search_bar.dart';

class ShareRoomInternalScreen extends StatefulWidget {
  const ShareRoomInternalScreen({super.key, required this.roomEntity});
  final EnterRoomModel? roomEntity;

  @override
  State<ShareRoomInternalScreen> createState() =>
      _ShareRoomInternalScreenState();
}

class _ShareRoomInternalScreenState extends State<ShareRoomInternalScreen> {
  @override
  void initState() {
    // The friends list the screen draws: warm it up when the screen opens (the
    // share sheet used to do it on tap, which tied the sheet to the search bloc).
    di<SearchBloc>().add(
      SearchEvent(
        scope: 'user-friends',
        page: '1',
        keyWord: ' ',
        loading: di<SearchBloc>().state.reqState == RequestState.loaded
            ? false
            : null,
      ),
    );
    _shareKey().then((key) {
      if (!mounted) return;
      di<ShareRoomBloc>().add(InitializeShareRoom(secretKey: key ?? "-"));
    });
    super.initState();
  }

  @override
  Widget build(BuildContext context) {
    return BlocBuilder<ShareRoomBloc, ShareRoomState>(
      bloc: di<ShareRoomBloc>(),
      buildWhen: (prev, curr) => prev.searchController != curr.searchController || prev.secretKey != curr.secretKey || prev.idsAndBool != curr.idsAndBool || prev.selectAll != curr.selectAll || prev.selectedIds != curr.selectedIds,
      builder: (context, shareState) {
        return AppScaffold(
          resizeToAvoidBottomInset: false,
          appBar: AppBarWidget(
            title: RoomStrings.friends.tr(),
            titleStyle: context.titleLarge.w600
                .size(16)
                .colorExt(PinnedColors.textPrimary),
            iconColor: PinnedColors.textPrimary,
          ),
          body: SafeArea(
            child: BlocBuilder<SearchBloc, SearchStates>(
                      bloc: di<SearchBloc>(),
                      buildWhen: (prev, curr) => prev.reqState != curr.reqState || prev.data != curr.data,
                      builder: (context, state) {
                        return Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            _RoomFriendsSearchBar(
                              searchController: shareState.searchController,
                            ),
                            AppSpace.md.hBox,
                            Padding(
                              padding: context.paddingOnly(start: 20),
                              child: Text(
                                RoomStrings.friends.tr(),
                                style: context.bodyMedium
                                    .colorExt(PinnedColors.textPrimary)
                                    .size(15)
                                    .bold,
                              ),
                            ),
                            AppAsyncView(
                              accentColor: PinnedColors.gold,
                              reqState: state.reqState,
                              title: RoomStrings.noFriends.tr(),
                              subTitle: RoomStrings.subtitleFriend.tr(),
                              onTap: () {
                                di<SearchBloc>().add(
                                  const SearchEvent(
                                    keyWord: ' ',
                                    scope: 'user-friends',
                                    page: '1',
                                  ),
                                );
                              },
                              child: Expanded(
                                child: _RoomFriendsCard(
                                  users: state.data?.users ?? [],
                                  room: widget.roomEntity!,
                                  idsAndBool: shareState.idsAndBool,
                                  selectAll: shareState.selectAll,
                                  selectedIds: shareState.selectedIds,
                                ),
                              ),
                            ),
                          ],
                        );
                      }),
            ),
          bottomNavigationBar: Container(
            color: ColorManager.white,
            child: _RoomSelectAllFriends(
              room: widget.roomEntity!,
              idsAndBool: shareState.idsAndBool,
              selectAll: shareState.selectAll,
              selectedIds: shareState.selectedIds,
            ),
          ),
        );
      },
    );
  }
}

/// The key every share wire carries: the answer of the `share.key` action (null when nobody answers or the read failed).
Future<String?> _shareKey() async {
  try {
    return (await Places.call('share.key', const <String, Object?>{}))?['key'] as String?;
  } catch (_) {
    return null;
  }
}

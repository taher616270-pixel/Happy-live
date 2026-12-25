import 'package:general/src/components/utd_stream/broadcast_feed.dart';
import 'package:general/src/components/utd_stream/start_live_port.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/domain/entities/room_entity.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_grid.dart';
import 'package:general/src/features/room/room_card_looks.dart';

/// The mico look of a list tab of the home (today the Live tab's): the tab's body at the mico side padding with the room card of the card
/// look and the mico empty state. [tabId] is the tab the home hands in. The data and the tap are the tab's feature's.
class MicoLivesBody extends StatelessWidget {
  const MicoLivesBody({super.key, this.tabId = 'live'});

  final String tabId;

  @override
  Widget build(BuildContext context) => homeTabBody(tabId, context, args) ?? const SizedBox.shrink();

  /// A slice of the live streams (the Follow and Trend tabs, a country page) in this look's grid; null when the live feature is closed.
  static Widget? slice(String slice, {int? countryId}) => Places.entries(_slicePlace).isEmpty || !_isOpen()
      ? null
      : PlaceView(_slicePlace, args: {'slice': slice, 'countryId': countryId, 'body': args}, key: ValueKey('mico_slice_${slice}_$countryId'));

  /// The paged list of a slice of the live streams as data (the Trend tab draws the streams as tiles of its own grid, after the audio rooms); null when the live feature
  /// is closed or its place has no list. The caller owns it and calls [MicoLiveFeed.dispose].
  static MicoLiveFeed? feedOf(String slice) {
    if (!_isOpen()) return null;
    for (final entry in Places.entries(_slicePlace)) {
      final open = entry.get<Map<String, Object?>? Function(Map<String, Object?>)>('list');
      final list = open?.call({'slice': slice});
      if (list != null) return MicoLiveFeed._(list);
    }
    return null;
  }

  static const String _slicePlace = 'live.slice';

  static bool _isOpen() => Places.entries(_slicePlace).any((e) => (e.get<bool Function()>('open') ?? () => true)());

  /// How the live grid draws: the mico side padding, the room card of the card look and the mico empty state.
  static final HomeTabBodyArgs args = HomeTabBodyArgs(
    horizontalPadding: MicoGrid.side,
    buildCard: (room, index, onTap) => RoomsCard(
      key: ValueKey('mico_live_${RoomEntity.ofItem(room).id}'),
      roomEntity: RoomEntity.ofItem(room),
      onTap: onTap,
      rank: index + 1,
    ),
    emptyState: (context) => Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.xxl.w, vertical: HomeLooksSpace.sixty.h),
      child: Column(
        children: [
          Icon(Icons.podcasts, size: 56.sp, color: AppRole.accent),
          SizedBox(height: HomeLooksSpace.eighteen.h),
          Text(
            HomeLooksStrings.noLiveBroadcastsTitle.tr(),
            textAlign: TextAlign.center,
            style: TextStyle(color: AppRole.textPrimary, fontWeight: FontWeight.w700, fontSize: HomeLooksFont.seventeen.sp),
          ),
          SizedBox(height: AppSpace.sm.h),
          Text(
            HomeLooksStrings.noLiveBroadcastsSubtitle.tr(),
            textAlign: TextAlign.center,
            style: TextStyle(color: AppRole.textSecondary, fontSize: HomeLooksFont.thirteen.sp),
          ),
          SizedBox(height: HomeLooksSpace.twentyTwo.h),
          const _GoLiveCta(),
        ],
      ),
    ),
  );
}

/// A paged list of live streams from the `live.slice` place: the cards in the room-card shape, the next page and a refresh. The stream opens through the `room.enter` place.
class MicoLiveFeed {
  MicoLiveFeed._(Map<String, Object?> list)
      : state = list['state']! as ValueListenable<BroadcastFeedState>,
        refresh = list['refresh']! as Future<void> Function(),
        loadMore = list['loadMore']! as Future<void> Function(),
        dispose = list['dispose']! as void Function();

  final ValueListenable<BroadcastFeedState> state;
  final Future<void> Function() refresh;
  final Future<void> Function() loadMore;
  final void Function() dispose;

  /// Opens a card of the Trend grid as what it is: a voice room (`streamType` `audio`, listed while the panel's switch says so) as a room with its own json,
  /// a stream as a viewer of the stream. Nothing while the user's own data has not loaded, as the live feature's own list does.
  static void enter(BuildContext context, Map<String, Object?> room) {
    if (!di<FetchUserDataBloc>().state.reqState.isLoaded) return;
    if (room['streamType'] == 'audio') {
      Places.call('room.enter', {'context': context, 'roomJson': room['roomJson'], 'isLive': false});
    } else {
      Places.call('room.enter', {'context': context, 'room': room, 'isLive': true});
    }
  }
}

/// "Go live now": the same offer and entry point as the other homes' empty state, only the pill is mico's (accent to its edge, the ink the
/// panel gives text over the accent). Absent when the live feature is not installed.
class _GoLiveCta extends StatelessWidget {
  const _GoLiveCta();

  @override
  Widget build(BuildContext context) {
    if (!StartLivePort.available) return const SizedBox.shrink();
    return GestureDetector(
      onTap: () => StartLivePort.start(context),
      child: Container(
        key: const ValueKey('mico_go_live'),
        height: 46.h,
        width: 200.w,
        decoration: BoxDecoration(
          gradient: LinearGradient(
            colors: [AppRole.accent, AppRole.primaryEdge],
            begin: AlignmentDirectional.centerStart,
            end: AlignmentDirectional.centerEnd,
          ),
          borderRadius: BorderRadius.circular(HomeLooksRadius.twentyThree.r),
          boxShadow: [BoxShadow(color: AppRole.accent.withValues(alpha: 0.35), blurRadius: 16, offset: const Offset(0, 6))],
        ),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.videocam_rounded, color: AppRole.onAccent, size: 20.sp),
            SizedBox(width: AppSpace.sm.w),
            Text(
              HomeLooksStrings.goLiveNowLabel.tr(),
              style: TextStyle(color: AppRole.onAccent, fontWeight: FontWeight.w700, fontSize: HomeLooksFont.fourteen.sp),
            ),
          ],
        ),
      ),
    );
  }
}

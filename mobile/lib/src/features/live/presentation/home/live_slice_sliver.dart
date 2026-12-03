import 'package:flutter/scheduler.dart';
import 'package:general/src/components/utd_stream/broadcast_feed.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/live/live_slice.dart';
import 'package:general/src/features/live/presentation/home/live_no_streams_now.dart';
import 'package:general/src/features/live/presentation/home/live_stream_card.dart';
import 'package:general/src/features/live/presentation/home/live_stream_list.dart';

/// One slice of the live list as a SLIVER ([LiveSlices.sliver]) for a page that owns the scroll (a home that puts the banner, the rooms
/// and the broadcasts in one grid): the cards of the slice, two to a row, on the slice's own paged list. It has no scroll view, no pull
/// to refresh and no spinner row of its own: the page scrolls, and the next page is asked for when the last cards are built.
/// [limit] keeps the first cards only (a section of the page) and then never pages.
class LiveSliceSliver extends StatefulWidget {
  const LiveSliceSliver({super.key, required this.slice, required this.args, this.countryId, this.limit});

  final LiveSlice slice;
  final int? countryId;
  final HomeTabBodyArgs args;
  final int? limit;

  @override
  State<LiveSliceSliver> createState() => _LiveSliceSliverState();
}

class _LiveSliceSliverState extends State<LiveSliceSliver> {
  late final LiveStreamList? _list = LiveSlices.of(widget.slice, countryId: widget.countryId);

  @override
  void initState() {
    super.initState();
    _list?.refresh();
  }

  @override
  void dispose() {
    _list?.dispose();
    super.dispose();
  }

  static final _gridDelegate = SliverGridDelegateWithFixedCrossAxisCount(
    crossAxisCount: 2,
    mainAxisSpacing: 10.h,
    crossAxisSpacing: 10.w,
    childAspectRatio: 0.75,
  );

  void _enter(BuildContext context, Map<String, Object?> room) {
    if (!di<FetchUserDataBloc>().state.reqState.isLoaded) return;
    Places.call('room.enter', {'context': context, 'room': room, 'isLive': true});
  }

  @override
  Widget build(BuildContext context) {
    final list = _list;
    // the live feature closed under the page: the empty state, never a crash
    if (list == null) return SliverToBoxAdapter(child: (widget.args.emptyState ?? (_) => const LiveNoStreamsNow())(context));

    return ValueListenableBuilder<BroadcastFeedState>(
      valueListenable: list.state,
      builder: (context, feed, _) {
        var rooms = feed.items.cast<Map<String, Object?>>();
        final limit = widget.limit;
        if (limit != null && rooms.length > limit) rooms = rooms.sublist(0, limit);
        if (rooms.isEmpty) {
          if (feed.request.isLoading) return const SliverToBoxAdapter(child: AppLoading.inline());
          return SliverToBoxAdapter(child: (widget.args.emptyState ?? (_) => const LiveNoStreamsNow())(context));
        }
        return SliverPadding(
          padding: context.paddingSymmetric(horizontal: widget.args.horizontalPadding),
          sliver: SliverGrid.builder(
            itemCount: rooms.length,
            gridDelegate: _gridDelegate,
            itemBuilder: (context, index) {
              if (limit == null && index >= rooms.length - 4) {
                SchedulerBinding.instance.addPostFrameCallback((_) => list.loadMore());
              }
              final room = rooms[index];
              return RepaintBoundary(
                child: LiveStreamCard(key: ValueKey('live_card_${room['id']}'), room: room, onTap: () => _enter(context, room)),
              );
            },
          ),
        );
      },
    );
  }
}

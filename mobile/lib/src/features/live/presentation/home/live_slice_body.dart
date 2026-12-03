import 'package:flutter/rendering.dart' show ScrollCacheExtent;
import 'package:general/src/components/utd_stream/broadcast_feed.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';
import 'package:general/src/features/live/live_slice.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/presentation/home/live_no_streams_now.dart';
import 'package:general/src/features/live/presentation/home/live_stream_card.dart';
import 'package:general/src/features/live/presentation/home/live_stream_list.dart';

/// One slice of the live list ([LiveSlices.body]): the same big-cover grid as the Live tab, on the slice's own paged list; tapping a card enters the stream.
class LiveSliceBody extends StatefulWidget {
  const LiveSliceBody({super.key, required this.slice, required this.args, this.countryId});

  final LiveSlice slice;
  final int? countryId;
  final HomeTabBodyArgs args;

  @override
  State<LiveSliceBody> createState() => _LiveSliceBodyState();
}

class _LiveSliceBodyState extends State<LiveSliceBody> with AutomaticKeepAliveClientMixin {
  final ScrollController _scroll = ScrollController();
  late final LiveStreamList? _list = LiveSlices.of(widget.slice, countryId: widget.countryId);

  @override
  bool get wantKeepAlive => true;

  @override
  void initState() {
    super.initState();
    _list?.refresh();
    _scroll.addListener(() {
      if (_scroll.hasClients && _scroll.position.pixels == _scroll.position.maxScrollExtent) _list?.loadMore();
    });
  }

  @override
  void dispose() {
    _scroll.dispose();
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
    super.build(context);
    final list = _list;
    // the live feature closed under the tab: an empty state, never a crash
    if (list == null) return (widget.args.emptyState ?? (_) => const LiveNoStreamsNow())(context);

    return ValueListenableBuilder<BroadcastFeedState>(
      valueListenable: list.state,
      builder: (context, feed, _) {
        final rooms = feed.items.cast<Map<String, Object?>>();

        return RefreshIndicatorWidget(
          onRefresh: list.refresh,
          child: CustomScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
            controller: _scroll,
            scrollCacheExtent: const ScrollCacheExtent.pixels(250),
            slivers: [
              if (feed.request.isLoading || feed.request.isError)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: context.paddingSymmetric(horizontal: AppSpace.md),
                    child: AppAsyncView(
                      reqState: feed.request,
                      title: LiveStrings.noRooms.tr(),
                      subTitle: LiveStrings.noRoomsMsg.tr(),
                      onTap: list.refresh,
                      childEmpty: const SizedBox(),
                      child: const SizedBox.shrink(),
                    ),
                  ),
                ),
              if (rooms.isEmpty && (feed.request.isLoaded || feed.request.isEmpty))
                SliverToBoxAdapter(child: (widget.args.emptyState ?? (_) => const LiveNoStreamsNow())(context)),
              if (rooms.isNotEmpty && feed.request.isLoaded)
                SliverPadding(
                  padding: context.paddingSymmetric(horizontal: widget.args.horizontalPadding),
                  sliver: SliverGrid.builder(
                    itemCount: rooms.length,
                    gridDelegate: _gridDelegate,
                    itemBuilder: (context, index) {
                      final room = rooms[index];
                      return RepaintBoundary(
                        child: LiveStreamCard(key: ValueKey('live_card_${room['id']}'), room: room, onTap: () => _enter(context, room)),
                      );
                    },
                  ),
                ),
              SliverToBoxAdapter(
                child: ValueListenableBuilder<bool>(
                  valueListenable: list.paginating,
                  builder: (_, on, __) => on ? const AppLoading.inline() : const SizedBox.shrink(),
                ),
              ),
              SliverToBoxAdapter(child: AppSpace.hero.hBox),
            ],
          ),
        );
      },
    );
  }
}

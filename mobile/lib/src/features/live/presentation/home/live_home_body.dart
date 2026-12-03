import 'package:general/src/features/live/live_looks.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/base/places.dart';
import 'package:flutter/rendering.dart' show ScrollCacheExtent;

import 'package:general/src/components/utd_stream/broadcast_feed.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/presentation/home/live_list_warmup.dart';
import 'package:general/src/features/live/presentation/home/live_no_streams_now.dart';
import 'package:general/src/features/live/presentation/home/live_stream_list.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

/// The "Live" surface of every skin: the streams on air as a big-cover grid, under the banners the panel points at the Live
/// placement. Tapping a card ENTERS the stream. The list, its paging and its refresh are [LiveStreamList]'s; the skin hands in
/// its padding, its card and (if it has one) its empty state through [HomeTabBodyArgs].
class LiveHomeBody extends StatefulWidget {
  const LiveHomeBody({super.key, required this.args});

  final HomeTabBodyArgs args;

  @override
  State<LiveHomeBody> createState() => _LiveHomeBodyState();
}

/// The place of the banner strip over the list of broadcasts: the name the live feature announces to the banners on the server (`StripPlaces`).
const String liveListBannerPlace = 'live_list';

class _LiveHomeBodyState extends State<LiveHomeBody> with AutomaticKeepAliveClientMixin {
  final ScrollController _scroll = ScrollController();
  final LiveStreamList _list = di<LiveStreamList>();

  @override
  bool get wantKeepAlive => true;

  @override
  void initState() {
    super.initState();
    if (!_list.state.value.request.isLoaded) _list.refresh();
    _scroll.addListener(_onScroll);
    // after the first frame: the list is drawn first, the connection is warmed beside it
    WidgetsBinding.instance.addPostFrameCallback((_) => warmWhenShown());
  }

  /// Warms the connection, unless the list left the screen before its first frame was out.
  @visibleForTesting
  void warmWhenShown() {
    if (mounted) LiveListWarmup.start();
  }

  @override
  void dispose() {
    LiveListWarmup.stop();
    _scroll.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (!_scroll.hasClients) return;
    if (_scroll.position.pixels == _scroll.position.maxScrollExtent) _list.loadMore();
  }

  static final _gridDelegate = SliverGridDelegateWithFixedCrossAxisCount(
    crossAxisCount: 2,
    mainAxisSpacing: 10.h,
    crossAxisSpacing: 10.w,
    childAspectRatio: 0.75,
  );

  void _enter(BuildContext context, Map<String, Object?> room) {
    if (!di<FetchUserDataBloc>().state.reqState.isLoaded) return;
    // a voice room on the page opens as a voice room, a stream as a stream
    if (room['streamType'] == 'audio') {
      Places.call('room.enter', {'context': context, 'roomJson': room['roomJson'], 'isLive': false});
    } else {
      Places.call('room.enter', {'context': context, 'room': room, 'isLive': true});
    }
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);

    return LiveListLookBuilder(builder: (context, look) => ValueListenableBuilder<BroadcastFeedState>(
      valueListenable: _list.state,
      builder: (context, feed, _) {
        final rooms = feed.items.cast<Map<String, Object?>>();
        final count = rooms.length;

        return RefreshIndicatorWidget(
          // the list again, and the banners of its strip (the banners feature fills the place; closed or not installed, nothing happens)
          onRefresh: () {
            PlaceActions.fire('banners.load', {'place': liveListBannerPlace, 'isLoading': false});
            LiveListWarmup.start();
            return _list.refresh();
          },
          child: CustomScrollView(
            physics: const AlwaysScrollableScrollPhysics(),
            controller: _scroll,
            scrollCacheExtent: const ScrollCacheExtent.pixels(250),
            slivers: [
              // the strip keeps its own side margin (16): nothing is added around it here
              const SliverToBoxAdapter(child: PlaceView('banners.strip', args: {'place': liveListBannerPlace})),
              if (feed.request.isLoading || feed.request.isError)
                SliverToBoxAdapter(
                  child: Padding(
                    padding: context.paddingSymmetric(horizontal: AppSpace.md),
                    child: AppAsyncView(
                      reqState: feed.request,
                      title: LiveStrings.noRooms.tr(),
                      subTitle: LiveStrings.noRoomsMsg.tr(),
                      onTap: _list.refresh,
                      childEmpty: const SizedBox(),
                      child: const SizedBox.shrink(),
                    ),
                  ),
                ),

              // No broadcasts right now: invite the user to be the FIRST host instead of a blank page.
              if (count == 0 && (feed.request.isLoaded || feed.request.isEmpty))
                SliverToBoxAdapter(
                  child: (look.emptyState ?? widget.args.emptyState ?? (_) => const LiveNoStreamsNow())(context),
                ),

              // ALWAYS the big-cover grid, never the audio list: a lives list is cover cards.
              if (count > 0 && feed.request.isLoaded)
                SliverPadding(
                  padding: context.paddingSymmetric(horizontal: look.horizontalPadding ?? widget.args.horizontalPadding),
                  sliver: SliverGrid.builder(
                    itemCount: count,
                    gridDelegate: _gridDelegate,
                    itemBuilder: (context, index) {
                      final room = rooms[index];
                      return RepaintBoundary(
                        child: (widget.args.buildCard?.call(room, index, () => _enter(context, room)) ?? const SizedBox.shrink()),
                      );
                    },
                  ),
                ),

              SliverToBoxAdapter(
                child: ValueListenableBuilder<bool>(
                  valueListenable: _list.paginating,
                  builder: (_, on, __) => on ? const AppLoading.inline() : const SizedBox.shrink(),
                ),
              ),

              SliverToBoxAdapter(child: AppSpace.hero.hBox),
            ],
          ),
        );
      },
    ));
  }
}

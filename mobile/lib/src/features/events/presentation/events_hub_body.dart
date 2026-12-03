import 'dart:async';

import 'package:general/src/components/web_view/open_event_page.dart';
import 'package:general/src/core/base/slots.dart' show HomeTabBodyArgs;
import 'package:general/src/core/index.dart';
import 'package:general/src/features/events/data/event_hub_item.dart';
import 'package:general/src/features/events/events_assets.dart';
import 'package:general/src/features/events/events_strings.dart';
import 'package:general/src/features/events/presentation/event_countdown.dart';
import 'package:general/src/features/events/presentation/events_hub.dart';

/// The picture of each kind of event on its card (the 3D icons of the app); a kind with none is drawn with the generic events icon.
String eventArtFor(String type) => switch (type) {
      'weekly_star' => EventsAssets.ranking,
      'charge_event' => EventsAssets.rewards,
      'weekly_cp' => EventsAssets.cp,
      'pk' || 'pk_event' => EventsAssets.pk,
      _ => EventsAssets.events,
    };

/// The "Events" tab of the home: one column of wide cards grouped live, upcoming, ended (the app scales by width, so a tablet gets the same column, larger). A card opens the event's
/// page. The list is [EventsHub]'s; this draws it, runs the countdown clock and moves a card between groups when its time passes.
class EventsHubBody extends StatefulWidget {
  const EventsHubBody({super.key, required this.args, required this.hub, this.now});

  final HomeTabBodyArgs args;
  final EventsHub hub;

  /// The clock (a test hands in its own).
  final DateTime Function()? now;

  @override
  State<EventsHubBody> createState() => _EventsHubBodyState();
}

class _EventsHubBodyState extends State<EventsHubBody> with AutomaticKeepAliveClientMixin {
  Timer? _clock;
  int _failuresSeen = 0;

  @override
  bool get wantKeepAlive => true;

  DateTime get _now => widget.now?.call() ?? DateTime.now();

  @override
  void initState() {
    super.initState();
    _failuresSeen = widget.hub.refreshFailed.value;
    widget.hub.refreshFailed.addListener(_onRefreshFailed);
    if (widget.hub.state.value.request == RequestState.idle) widget.hub.refresh();
    _schedule();
  }

  @override
  void dispose() {
    _clock?.cancel();
    widget.hub.refreshFailed.removeListener(_onRefreshFailed);
    super.dispose();
  }

  void _onRefreshFailed() {
    if (!mounted || widget.hub.refreshFailed.value == _failuresSeen) return;
    _failuresSeen = widget.hub.refreshFailed.value;
    AppToast.error(context, EventsStrings.couldNotLoad.tr());
  }

  /// One tick a minute, one a second while a card is within the last minute of its state; nothing redraws while the tab is off screen.
  void _schedule() {
    _clock?.cancel();
    final now = _now;
    final close = widget.hub.state.value.items.any((e) {
      final s = e.stateAt(now);
      final edge = s == EventHubState.live ? e.endsAt : (s == EventHubState.upcoming ? e.startsAt : null);
      return edge != null && edge.difference(now) < const Duration(minutes: 1);
    });
    _clock = Timer(close ? const Duration(seconds: 1) : const Duration(seconds: 30), () {
      if (!mounted) return;
      if (TickerMode.valuesOf(context).enabled) setState(() {});
      _schedule();
    });
  }

  @override
  Widget build(BuildContext context) {
    super.build(context);
    return ValueListenableBuilder<EventsHubState>(
      valueListenable: widget.hub.state,
      builder: (context, feed, _) {
        final request = feed.request;
        if (request == RequestState.idle || request == RequestState.loading) return _skeletons(context);
        if (request == RequestState.error || request == RequestState.offline) {
          return AppPullable(
            onRefresh: widget.hub.refresh,
            child: AppErrorView(message: EventsStrings.couldNotLoad, offline: request == RequestState.offline, onRetry: widget.hub.refresh),
          );
        }
        if (feed.items.isEmpty) {
          return AppPullable(
            onRefresh: widget.hub.refresh,
            child: const AppEmptyState(title: EventsStrings.noEvents, message: EventsStrings.noEventsMsg),
          );
        }
        return _list(context, feed.items);
      },
    );
  }

  Widget _skeletons(BuildContext context) {
    return ListView(
      physics: const NeverScrollableScrollPhysics(),
      padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.xs.h, AppSpace.lg.w, AppSpace.lg.h),
      children: [
        for (var i = 0; i < 4; i++) ...[
          const AppEventCardSkeleton(),
          SizedBox(height: AppSpace.md.h),
        ],
      ],
    );
  }

  Widget _list(BuildContext context, List<EventHubItem> items) {
    final now = _now;
    final groups = groupEvents(items, now);
    final slivers = <Widget>[];
    for (final state in EventHubState.values) {
      final group = groups[state]!;
      if (group.isEmpty) continue;
      slivers.add(SliverToBoxAdapter(
        child: Padding(
          padding: context.paddingOnly(top: AppSpace.lg, bottom: AppSpace.sm),
          child: Text(_sectionTitle(state).tr(), style: AppText.caption(context, color: AppRole.textSecondary)),
        ),
      ));
      Widget card(EventHubItem e) => _card(context, e, state, now);
      slivers.add(SliverList.separated(
        itemCount: group.length,
        separatorBuilder: (_, __) => SizedBox(height: AppSpace.md.h),
        itemBuilder: (_, i) => card(group[i]),
      ));
    }
    return RefreshIndicatorWidget(
      onRefresh: widget.hub.refresh,
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverPadding(
            padding: EdgeInsets.fromLTRB(AppSpace.lg.w, AppSpace.xs.h, AppSpace.lg.w, AppSpace.lg.h),
            sliver: SliverMainAxisGroup(slivers: slivers),
          ),
          SliverToBoxAdapter(child: AppSpace.hero.hBox),
        ],
      ),
    );
  }

  Widget _card(BuildContext context, EventHubItem e, EventHubState state, DateTime now) {
    return AppEventCard(
      key: ValueKey('event-card-${e.type}'),
      title: e.title,
      subtitle: e.subtitle,
      art: Image.asset(eventArtFor(e.type), fit: BoxFit.contain),
      state: switch (state) {
        EventHubState.live => AppEventCardState.running,
        EventHubState.upcoming => AppEventCardState.upcoming,
        EventHubState.ended => AppEventCardState.ended,
      },
      stateLabel: switch (state) {
        EventHubState.live => EventsStrings.stateLive.tr(),
        EventHubState.upcoming => EventsStrings.stateUpcoming.tr(),
        EventHubState.ended => EventsStrings.stateEnded.tr(),
      },
      countdown: eventCountdown(e, state, now, locale: AppLanguage.code),
      onTap: () => openEventPage(context, e.url),
    );
  }

  static String _sectionTitle(EventHubState s) => switch (s) {
        EventHubState.live => EventsStrings.sectionLive,
        EventHubState.upcoming => EventsStrings.sectionUpcoming,
        EventHubState.ended => EventsStrings.sectionEnded,
      };
}

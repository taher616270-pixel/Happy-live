import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/live/data/live_room_api.dart';
import 'package:general/src/features/live/live_config.dart';
import 'package:general/src/features/live/presentation/home/live_country_list.dart';
import 'package:general/src/features/live/presentation/home/live_slice_body.dart';
import 'package:general/src/features/live/presentation/home/live_stream_card.dart';
import 'package:general/src/features/live/presentation/home/live_slice_sliver.dart';
import 'package:general/src/features/live/presentation/home/live_stream_list.dart';
import 'package:general/src/core/index.dart';

/// A slice of the live streams on air that a home draws as its own tab: [follow] the people the reader follows (empty while the
/// server does not have the follows), [trend] the most watched now, [country] the streams of the hosts of one country.
enum LiveSlice { follow, trend, country }

/// What other features take from the broadcast for a slice, without knowing anything of it: the data ([of]) or the drawn grid ([body]).
abstract final class LiveSlices {
  /// A fresh paged list of [slice] ([countryId] for [LiveSlice.country]): `state` (cards in the room-card shape), `refresh()`, `loadMore()`.
  /// The caller owns it. Null when the live feature is closed.
  static LiveStreamList? of(LiveSlice slice, {int? countryId}) {
    if (!liveEnabled.value) return null;
    assert(slice != LiveSlice.country || countryId != null, 'the country slice needs a countryId');
    return LiveStreamList(di<LiveRoomApi>(), slice: slice, countryId: countryId);
  }

  /// The slice as a two-column grid of the live card (the host's name, the viewers and the host's country flag: [LiveStreamCard]; the card of [args] is not used), paged and refreshable. [args] gives the padding and the empty state.
  /// Null when the live feature is closed.
  static Widget? body(LiveSlice slice, HomeTabBodyArgs args, {int? countryId}) {
    if (!liveEnabled.value) return null;
    return LiveSliceBody(key: ValueKey('live_slice_${slice.name}_$countryId'), slice: slice, countryId: countryId, args: args);
  }

  /// The slice as a SLIVER of the live cards ([LiveStreamCard]; the card of [args] is not used), two to a row, for a page that owns the scroll (no scroll view, no pull to refresh; the next
  /// page is asked for as the last cards are built). [limit] keeps the first cards only. Null when the live feature is closed.
  static Widget? sliver(LiveSlice slice, HomeTabBodyArgs args, {int? countryId, int? limit}) {
    if (!liveEnabled.value) return null;
    return LiveSliceSliver(key: ValueKey('live_slice_sliver_${slice.name}_$countryId'), slice: slice, countryId: countryId, args: args, limit: limit);
  }
}

/// The home's "Global" list (`live.countries`): the countries with a stream on air now. The entry's `builder` (`Widget Function(BuildContext, Map args)`) draws the list
/// for a sheet; the place is absent without the live feature, and the list says so when none is on air.
const String liveCountriesPlace = 'live.countries';

PlaceEntry liveCountriesEntry() => PlaceEntry(id: 'live', feature: 'live', data: {
      'open': () => liveEnabled.value,
      'builder': (BuildContext context, Map<String, Object?> args) => liveEnabled.value ? const LiveCountryList() : const SizedBox.shrink(),
    });

/// The place other features read a slice of the broadcast by (`live.slice`): `builder` draws it as a grid with its own scroll (args `slice` = the
/// [LiveSlice] name, `countryId`, `body` = the caller's [HomeTabBodyArgs]); `sliver` draws it as a sliver for a page that owns the scroll (the same
/// args, and `limit` = how many cards); `list` gives the paged data list as plain values (args `slice`, `countryId`; answer null while live is closed, else `state` (a ValueListenable of the feed: cards in the room-card shape), `refresh`, `loadMore` and `dispose`, which the caller owns and calls). It draws nothing while the live feature is closed, and the place is absent without the feature.
const String liveSlicePlace = 'live.slice';

/// The card of one stream on the home's lists (the host's name, the viewers, the host's country flag), for a home that draws the streams as tiles of its own grid: the place's `card` key, `Widget Function(Map room, VoidCallback onTap)` (`room` = a card of the `list` feed). The grids of `builder` and `sliver` use it already.

PlaceEntry liveSliceEntry() => PlaceEntry(id: 'live', feature: 'live', data: {
      'open': () => liveEnabled.value,
      'card': (Map<String, Object?> room, VoidCallback onTap) => LiveStreamCard(key: ValueKey('live_card_${room['id']}'), room: room, onTap: onTap),
      'builder': (BuildContext context, Map<String, Object?> args) =>
          LiveSlices.body(LiveSlice.values.byName(args['slice']! as String), args['body']! as HomeTabBodyArgs, countryId: args['countryId'] as int?) ?? const SizedBox.shrink(),
      'sliver': (BuildContext context, Map<String, Object?> args) =>
          LiveSlices.sliver(LiveSlice.values.byName(args['slice']! as String), args['body']! as HomeTabBodyArgs, countryId: args['countryId'] as int?, limit: args['limit'] as int?) ??
          const SliverToBoxAdapter(child: SizedBox.shrink()),
      'list': (Map<String, Object?> args) {
        final list = LiveSlices.of(LiveSlice.values.byName(args['slice']! as String), countryId: args['countryId'] as int?);
        if (list == null) return null;
        return <String, Object?>{'state': list.state, 'refresh': list.refresh, 'loadMore': list.loadMore, 'dispose': list.dispose};
      },
    });

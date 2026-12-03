import 'package:flutter/foundation.dart';

import 'package:general/src/components/utd_stream/broadcast_feed.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/data/live_room_api.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/live_slice.dart';

/// The name of the streams-only list the PK sheet and the exit panel read ([BroadcastFeed]); the plain [LiveStreamList] of the container is the broadcast page's own, which may list the voice rooms too.
const String liveFeedListName = 'live_feed';

/// One home card from a live `StreamResource` (`stream_id`, `title`, `viewers_total`...): the skins draw streams on the room card,
/// so the stream's own keys are laid on the card's fields here and nowhere else.
Map<String, Object?> roomCardFromStream(StreamModel s) => <String, Object?>{
      'id': s.streamId,
      'name': s.title,
      'cover': s.cover,
      'roomDescription': s.intro,
      'visitorsCount': s.viewersTotal,
      'isHot': s.hot,
      'ownerId': s.ownerId,
      'ownerName': s.ownerName,
      'ownerImage': s.ownerImage,
      'ownerCountryId': s.extras?['owner_country_id'] is int ? s.extras!['owner_country_id'] : null,
      'isLive': s.isLive,
      'streamType': 'live',
      'visitorsImages': const <String>[],
      'achievementImages': const <String>[],
    };

/// One home card from a voice room as the server sent it (`GET rooms`): the same card fields as a stream's, `streamType` `audio` and the room's own
/// json under `roomJson` (what the room entry takes). A room whose type is `live` (an old broadcast row) is not a voice room and gives null.
Map<String, Object?>? roomCardFromVoiceRoom(Map<String, dynamic> j) {
  if (j['stream_type'] == 'live' || j['id'] is! int) return null;
  final country = j['country'];
  final countryId = country is Map && country['id'] is int && country['id'] != 0 ? country['id'] as int : null;
  int number(Object? v) => v is int ? v : int.tryParse('${v ?? ''}') ?? 0;
  return <String, Object?>{
    'id': j['id'],
    'name': (j['name'] ?? '').toString(),
    'cover': (j['cover'] ?? '').toString(),
    'roomDescription': (j['room_description'] ?? '').toString(),
    'visitorsCount': number(j['visitors_count']),
    'isHot': number(j['is_hot']),
    'ownerId': j['owner_id'],
    'ownerName': (j['owner_name'] ?? '').toString(),
    'ownerImage': (j['owner_image'] ?? '').toString(),
    'ownerCountryId': countryId,
    'isLive': false,
    'streamType': 'audio',
    'roomJson': j,
    'visitorsImages': const <String>[],
    'achievementImages': const <String>[],
  };
}

/// The streams on air (`GET live/streams`), paged. The home's Live tab, the standalone Live screen, the room's exit panel and the PK
/// invite sheet all read this one list ([BroadcastFeed]); the tab body asks for the next page when it is scrolled to the end.
class LiveStreamList implements BroadcastFeedSource {
  LiveStreamList(this._api, {this.slice, this.countryId, this.withVoiceRooms = false});

  final LiveRoomApi _api;

  /// Null = the home's own list (the server's order, 15 to a page); else the slice this list holds (30 to a page).
  final LiveSlice? slice;
  final int? countryId;

  /// True only for the list of the broadcast page itself: when the panel's switch says so (`GET live/streams/options`), the voice rooms that are on now are
  /// listed beside the streams (one of each in turn) and a card's `streamType` says which it is. The list the PK sheet and the exit panel read stays streams only.
  final bool withVoiceRooms;

  bool _roomsOn = false;

  final ValueNotifier<BroadcastFeedState> _state = ValueNotifier(const BroadcastFeedState());

  /// True while a next page is on its way (the body draws a spinner under the grid).
  final ValueNotifier<bool> paginating = ValueNotifier(false);

  int _page = 1;
  int _lastPage = -1;
  bool _busy = false;
  bool _disposed = false;

  @override
  ValueListenable<BroadcastFeedState> get state => _state;

  bool get hasMore => _lastPage > _page;

  /// First page again. The list on screen stays while it loads (a pull to refresh); an empty list shows the spinner.
  @override
  Future<void> refresh() async {
    if (_disposed) return;
    if (_busy) return;
    if (_state.value.items.isEmpty) {
      _state.value = const BroadcastFeedState(request: RequestState.loading);
    }
    await _fetch(1);
  }

  /// Frees the notifiers of a list its owner made (a slice's); the home's own list lives as long as the app.
  void dispose() {
    _disposed = true;
    _state.dispose();
    paginating.dispose();
  }

  /// The next page, when there is one.
  Future<void> loadMore() async {
    if (_disposed) return;
    if (_busy || !hasMore) return;
    paginating.value = true;
    await _fetch(_page + 1);
  }

  /// The voice rooms of [page], when this list lists them and the panel says so (asked again on every first page). Rooms that do not come leave the streams as they are.
  Future<({List<Map<String, Object?>> cards, int lastPage})> _voiceRoomsOfPage(int page) async {
    const none = (cards: <Map<String, Object?>>[], lastPage: -1);
    if (!withVoiceRooms || slice != null) return none;
    if (page == 1) _roomsOn = await _api.showVoiceRooms();
    if (!_roomsOn) return none;
    final result = await _api.voiceRooms(page: page);
    return result.fold((_) => none, (response) {
      final cards = (response.data ?? const <Map<String, dynamic>>[]).map(roomCardFromVoiceRoom).whereType<Map<String, Object?>>().toList();
      return (cards: cards, lastPage: response.paginates?.lastPage ?? -1);
    });
  }

  /// One stream, one room, in turn; what is left of the longer one follows.
  List<Map<String, Object?>> _interleave(List<Map<String, Object?>> streams, List<Map<String, Object?>> rooms) {
    if (rooms.isEmpty) return streams;
    final out = <Map<String, Object?>>[];
    for (var i = 0; i < streams.length || i < rooms.length; i++) {
      if (i < streams.length) out.add(streams[i]);
      if (i < rooms.length) out.add(rooms[i]);
    }
    return out;
  }

  Future<void> _fetch(int page) async {
    _busy = true;
    try {
      final result = slice == null ? await _api.streams(page: page) : await _api.slice(slice!, page: page, countryId: countryId);
      if (_disposed) return;
      final rooms = await _voiceRoomsOfPage(page);
      if (_disposed) return;
      result.fold(
        (failure) => _state.value = BroadcastFeedState(items: _state.value.items, request: handleErrorResponse(failure)),
        (response) {
          final fresh = _interleave((response.data ?? const <StreamModel>[]).map(roomCardFromStream).toList(), rooms.cards);
          final items = handlePaginationResponse<Object>(
            result: fresh,
            currentList: _state.value.items,
            currentPage: page,
          );
          _page = page;
          final streamsLast = response.paginates?.lastPage ?? -1;
          _lastPage = rooms.lastPage > streamsLast ? rooms.lastPage : streamsLast;
          _state.value = BroadcastFeedState(items: items, request: handleLoadedResponse<List<Object>>(items));
        },
      );
    } catch (_) {
      if (!_disposed) _state.value = BroadcastFeedState(items: _state.value.items, request: RequestState.error);
    } finally {
      _busy = false;
      if (!_disposed) paginating.value = false;
    }
  }
}

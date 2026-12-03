import 'package:general/src/core/index.dart';
import 'package:general/src/features/events/data/event_hub_item.dart';
import 'package:general/src/features/events/data/events_hub_repository.dart';

/// What the events tab shows: the request and the cards of the last answer.
class EventsHubState {
  const EventsHubState({this.request = RequestState.idle, this.items = const []});

  final RequestState request;
  final List<EventHubItem> items;
}

/// The events tab's list. A refresh that fails with cards on screen keeps them and says so ([refreshFailed]); the first load that fails
/// is the error panel.
class EventsHub {
  EventsHub(this._repo);

  final EventsHubRepository _repo;
  final ValueNotifier<EventsHubState> state = ValueNotifier(const EventsHubState());

  /// Counts the refreshes that failed under cards already on screen, so the screen can tell the person once per failure.
  final ValueNotifier<int> refreshFailed = ValueNotifier(0);

  bool _busy = false;

  Future<void> refresh() async {
    if (_busy) return;
    _busy = true;
    final hadCards = state.value.items.isNotEmpty;
    if (!hadCards) state.value = const EventsHubState(request: RequestState.loading);
    try {
      final result = await _repo.fetch();
      result.fold(
        (failure) {
          if (hadCards) {
            refreshFailed.value++;
          } else {
            state.value = EventsHubState(request: handleErrorResponse(failure));
          }
        },
        (items) => state.value = EventsHubState(request: handleLoadedResponse<List<EventHubItem>>(items), items: items),
      );
    } finally {
      _busy = false;
    }
  }

  /// Back to the first-open state (the account changed): the next open loads again.
  void reset() => state.value = const EventsHubState();

  void dispose() {
    state.dispose();
    refreshFailed.dispose();
  }
}

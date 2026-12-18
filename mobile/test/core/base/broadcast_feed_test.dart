import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/broadcast_feed.dart';
import 'package:general/src/core/constants/enums.dart';

class _Source implements BroadcastFeedSource {
  _Source(this.items);
  final List<Object> items;
  int refreshed = 0;
  late final ValueNotifier<BroadcastFeedState> _state = ValueNotifier(const BroadcastFeedState());

  @override
  ValueListenable<BroadcastFeedState> get state => _state;

  @override
  Future<void> refresh() async {
    refreshed++;
    _state.value = BroadcastFeedState(items: items, request: RequestState.loaded);
  }
}

void main() {
  tearDown(BroadcastFeed.clear);

  test('nobody provides: not available, an empty idle state, and refresh does nothing', () async {
    expect(BroadcastFeed.available, isFalse);
    expect(BroadcastFeed.state.value.items, isEmpty);
    expect(BroadcastFeed.state.value.request, RequestState.idle);
    await BroadcastFeed.ensureLoaded();
    await BroadcastFeed.refresh();
  });

  test('ensureLoaded loads once when empty; refresh always loads; clear removes the source', () async {
    final source = _Source(<Object>['a']);
    BroadcastFeed.provide(() => source);
    expect(BroadcastFeed.available, isTrue);

    await BroadcastFeed.ensureLoaded();
    expect(source.refreshed, 1);
    expect(source.state.value.items, ['a']);
    await BroadcastFeed.ensureLoaded();
    expect(source.refreshed, 1, reason: 'already has items');
    await BroadcastFeed.refresh();
    expect(source.refreshed, 2);

    BroadcastFeed.clear();
    expect(BroadcastFeed.available, isFalse);
  });
}

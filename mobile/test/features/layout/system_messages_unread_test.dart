import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/push_kinds.dart';
import 'package:general/src/core/constants/enums.dart';
import 'package:general/src/features/layout/notifications/system_messages_source.dart';

class _Source implements SystemMessagesSource {
  final notifier = ValueNotifier(const SystemMessagesSnapshot());
  int loads = 0;
  @override
  ValueListenable<SystemMessagesSnapshot> get snapshot => notifier;
  @override
  bool get isLoaded => false;
  @override
  void load({bool showLoading = true}) => loads++;
  @override
  void loadMore() {}
  @override
  Future<void> markOpened(int id) async {}
  @override
  Future<void> markAllRead() async {}
  @override
  Future<SystemMessageLine?> lineOf(int id) async => null;
}

SystemMessageLine _line(int id, bool read) =>
    SystemMessageLine(id: id, title: 't', created: '', img: '', isRead: read);

void main() {
  tearDown(SystemMessagesSources.clear);

  test('unread badge follows the inbox and clears when read', () {
    final source = _Source();
    SystemMessagesSources.provide(source);
    final unread = SystemMessagesUnread();
    var ticks = 0;
    void l() => ticks++;
    unread.addListener(l);
    expect(source.loads, 1);
    source.notifier.value = SystemMessagesSnapshot(
        state: RequestState.loaded,
        lines: [_line(1, false), _line(2, false), _line(3, true)]);
    expect(unread.value, 2);
    source.notifier.value = SystemMessagesSnapshot(
        state: RequestState.loaded, lines: [_line(1, true), _line(2, true)]);
    expect(unread.value, 0);
    expect(ticks, 2);
    unread.removeListener(l);
  });

  test('foreground listeners are told and one that throws does not block', () {
    final seen = <String>[];
    PushKinds.foregroundListeners
      ..add((_) => throw StateError('x'))
      ..add((d) => seen.add('${d['a']}'));
    PushKinds.notifyForeground({'a': 1});
    expect(seen, ['1']);
    PushKinds.foregroundListeners.clear();
  });
}

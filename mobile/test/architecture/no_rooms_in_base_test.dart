import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// The base and the open features know no voice room and no live stream: the owner has no such thing.
/// Every file under lib/src/core and under the open features that still names one is counted in
/// no_rooms_in_base_baseline.json, per file, and the count only goes DOWN. A file may not gain a mention, a new
/// file may not carry one, and a file whose count dropped lowers its line in the same commit
/// (UPDATE_NO_ROOMS_BASELINE=1 rewrites the baseline). The goal is an empty file.
///
/// Only a mention that GREW fails. A buyer who installed a few features has fewer files than the baseline
/// counts (a feature not installed has no files, a count that dropped is fine), so a lower number never fails here.
///
/// Comments count too: the mention is the thing, wherever it is written.
const _roots = ['lib/src/core', 'lib/main.dart'];

/// The open features. A closed feature (room*, live*, pk_*, ...) is the room service itself and is not looked at here.
const _openFeatures = [
  'achievement', 'account_switch', 'advanced_login', 'auth', 'badges', 'banners', 'channels', 'chat_stories',
  'chats', 'cp', 'customer_service', 'daily_prize', 'daily_tasks', 'family', 'games', 'games_utd', 'gift', 'groups',
  'invitation', 'layout', 'levels', 'login_phone', 'lucky_gift', 'mall', 'messages', 'moment', 'payment_gateways', 'payment_google_play',
  'profile', 'ranking', 'reels', 'setting', 'special_id', 'ui_theme', 'user_search', 'vip', 'wallet',
];

/// What names a voice room or a live stream: `room.`, `rooms.`, `voice_room`, `inRoom`, `seatNumberFor`, `room.stage`,
/// a `room_...` name, a `...Room` / `Room...` identifier, and the word room(s) itself.
final RegExp _rooms = RegExp(
  r'voice_?rooms?|\brooms?\b|\brooms?[._]|[a-z0-9]Rooms?\b|\bRooms?[A-Z_]|[a-z]Rooms?[A-Z]|inRoom|seatNumberFor|live_?stream|\bnow_room',
  caseSensitive: false,
);

/// In the chat features a room is a conversation, so only the voice-room spellings count there.
const _chatFeatures = ['chats', 'messages', 'groups', 'channels', 'chat_stories', 'customer_service'];
final RegExp _strict = RegExp(r'voice_?rooms?|inRoom|seatNumberFor|room\.stage|live_?stream|now_room|room_boom|room_target|room_level', caseSensitive: false);

/// "room" meaning a chat conversation, or space in the UI: not a voice room.
final RegExp _notARoom = RegExp(
  r'chat_?rooms?|sync/rooms|\bchatRoom\w*|\bChatRoom\w*|(?:leaves?|has|have|no|takes?|more|enough|keep|gives?|get|gets|of|for|give|with|make|more|some|little|extra|less|plenty of|needs?|less|any|without|the rest of the|left|spare) (?:no |more |some |a little |extra |enough |the )?room\b|room (?:for|to|under|before|left|at|below|above|inside|in)\b|\broom\b(?= under| before)|The room under|Room before',
  caseSensitive: false,
);

String _clean(String line) => line.replaceAll(_notARoom, '');

Map<String, int> _measure() {
  final result = <String, int>{};
  void scan(File f) {
    final path = f.path.replaceAll(r'\', '/');
    if (!path.endsWith('.dart')) return;
    var n = 0;
    final chat = _chatFeatures.any((c) => path.contains('lib/src/features/$c/'));
    for (final line in f.readAsStringSync().replaceAll('\r\n', '\n').split('\n')) {
      n += (chat ? _strict : _rooms).allMatches(_clean(line)).length;
    }
    if (n > 0) result[path] = n;
  }

  for (final root in [..._roots, for (final f in _openFeatures) 'lib/src/features/$f']) {
    if (File(root).existsSync()) {
      scan(File(root));
    } else if (Directory(root).existsSync()) {
      for (final e in Directory(root).listSync(recursive: true)) {
        if (e is File && !e.uri.pathSegments.last.startsWith('zz_')) scan(e);
      }
    }
  }
  return Map.fromEntries(result.entries.toList()..sort((a, b) => a.key.compareTo(b.key)));
}

/// The files whose mentions grew past their baseline (a missing file or a lower count is not a problem).
List<String> noRoomsProblems(Map<String, int> now, Map<String, int> baseline) => [
      for (final e in now.entries)
        if (e.value > (baseline[e.key] ?? 0)) '${e.key}: ${e.value} mentions, baseline ${baseline[e.key] ?? 0}',
    ];

void main() {
  const baselinePath = 'test/architecture/no_rooms_in_base_baseline.json';

  test('the base and the open features name no voice room or live stream, and the count only goes down', () {
    final now = _measure();
    if (Platform.environment['UPDATE_NO_ROOMS_BASELINE'] == '1') {
      File(baselinePath).writeAsStringSync('${const JsonEncoder.withIndent('  ').convert(now)}\n');
      return;
    }
    final baseline = (jsonDecode(File(baselinePath).readAsStringSync()) as Map).cast<String, int>();
    final problems = ArchScope.fromEnvironment().mine(noRoomsProblems(now, baseline));
    expect(problems, isEmpty, reason: problems.join('\n'));
  });

  test('an install without a feature, or with fewer mentions, does not fail the guard', () {
    const baseline = {'lib/src/features/agency/a.dart': 3, 'lib/src/features/chats/b.dart': 2, 'lib/src/core/c.dart': 1};
    expect(noRoomsProblems({'lib/src/features/chats/b.dart': 2}, baseline), isEmpty, reason: 'agency not installed');
    expect(noRoomsProblems({'lib/src/features/chats/b.dart': 1}, baseline), isEmpty, reason: 'count went down');
    expect(noRoomsProblems(const {}, baseline), isEmpty, reason: 'nothing installed');
    expect(noRoomsProblems({'lib/src/features/chats/b.dart': 3}, baseline), hasLength(1), reason: 'grew');
    expect(noRoomsProblems({'lib/src/features/chats/new.dart': 1}, baseline), hasLength(1), reason: 'new file');
  });

  test('the open list names no closed feature', () {
    expect(_openFeatures, isNot(contains('agency')));
  });

  test('the pattern sees the mentions it is for and leaves a chat room and spare space alone', () {
    int hits(String s) => _rooms.allMatches(_clean(s)).length;
    for (final bad in [
      'room.stage', 'voice_room', 'rooms.earnings_open', 'inRoom', 'seatNumberFor(1)', 'final room = x;',
      'the white message boxes of a room', 'roomTarget', 'RoomBoom', 'user.nowRoomUid', 'room_boom',
    ]) {
      expect(hits(bad), greaterThan(0), reason: bad);
    }
    for (final fine in ['chat_rooms', 'sync/rooms', 'ChatRoom', 'it takes no room', 'the list has room', 'leaves room for']) {
      expect(hits(fine), 0, reason: fine);
    }
  });
}

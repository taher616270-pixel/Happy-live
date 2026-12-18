import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/index.dart';

Map<String, dynamic> _ban({String scope = 'account', String? restriction}) => {
      'scope': scope,
      'type': scope == 'restriction' ? 'restriction' : 'normal',
      'restriction': restriction,
      'reason': 'Abusing',
      'banned_at': '2026-10-04T14:51:41+00:00',
      'expires_at': null,
      'permanent': true,
      'support': null,
    };

Map<String, dynamic> _banned(int? seq, {String reason = 'Abusing'}) => {
      'type': 'account_banned',
      if (seq != null) 'seq': seq,
      'ban': {..._ban(), 'reason': reason},
    };

void main() {
  late List<String> calls;
  late List<BanNotice> banned;

  setUp(() {
    calls = [];
    banned = [];
    BanService.clear();
    BanService.presentBanned = (n) {
      calls.add('banned');
      banned.add(n);
    };
    BanService.leaveActiveSession = () async => calls.add('leaveActiveSession');
    BanService.signOut = () async => calls.add('signOut');
  });

  tearDown(BanService.clear);

  group('the realtime connection falls', () {
    test('with no ban known it is only a dropped connection', () {
      expect(BanService.onConnectionLost(), isFalse);
      expect(calls, isEmpty);
      expect(BanService.realtimeStopped, isFalse);
    });

    test('after a ban event it opens the banned screen again and stops the realtime client', () async {
      await BanService.onEvent(_banned(1));
      calls.clear();
      expect(BanService.onConnectionLost(), isTrue);
      expect(calls, ['banned']);
      expect(BanService.realtimeStopped, isTrue);
    });
  });
}

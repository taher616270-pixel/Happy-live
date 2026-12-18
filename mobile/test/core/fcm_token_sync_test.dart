import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/services/notification/fcm_token_sync.dart';

void main() {
  late List<String> sent;
  late List<String> errors;
  late bool auth;
  late Object? failWith;
  late FcmTokenSync sync;

  setUp(() {
    sent = [];
    errors = [];
    auth = true;
    failWith = null;
    sync = FcmTokenSync(
      isAuthenticated: () => auth,
      send: (t) async {
        if (failWith != null) throw failWith!;
        sent.add(t);
      },
      onError: (e, s, reason) => errors.add(reason),
    );
  });

  test('sends once, same token is not re-posted, changed token is', () async {
    await sync.sync('a', source: 't');
    await sync.sync('a', source: 't');
    await sync.sync('b', source: 'refresh');
    expect(sent, ['a', 'b']);
  });

}

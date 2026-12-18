import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/user_avatars.dart';

class _Source implements UserAvatars {
  @override
  String? cachedImage(int userId) => userId == 1 ? 'one.png' : null;

  @override
  Future<Map<int, String>> imagesByIds(List<int> userIds) async => {for (final id in userIds) if (id == 1) id: 'one.png'};
}

void main() {
  tearDown(UserAvatarSources.clear);

  test('nobody provides: nothing is known and nothing is available', () async {
    expect(UserAvatarSources.available, isFalse);
    expect(UserAvatarSources.current, same(UserAvatarSources.none));
    expect(UserAvatarSources.current.cachedImage(1), isNull);
    expect(await UserAvatarSources.current.imagesByIds([1, 2]), isEmpty);
  });

  test('after provide the source answers; registering again replaces it; clear gives it back', () async {
    final first = _Source();
    UserAvatarSources.provide(first);
    expect(UserAvatarSources.available, isTrue);
    expect(UserAvatarSources.current.cachedImage(1), 'one.png');
    expect(await UserAvatarSources.current.imagesByIds([1, 2]), {1: 'one.png'});

    final second = _Source();
    UserAvatarSources.provide(second);
    expect(UserAvatarSources.current, same(second));

    UserAvatarSources.clear();
    expect(UserAvatarSources.available, isFalse);
    expect(UserAvatarSources.current.cachedImage(1), isNull);
  });

  group('participantAvatar', () {
    setUp(() => UserAvatarSources.provide(_Source()));
    tearDown(UserAvatarSources.clear);

    test('the session attribute wins, then the picture the device holds, else empty', () {
      expect(participantAvatar({'avatar': 'attr.png'}, '1'), 'attr.png');
      expect(participantAvatar({'avatar': ''}, '1'), 'one.png');
      expect(participantAvatar({}, '1'), 'one.png');
      expect(participantAvatar({}, '2'), '');
    });

    test('an identity that is empty or not a number never throws', () {
      expect(participantAvatar({}, ''), '');
      expect(participantAvatar({}, 'guest-7'), '');
    });

    test('with no source provided it answers empty', () {
      UserAvatarSources.clear();
      expect(participantAvatar({}, '1'), '');
    });
  });
}

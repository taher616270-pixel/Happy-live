import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/features/vip/vip_look.dart';

/// Old clients still read `v` (the plate) and `c` (the name colour) in the chat
/// payloads, and the senders still write them. The values come from the
/// vip object the vip feature reads off the user's extras and from the plain
/// values it puts in the places other features read: if that read broke, every
/// message would go out with empty `v` and `c`.
void main() {
  setUp(() {
    Places.clear();
    registerVipLook();
    registerVipNameLook();
    registerVipCapabilities();
  });
  tearDown(Places.clear);

  const vip = {
    'vip': {
      'id': 3,
      'level': 4,
      'vip_img': 'files/vip4.png',
      'colored_name': '#FFAA00',
      'color': '#001122',
      'vip_upload_gif': true,
    },
  };
  final extras = UserExtras.none.merge(vip, const <String>{});

  bool can(UserExtras e, String key) {
    for (final entry in Places.entries('user.capability')) {
      if (entry.get<String>('key') != key) continue;
      final allows = entry.get<bool Function(UserExtras)>('allows');
      if (allows != null && allows(e)) return true;
    }
    return false;
  }

  test('the sender payload fields come from the extras: plate and level', () {
    final plate = vipPlateOf(extras);
    expect({'v': plate.emblem, 'tier': plate.grade}, {'v': 'files/vip4.png', 'tier': 4});
    expect(can(extras, animatedImageUploadCapability), isTrue);
  });

  test('a user with no vip object sends an empty v and a zero level, as before', () {
    final plate = vipPlateOf(UserExtras.none);
    expect({'v': plate.emblem, 'tier': plate.grade}, {'v': '', 'tier': 0});
    expect(can(UserExtras.none, animatedImageUploadCapability), isFalse);
  });

  test('user.look carries the name colour as plain values', () {
    final entry = Places.entries('user.look').single;
    final extrasWithColour = UserExtras.none.merge(const {'color_name': '#FFAA00', 'has_color_name': true}, const <String>{});
    expect(entry.get<String Function(UserExtras)>('nameColorOf')!(extrasWithColour), '#FFAA00');
    expect(entry.get<bool Function(UserExtras)>('hasColoredName')!(extrasWithColour), isTrue);
    expect(entry.get<String Function(UserExtras)>('nameColorOf')!(UserExtras.none), '');
    expect(entry.get<bool Function(UserExtras)>('hasColoredName')!(UserExtras.none), isFalse);
  });

  test('without the vip feature nobody fills the places: empty values, no crash', () {
    Places.clear();
    expect(Places.entries('user.look'), isEmpty);
    expect(can(extras, animatedImageUploadCapability), isFalse);
    expect(tierPlateOf(extras, 'senderPlate'), '');
  });

  Map<String, Object?>? nameLook(UserExtras e) {
    for (final entry in Places.entries('profile.name_look')) {
      final read = entry.get<Map<String, Object?>? Function(UserExtras)>('read');
      final found = read?.call(e);
      if (found != null) return found;
    }
    return null;
  }

  test('profile.name_look answers plain values for a VIP and nothing for a user without one', () {
    expect(nameLook(extras), {'emblem': 'files/vip4.png', 'grade': 4, 'exists': true});
    expect(nameLook(UserExtras.none), isNull);
    Places.clear();
    expect(nameLook(extras), isNull);
  });

  test('the rank pictures come from profile.tiers, nothing when nobody fills it', () {
    Places.register(
      'profile.tiers',
      PlaceEntry(id: 'levels', feature: 'levels', data: {
        'read': (UserExtras e) => <String, Object?>{'senderPlate': 's.png', 'receiverPlate': 'r.png'},
      }),
    );
    expect(tierPlateOf(extras, 'senderPlate'), 's.png');
    expect(tierPlateOf(extras, 'receiverPlate'), 'r.png');
    expect(tierPlateOf(null, 'senderPlate'), '');
  });
}

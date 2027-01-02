import 'package:general/src/features/family/family_user_fields.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/model/my_data_model.dart';

/// `user_types`: read here the way a feature that owns it reads it, so this test needs no other feature.
final _userTypes = UserField<List<int>>('user_types', (raw) => raw is List ? [for (final e in raw) if (e is int) e] : null);

/// `POST /profile/update` answers with UserResource, not MyDataResource, and the app feeds that answer to
/// [MyDataModel.fromJson]. UserResource does not carry `family_price` (nor auth_token, frame_type, ...): a missing
/// key keeps the held value, so the family price stays on the button.
void main() {
  /// What MyDataResource sends (the keys that matter here).
  Map<String, dynamic> myData() => {
        'id': 4900766,
        'name': 'Salma',
        'family_price': 500000,
        'auth_token': 'tok-1',
        'frame': 'frames/f.svga',
        'frame_type': 'svga',
        'intro': 'intro/i.svga',
        'intro_type': 'svga',
        'bubble': 'bubbles/b.png',
        'bubble_id': 1008,
        'email': 'a@b.c',
        'phone': '+201',
        'wabble_id': 3,
        'is_first': true,
        'user_types': [1],
      };

  /// What POST /profile/update sends back: UserResource, no family_price and
  /// none of the other keys listed on MyDataModel._keep.
  Map<String, dynamic> profileUpdateReply() => {
        'id': 4900766,
        'name': 'Renamed',
        'bio': 'hello',
        'frame': 'frames/f.svga',
        'intro': 'intro/i.svga',
        'intro_type': 'svga',
        'bubble': 'bubbles/b.png',
        'bubble_id': 1008,
      };

  setUp(() {
    const MyDataModel().clearInstance();
  });

  test('a reply without the keys keeps what the account already holds', () {
    MyDataModel.fromJson(myData());
    expect(MyDataModel.getInstance().familyPrice, '500000');

    MyDataModel.fromJson(profileUpdateReply());
    final held = MyDataModel.getInstance();

    // What the reply did send is applied...
    expect(held.name, 'Renamed');
    expect(held.bio, 'hello');
    // ...and what it did not send is kept, not blanked.
    expect(held.familyPrice, '500000');
    expect(held.authToken, 'tok-1');
    expect(held.extras.text('frame_type'), 'svga');
    expect(held.email, 'a@b.c');
    expect(held.phone, '+201');
    expect(held.extras.integer('wabble_id'), 3);
    expect(held.isFirst, true);
  });

  test('a key the server DID send replaces the held value, even when empty', () {
    MyDataModel.fromJson(myData());
    MyDataModel.fromJson(const {'id': 4900766, 'frame': '', 'family_price': ''});
    final held = MyDataModel.getInstance();
    expect(held.extras.text('frame'), '', reason: 'removing a frame must still clear it');
    expect(held.familyPrice, '');
  });

  test('another account never inherits the previous one', () {
    MyDataModel.fromJson(myData());
    MyDataModel.fromJson(const {'id': 7, 'name': 'Someone else'});
    final held = MyDataModel.getInstance();
    expect(held.id, 7);
    expect(held.familyPrice, '', reason: 'no price carried across accounts');
    expect(held.authToken, '', reason: 'no token carried across accounts');
    expect(held.email, '');
  });

  test('after clearInstance a partial reply starts from nothing', () {
    MyDataModel.fromJson(myData());
    const MyDataModel().clearInstance();
    MyDataModel.fromJson(profileUpdateReply());
    expect(MyDataModel.getInstance().familyPrice, '');
  });

  test('user type flags survive a reply that does not list them', () {
    List<int> roles() => _userTypes.of(MyDataModel.getInstance().extras) ?? const [];
    MyDataModel.fromJson(myData());
    final flagged = roles();
    expect(flagged, isNotEmpty);

    MyDataModel.fromJson(profileUpdateReply());
    expect(roles(), flagged);

    MyDataModel.fromJson(const {'id': 4900766, 'user_types': <int>[]});
    expect(roles(), isEmpty, reason: 'an explicit empty list still clears them');
  });
}

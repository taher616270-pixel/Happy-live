import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:general/src/core/services/notification/notification_service.dart';

import '../support/push_shapes.dart';

/// A tapped push reads the same whichever way the server sent it: for one recipient (the type with its quotes, `data` and `user`
/// as JSON inside strings) or for several (the bare type, the keys of the data at the top level). See test/support/push_shapes.dart.
void main() {
  RemoteNotificationModel read(Map<String, dynamic> data) => RemoteNotificationModel.fromJson(data);

  // What a feature infers the type from when the push names none.
  String? inferred(Map<String, dynamic> raw) =>
      raw['topic_id'] != null && raw['sender_name'] != null && raw['target_id'] != null ? 'untyped-kind' : null;

  group('a push for one recipient', () {
    test('the type comes without the quotes the server put round it', () {
      expect(read(typedOne).type, 'example-update');
      expect(read(numberOne).type, 'example-count');
      expect(read(arabicOne).type, 'example-update');
      expect(read(banOne).type, 'ban-user');
      expect(read(typedOne).toJson()['type'], 'example-update');
    });

    test('the keys inside data are at the top level, with the slashes and the unicode as text', () {
      final push = read(typedOne);
      expect(push.raw['item_id'], '5');
      expect(push.raw['tag'], 'thread_7');
      expect(push.raw['image'], 'https://cdn.example.com/pics/one.png');

      final arabic = read(arabicOne);
      expect(arabic.raw['item_id'], '9');
      expect(arabic.raw['item_kind'], 'topic');
      expect(arabic.raw['item_name'], 'قناة الأخبار');

      // a key that only the data has (the server also writes the picture at the top level, so that one never needs the data's copy)
      final link = read({'message-type': '"x"', 'data': r'{"link":"https:\/\/cdn.example.com\/a\/b.png"}'});
      expect(link.raw['link'], 'https://cdn.example.com/a/b.png');
    });

    test('user is a map', () {
      final user = read(typedOne).raw['user'];
      expect(user, isA<Map>());
      expect((user as Map)['user_id'], 7);
      expect(user['name'], 'Sama');
      expect(user['uid'], '7');
      expect(user['image'], 'avatars/sama.png');
    });

    test('what a feature route is given has the same', () {
      final route = read(typedOne).toJson();
      expect(route['type'], 'example-update');
      expect(route['item_id'], '5');
      expect((route['user'] as Map)['user_id'], 7);
    });

    test('a number in the data stays a number', () {
      expect(read(numberOne).raw['count'], 12);
    });

    test('data the push does not have, and a user that names nobody, are left as they came', () {
      final push = read(noDataOne);
      expect(push.type, 'ban-user');
      expect(push.raw['data'], '');
      expect(push.raw['user'], '[]');
    });

    test('the data string stays in raw as it was sent, for a reader that decodes it itself', () {
      expect(read(typedOne).raw['data'], typedOne['data']);
    });
  });

  group('a push for several recipients', () {
    test('already flat: the type is the bare one and the keys are where they were', () {
      final push = read(typedMany);
      expect(push.type, 'example-update');
      expect(push.raw['item_id'], '5');
      expect(push.raw['tag'], 'thread_7');
    });

    test('user, the one key sent as JSON, is a map', () {
      final user = read(typedMany).raw['user'];
      expect(user, isA<Map>());
      expect((user as Map)['user_id'], 7);
    });

    test('a push that has no user does not get one', () {
      expect(read(numberMany).raw.containsKey('user'), isFalse);
    });

    test('the same message reads the same in both shapes', () {
      final one = read(typedOne);
      final many = read(typedMany);
      expect(many.type, one.type);
      for (final key in ['item_id', 'tag', 'image', 'notification_type', 'user']) {
        expect(many.raw[key], one.raw[key], reason: key);
      }
      expect('${read(numberMany).raw['count']}', '${read(numberOne).raw['count']}');
      expect(read(numberMany).type, 'example-count');
    });
  });

  group('a push that names no type', () {
    test('the type is null, not an empty text, in both shapes', () {
      expect(read(untypedOne).type, isNull);
      expect(read(untypedMany).type, isNull);
      expect(read({'click_action': 'x'}).type, isNull);
      expect(read({'message-type': '  '}).type, isNull);
      expect(read({'message-type': '" "'}).type, isNull);
    });

    test('the key is gone from raw, and the fields a feature infers the type from are at the top level', () {
      for (final shape in [untypedOne, untypedMany]) {
        final push = read(shape);
        expect(push.raw.containsKey('message-type'), isFalse);
        expect(inferred(push.raw), 'untyped-kind');
      }
    });
  });

  group('the key at the top level wins over the same key inside data', () {
    test('a key in both is the top one; a key only inside is added', () {
      final push = read({
        'message-type': '"x"',
        'count': '7',
        'data': '{"count":12,"extra":"yes"}',
      });
      expect(push.raw['count'], '7');
      expect(push.raw['extra'], 'yes');
    });

    test('user inside data does not replace the top user', () {
      final push = read({
        'message-type': '"x"',
        'user': '{"user_id":1}',
        'data': '{"user":{"user_id":2}}',
      });
      expect((push.raw['user'] as Map)['user_id'], 1);
    });

    test('an empty value at the top still wins (the several-recipients shape always sends id and type)', () {
      final push = read({'message-type': 'x', 'id': '', 'data': '{"id":"9"}'});
      expect(push.raw['id'], '');
    });

    test('nothing inside data can name the type', () {
      expect(read({'message-type': '"x"', 'data': '{"message-type":5}'}).type, 'x');
      final none = read({'message-type': '""', 'data': '{"message-type":"y"}'});
      expect(none.type, isNull);
      expect(none.raw.containsKey('message-type'), isFalse);
    });
  });

  group('JSON that is not what it should be never throws', () {
    final broken = <String, Map<String, dynamic>>{
      'data cut short': {'message-type': '"example-update"', 'data': '{"item_id":"5","tag":'},
      'data not JSON': {'message-type': '"example-update"', 'data': '{not json'},
      'data a list': {'message-type': '"example-update"', 'data': '[1,2]'},
      'data a number': {'message-type': '"example-update"', 'data': '5'},
      'data already a map': {'message-type': '"example-update"', 'data': {'item_id': '5'}},
      'user cut short': {'message-type': '"example-update"', 'user': '{"user_id":'},
      'user not JSON': {'message-type': '"example-update"', 'user': 'oops'},
      'user a number': {'message-type': '"example-update"', 'user': '7'},
      'type quote not closed': {'message-type': '"example-update'},
      'type a lone quote': {'message-type': '"'},
      'every field broken': {'message-type': '"te', 'data': '{"a":', 'user': '{', 'title': '', 'body': ''},
      'values that are not text': {'message-type': 5, 'data': 7, 'user': true, 'title': 3, 'body': false},
      'a nested value that is not text': {'message-type': '"example-update"', 'data': '{"title":3,"body":{"a":1},"item_id":5}'},
      'a type inside data that is not text': {'message-type': '""', 'data': '{"message-type":5}'},
    };

    for (final entry in broken.entries) {
      test(entry.key, () {
        late RemoteNotificationModel push;
        expect(() => push = read(entry.value), returnsNormally);
        expect(() => push.toJson(), returnsNormally);
        expect(push.title, isA<String>());
        expect(push.body, isA<String>());
      });
    }

    test('what could not be read is left as it was sent, and the rest is still read', () {
      final push = read({'message-type': '"example-update"', 'data': '{not json', 'user': 'oops', 'tag': 't'});
      expect(push.type, 'example-update');
      expect(push.raw['data'], '{not json');
      expect(push.raw['user'], 'oops');
      expect(push.raw['tag'], 't');
    });

    test('a type that is not a JSON string stays the text it is', () {
      expect(read({'message-type': '"example-update'}).type, '"example-update');
      expect(read({'message-type': 5}).type, '5');
    });
  });

  group('reading what was already read', () {
    test('a push that went through a local notification payload reads the same', () {
      for (final shape in [typedOne, typedMany, numberOne, numberMany, untypedOne, untypedMany, arabicOne, noDataOne, kindOne, inboxOne, banOne]) {
        final first = read(shape);
        final again = read(jsonDecode(jsonEncode(first.toJson())) as Map<String, dynamic>);
        expect(again.type, first.type, reason: '$shape');
        expect(again.raw['item_id'], first.raw['item_id'], reason: '$shape');
        expect(again.raw['count'], first.raw['count'], reason: '$shape');
        expect(again.raw['official_message_id'], first.raw['official_message_id'], reason: '$shape');
        expect(again.raw['user'], first.raw['user'], reason: '$shape');
      }
    });

    test('the map it is given is not changed', () {
      final given = Map<String, dynamic>.of(typedOne);
      read(given);
      expect(given, typedOne);
    });
  });
}

/// A push as the server puts it in the `data` of the FCM message, in the shapes it sends. Nothing here is typed by hand but the event inside
/// `banDataOnly` (see there): every other string is what the server's own code printed (the final batch of the server, int/final-srv @ bdeb0e196), with only the request to Google faked, and the JSON
/// came out of PHP's own json_encode, so the escaped slashes, the `\uXXXX` and the quotes round the type are what the phone gets.
///
///  - one recipient (`FirebaseNotificationService::send_firebase_notification` with one token, and the notification chain over it): `message-type`
///    is json_encode'd, so its quotes stay (`"example-update"`, and `""` for a push that names no type); `data` and `user` are JSON objects inside
///    strings (`data` is `""` when the push has none, `user` is `[]` when it names nobody); the keys the app opens a push by (`notification_type`,
///    `image`, `official_message_id`, `inbox_type`) are also at the top level. Title and text ride in the notification block, not here.
///  - several recipients (`SendFirebaseNotificationJob::handle`): the bare `message-type`, the keys of the data at the top level (a number is its
///    text), `user` a JSON string only when there is one, and `action` / `type` / `id` / `notification_type` always there, empty or not.
///
/// The sender is user 7 (`Sama`, with a picture), the recipient user 11; the first notice of the inbox is row 1. The types and the data keys of the
/// pushes the server sends for a feature belong to that feature: here they are example ones.
library;

/// The sender of the pushes that name one, as the server prints it (`user`, a JSON string).
const String userJson = r'{"user_id":7,"name":"Sama","uid":"7","image":"avatars\/sama.png"}';

/// A push that names a type and the sender, with a picture, to one recipient. The picture and `notification_type` are written twice: inside `data` and at the top level.
const Map<String, dynamic> typedOne = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': '"example-update"',
  'data': r'{"item_id":"5","tag":"thread_7","image":"https:\/\/cdn.example.com\/pics\/one.png","notification_type":"system"}',
  'notification_type': 'system',
  'image': 'https://cdn.example.com/pics/one.png',
  'user': userJson,
};

/// The same with no picture (a widget test that draws the banner has no image cache to draw one with).
const Map<String, dynamic> typedOnePlain = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': '"example-update"',
  'data': '{"item_id":"5","tag":"thread_7","notification_type":"system"}',
  'notification_type': 'system',
  'user': userJson,
};

/// A number in the data: the JSON inside `data` keeps it a number.
const Map<String, dynamic> numberOne = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': '"example-count"',
  'data': '{"count":12}',
  'user': '[]',
};

/// A push that names no type, and carries the fields a feature can infer one from.
const Map<String, dynamic> untypedOne = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': '""',
  'data': '{"topic_id":"c1","sender_name":"Sara","target_id":"42"}',
  'user': '[]',
};

/// Arabic in the data: PHP writes it as `\uXXXX`.
const Map<String, dynamic> arabicOne = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': '"example-update"',
  'data': r'{"item_id":"9","item_kind":"topic","item_name":"\u0642\u0646\u0627\u0629 \u0627\u0644\u0623\u062e\u0628\u0627\u0631"}',
  'user': userJson,
};

/// A push with no data at all, of the base's own type.
const Map<String, dynamic> noDataOne = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': '"ban-user"',
  'data': '',
  'user': '[]',
};

/// A push whose data carries a `kind`: what the owner of a kind of push is told by.
const Map<String, dynamic> kindOne = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': '""',
  'data': '{"kind":"example-kind","note":"3"}',
  'user': '[]',
};

/// The ban, the way the server's listener sends it: a data-only message (no notification block, nothing in the tray), with the kind inside `data`.
/// The outer message is the listener's (only the `data` key). The event inside it (`ban`, `seq`) is written here, not printed by the server, whose
/// own ban payload (`BanGuard::payload`) has more keys (`restriction`, `banned_at`, `expires_at`, `support`...): only `kind` is read from it.
const Map<String, dynamic> banDataOnly = {
  'data': '{"kind":"ban_changed","type":"account_banned","seq":1730000000123,"ban":{"scope":"account","reason":"سبب بالعربي","permanent":true}}',
};

/// A notice of the inbox that names no type: the server stored the row first, and the push carries its number.
const Map<String, dynamic> inboxOne = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': '""',
  'data': '{"user_id":11,"official_message_id":"1","inbox_type":"1","notification_type":"system"}',
  'official_message_id': '1',
  'inbox_type': '1',
  'notification_type': 'system',
  'user': '[]',
};

/// The base's own ban notice: the type `ban-user` and the number of its inbox row.
const Map<String, dynamic> banOne = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': '"ban-user"',
  'data': '{"user_id":11,"official_message_id":"2","inbox_type":"1","notification_type":"system"}',
  'official_message_id': '2',
  'inbox_type': '1',
  'notification_type': 'system',
  'user': '[]',
};

/// The push of `typedOne` sent to several recipients.
const Map<String, dynamic> typedMany = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': 'example-update',
  'action': '',
  'type': '',
  'id': '',
  'notification_type': 'system',
  'item_id': '5',
  'tag': 'thread_7',
  'image': 'https://cdn.example.com/pics/one.png',
  'user': userJson,
};

/// The same with no picture.
const Map<String, dynamic> typedManyPlain = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': 'example-update',
  'action': '',
  'type': '',
  'id': '',
  'notification_type': 'system',
  'item_id': '5',
  'tag': 'thread_7',
  'user': userJson,
};

/// A number in the data, to several recipients: it is its text.
const Map<String, dynamic> numberMany = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': 'example-count',
  'action': '',
  'type': '',
  'id': '',
  'notification_type': 'user_notification',
  'image': 'https://cdn.example.com/n.png',
  'count': '12',
};

/// A push that names no type, to several recipients.
const Map<String, dynamic> untypedMany = {
  'click_action': 'FLUTTER_NOTIFICATION_CLICK',
  'message-type': '',
  'action': '',
  'type': '',
  'id': '',
  'notification_type': 'user_notification',
  'topic_id': 'c1',
  'sender_name': 'Sara',
  'target_id': '42',
};

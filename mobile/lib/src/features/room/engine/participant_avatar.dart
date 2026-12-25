import 'package:general/src/components/utd_stream/users_cache.dart';

/// The picture of a person in a room: the room's attribute `avatar`, else the picture the device holds of that user ([UsersCache]); empty when neither.
/// The store frame of a person on a seat: the attribute `fr`, or null. The server writes "0" (or nothing) for a user who wears none, and that is no frame.
String? participantFrame(Map<String, String> attributes) {
  final frame = attributes['fr'];
  return frame == null || frame.isEmpty || frame == '0' ? null : frame;
}

String participantAvatar(Map<String, String> attributes, String userId) {
  final attr = attributes['avatar'];
  if (attr != null && attr.isNotEmpty) return attr;
  // [userId] is a realtime participant identity and may be empty or non-numeric: never int.parse it.
  final id = int.tryParse(userId);
  if (id == null) return '';
  return UsersCache().getUser(id)?.image ?? '';
}

/// The frame a person wears on a seat and its kind: the attributes `fr` / `frt`; when `fr` did not arrive (a seat change does not send it again) the
/// frame the device holds of that user, like [participantAvatar]. A `fr` of "0" is the server saying none, and stays none.
({String url, String? type})? participantFrameLook(Map<String, String> attributes, String userId) {
  final fromAttributes = participantFrame(attributes);
  if (fromAttributes != null) return (url: fromAttributes, type: attributes['frt']);
  if (attributes['fr'] == '0') return null;
  final id = int.tryParse(userId);
  if (id == null) return null;
  final held = UsersCache().getUser(id);
  final url = held?.frame;
  if (url == null || url.trim().isEmpty || url == '0') return null;
  return (url: url, type: held?.frameType);
}

/// What the person publishes of the frame he wears: `fr` / `frt`. Wearing none is "0", said outright: an empty `fr` is read as "did not arrive" and
/// gets the frame the device holds of him ([participantFrameLook]), which after he took his frame off would bring the old one back.
Map<String, String> ownFrameAttributes(String? url, String? type) {
  final worn = url != null && url.trim().isNotEmpty;
  return {'fr': worn ? url : '0', 'frt': worn ? (type ?? '') : ''};
}

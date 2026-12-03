/// Null-safe extraction of the server 'message' field.
///
/// Concurrent 401/505 responses can arrive with a null or non-Map body (HTML
/// error page, empty body, plain string); reading `data['message']` on those
/// throws inside Dio's onError handler. Returns null when no usable
/// message is present.
///
/// This lives here rather than inside one caller because more than one place
/// now needs the server's own wording: the auth-failure notice, and the
/// sheet (which shows the server's rejection reason. Two copies of
/// this parse drift apart, and the copy that is not fixed brings the crash back.
String? extractServerMessage(dynamic data) {
  if (data is Map) {
    final message = data['message'];
    return message is String ? message : null;
  }
  return null;
}

/// A dialog's wording as the server sends it: `{title, body}`, already in the
/// user's language and editable from the panel. Either part may be missing; a
/// part that is missing keeps the app's own translated text.
class ServerNotice {
  const ServerNotice({this.title, this.body});

  final String? title;
  final String? body;

  /// Null unless the payload is a map holding at least one non-empty part.
  static ServerNotice? fromJson(dynamic json) {
    if (json is! Map) return null;
    String? part(dynamic v) =>
        v is String && v.trim().isNotEmpty ? v.trim() : null;
    final title = part(json['title']);
    final body = part(json['body']);
    if (title == null && body == null) return null;
    return ServerNotice(title: title, body: body);
  }

  @override
  bool operator ==(Object other) =>
      other is ServerNotice && other.title == title && other.body == body;

  @override
  int get hashCode => Object.hash(title, body);
}

/// The `data.notice` of a failed response (the 505 answer names the new device
/// there), or null.
ServerNotice? extractServerNotice(dynamic data) {
  if (data is! Map) return null;
  final inner = data['data'];
  return ServerNotice.fromJson(inner is Map ? inner['notice'] : null);
}

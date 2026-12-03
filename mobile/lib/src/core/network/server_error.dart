/// The API's one error body: `{success:false, ok:false, code, message, data,
/// paginates, fields?}`. [code] is for logic, [message] (already in the user's
/// language) is for display, [fields] carries a failed validation's per-field
/// messages.
///
/// An answer in the old shape (no `code`) is not read as this: it keeps going
/// through the old `message` / `errors` handling.
class ServerError {
  const ServerError({
    required this.code,
    required this.message,
    this.fields = const {},
    this.data = const {},
    this.body = const {},
  });

  final String code;
  final String message;
  final Map<String, List<String>> fields;

  /// The body's `data` object (what a refusal carries besides its text, e.g. until when a deleted account can come back).
  final Map<String, dynamic> data;

  /// The whole body, for the key a refusal carries at the top (the deleted account's restore_until is both here and in [data]).
  final Map<String, dynamic> body;

  static ServerError? fromBody(dynamic body) {
    if (body is! Map) return null;
    final code = body['code'];
    if (code is! String || code.trim().isEmpty) return null;
    final message = body['message'];
    final rawFields = body['fields'];
    final fields = <String, List<String>>{};
    if (rawFields is Map) {
      rawFields.forEach((key, value) {
        if (key is! String) return;
        final list = value is List
            ? value.whereType<String>().toList()
            : (value is String ? [value] : <String>[]);
        if (list.isNotEmpty) fields[key] = list;
      });
    }
    final rawData = body['data'];
    return ServerError(
      code: code.trim(),
      message: message is String ? message.trim() : '',
      fields: fields,
      data: rawData is Map<String, dynamic> ? rawData : const {},
      body: Map<String, dynamic>.from(body),
    );
  }
}

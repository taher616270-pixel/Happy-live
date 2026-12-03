import 'package:general/src/core/entities/my_data_entity.dart';

/// The count the server keeps under [key] in the signed-in user's `unread_counter`
/// object; null while the user is not loaded or the server sent no counters.
int? unreadCountOf(MyDataEntity? user, String key) {
  final counts = user?.extras.object('unread_counter');
  if (counts == null) return null;
  final value = counts[key];
  return value is num ? value.toInt() : int.tryParse('$value') ?? 0;
}

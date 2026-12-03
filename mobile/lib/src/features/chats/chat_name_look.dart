import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/user_fields.dart';
import 'package:general/src/core/entities/user_entity.dart';

const String _userLookPlace = 'user.look';

bool chatHasColoredName(UserExtras? extras) {
  if (extras == null) return false;
  for (final entry in Places.entries(_userLookPlace)) {
    final read = entry.get<bool Function(UserExtras)>('hasColoredName');
    if (read != null) return read(extras);
  }
  return false;
}

String chatUnnamedUserName(Object number) => 'user #$number';

String chatPersonName(UserEntity user) {
  final name = user.name?.trim() ?? '';
  return name.isNotEmpty ? name : chatUnnamedUserName(user.shownId);
}

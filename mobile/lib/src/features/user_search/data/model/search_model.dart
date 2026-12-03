import 'package:general/src/features/auth/auth.dart';
import 'package:general/src/features/user_search/domain/entities/search_entity.dart';

class SearchModel extends SearchEntity {
  const SearchModel({
    required super.users,
    super.extras,
  });

  factory SearchModel.fromJson(Map<String, dynamic> json) {
    return SearchModel(
      users: List<UserModel>.from((json['user'] is List ? json['user'] as List : const [])
          .whereType<Map<String, dynamic>>()
          .map((e) => UserModel.fromJson(e))),
      extras: {
        for (final e in json.entries)
          if (e.key != 'user') e.key: e.value,
      },
    );
  }
}

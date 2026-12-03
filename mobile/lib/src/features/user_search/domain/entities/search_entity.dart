import 'package:general/src/core/index.dart';
import 'package:general/src/core/entities/user_entity.dart';

/// What a search answers: the users, and whatever else the server sent next to them (`extras`, by the server's own key), which the
/// features that show it read.
class SearchEntity extends Equatable {
  final List<UserEntity> users;
  final Map<String, Object?> extras;

  const SearchEntity({
    required this.users,
    this.extras = const {},
  });

  @override
  List<Object?> get props => [users, extras];
}

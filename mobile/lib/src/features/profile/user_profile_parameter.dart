import 'package:equatable/equatable.dart';
import 'package:general/src/core/entities/user_entity.dart';

class UserProfileParameter extends Equatable {
  final String? userId;
  final UserEntity? userData;

  /// What the opener knows about where the user came from; the profile feature reads it.
  final Map<String, Object?> extras;

  const UserProfileParameter({this.userId, this.userData, this.extras = const <String, Object?>{}});

  @override
  List<Object?> get props => [userId, userData, extras];
}

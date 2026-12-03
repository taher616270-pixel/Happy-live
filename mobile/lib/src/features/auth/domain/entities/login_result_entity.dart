import 'package:equatable/equatable.dart';

class LoginResultEntity extends Equatable {
  final int id;
  final bool isFirst;
  final String authToken;

  const LoginResultEntity({
    required this.id,
    required this.isFirst,
    required this.authToken,
  });

  @override
  List<Object?> get props => [id, isFirst, authToken];
}

import 'package:general/src/core/index.dart';

class GetUserDataParameter extends Equatable {
  final String userId;
  final Map<String, String>? query;

  const GetUserDataParameter({
    required this.userId,
    this.query,
  });

  @override
  List<Object?> get props => [userId, query];
}


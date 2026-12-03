import 'package:general/src/core/index.dart';

/// Makes a user an admin of a stream, with the powers picked (null = all).
class AddStreamAdminParameter extends Equatable {
  final String streamId;
  final String? userId;
  final List<String>? permissions;

  const AddStreamAdminParameter({
    required this.streamId,
    this.userId,
    this.permissions,
  });

  @override
  List<Object?> get props => [streamId, userId, permissions];
}

class RemoveStreamAdminParameter extends Equatable {
  final String streamId;
  final String? userId;

  const RemoveStreamAdminParameter({required this.streamId, this.userId});

  @override
  List<Object?> get props => [streamId, userId];
}

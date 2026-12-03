part of 'admin_live_bloc.dart';

class AdminLiveStates extends Equatable {
  final List<UserEntity> admins;
  final RequestState adminsReqState;
  final String fetchAdminsMessage;

  const AdminLiveStates({
    this.admins = const [],
    this.fetchAdminsMessage = '',
    this.adminsReqState = RequestState.idle,
  });

  AdminLiveStates copyWith({
    List<UserEntity>? admins,
    String? fetchAdminsMessage,
    RequestState? adminsReqState,
  }) {
    return AdminLiveStates(
      admins: admins ?? this.admins,
      fetchAdminsMessage: fetchAdminsMessage ?? this.fetchAdminsMessage,
      adminsReqState: adminsReqState ?? this.adminsReqState,
    );
  }

  @override
  List<Object?> get props => [
        admins,
        fetchAdminsMessage,
        adminsReqState,
      ];
}

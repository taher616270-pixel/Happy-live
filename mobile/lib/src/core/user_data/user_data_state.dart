part of 'package:general/src/core/user_data/user_data_bloc.dart';

class FetchUserDataState extends Equatable {
  final MyDataEntity? userEntity;
  final RequestState reqState, reqStateUser;
  final String message;
  final UserEntity? otherUserEntity;

  const FetchUserDataState({
    this.userEntity,
    this.message = '',
    this.reqState = RequestState.loading,
    this.reqStateUser = RequestState.loading,
    this.otherUserEntity,
  });

  FetchUserDataState copyWith({
    MyDataEntity? userEntity,
    RequestState? reqState,
    RequestState? reqStateUser,
    String? message,
    UserEntity? otherUserEntity,
  }) {
    return FetchUserDataState(
      userEntity: userEntity ?? this.userEntity,
      reqState: reqState ?? this.reqState,
      reqStateUser: reqStateUser ?? this.reqStateUser,
      message: message ?? this.message,
      otherUserEntity: otherUserEntity ?? this.otherUserEntity,
    );
  }

  @override
  List<Object?> get props => [
        userEntity,
        reqState,
        reqStateUser,
        otherUserEntity,
        message,
      ];
}

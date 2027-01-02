part of 'invite_bloc.dart';

class SendInviteState extends Equatable {

  final EarnInviteEntity? getMyEarnInviteSuccess;
  final RequestState getMyEarnInviteRequest;
  final String getMyEarnInvitesError;

  final List<InvitationUsersEntity>? getInviteUserSuccess;
  final RequestState getInviteUserRequest;
  final String getInviteUserError;

  final String? explainInviteSuccess;
  final RequestState explainInviteRequest;
  final String explainInviteMessage;

  final String? addInviteSuccess;
  final RequestState addInviteRequest;
  final String addInviteMessage;

  final RequestState extractCoinsRequest;
  final String extractCoinsMessage;


  const SendInviteState({
    this.getMyEarnInviteSuccess,
    this.getMyEarnInviteRequest = RequestState.empty,
    this.getMyEarnInvitesError = "",

    this.getInviteUserSuccess = const [],
    // The list screen opens by asking for the list: before the answer it is loading, not an empty list.
    this.getInviteUserRequest = RequestState.loading,
    this.getInviteUserError = "",

    this.explainInviteSuccess = "",
    this.explainInviteRequest = RequestState.empty,
    this.explainInviteMessage = "",

    this.addInviteSuccess = "",
    this.addInviteRequest = RequestState.empty,
    this.addInviteMessage = "",

    this.extractCoinsRequest = RequestState.empty,
    this.extractCoinsMessage = "",


  });

  SendInviteState copyWith({
    EarnInviteEntity? getMyEarnInviteSuccess,
    RequestState? getMyEarnInviteRequest,
    String? getMyEarnInvitesError,

    List<InvitationUsersEntity>? getInviteUserSuccess,
    RequestState? getInviteUserRequest,
    String? getInviteUserError,

    String? explainInviteSuccess,
    RequestState? explainInviteRequest,
    String? explainInviteMessage,

    String? addInviteSuccess,
    RequestState? addInviteRequest,
    String? addInviteMessage,

    RequestState? extractCoinsRequest,
    String? extractCoinsMessage,


  }) {
    return SendInviteState(
      getMyEarnInviteSuccess: getMyEarnInviteSuccess ??
          this.getMyEarnInviteSuccess,
      getMyEarnInviteRequest: getMyEarnInviteRequest ??
          this.getMyEarnInviteRequest,
      getMyEarnInvitesError: getMyEarnInvitesError ??
          this.getMyEarnInvitesError,

      getInviteUserSuccess: getInviteUserSuccess ?? this.getInviteUserSuccess,
      getInviteUserRequest: getInviteUserRequest ?? this.getInviteUserRequest,
      getInviteUserError: getInviteUserError ?? this.getInviteUserError,

      explainInviteSuccess: explainInviteSuccess ?? this.explainInviteSuccess,
      explainInviteRequest: explainInviteRequest ?? this.explainInviteRequest,
      explainInviteMessage: explainInviteMessage ?? this.explainInviteMessage,

      addInviteSuccess: addInviteSuccess ?? this.addInviteSuccess,
      addInviteRequest: addInviteRequest ?? this.addInviteRequest,
      addInviteMessage: addInviteMessage ?? this.addInviteMessage,

      extractCoinsRequest: extractCoinsRequest ?? this.extractCoinsRequest,
      extractCoinsMessage: extractCoinsMessage ?? this.extractCoinsMessage,


    );
  }

  @override
  List<Object?> get props =>
      [
        getMyEarnInviteSuccess,
        getMyEarnInviteRequest,
        getMyEarnInvitesError,

        getInviteUserSuccess,
        getInviteUserRequest,
        getInviteUserError,

        explainInviteSuccess,
        explainInviteRequest,
        explainInviteMessage,

        addInviteSuccess,
        addInviteRequest,
        addInviteMessage,

        extractCoinsRequest,
        extractCoinsMessage,

      ];
}

part of 'invite_bloc.dart';

abstract class BaseInviteEvent {}

class GetMyEarnInviteEvent extends BaseInviteEvent {

  GetMyEarnInviteEvent();
}

class GetEarnInviteUserEvent extends BaseInviteEvent {

  GetEarnInviteUserEvent();
}

class ExplainInviteEvent extends BaseInviteEvent {

  ExplainInviteEvent();
}

class AddInviteEvent extends BaseInviteEvent {
  final String code;
  AddInviteEvent({required this.code});
}

class ExtractInviteCoinsEvent extends BaseInviteEvent {
  ExtractInviteCoinsEvent();
}

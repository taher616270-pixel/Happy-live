part of 'user_online_bloc.dart';

abstract class BaseUserOnlineEvent extends Equatable {
  final String? userId;
  const BaseUserOnlineEvent({this.userId});

  @override
  List<Object?> get props => [userId];
}

class UserOnlineEvent extends BaseUserOnlineEvent {
  const UserOnlineEvent({required super.userId});
}

class UserPresenceChangedEvent extends BaseUserOnlineEvent {
  final int online;
  final String? lastSeen;
  const UserPresenceChangedEvent({
    required super.userId,
    required this.online,
    this.lastSeen,
  });

  @override
  List<Object?> get props => [userId, online, lastSeen];
}

/// Internal: the peer left the pair's presence channel; the last-seen time is asked once.
class _PeerLeftEvent extends BaseUserOnlineEvent {
  const _PeerLeftEvent({super.userId});
}

/// Internal: the poll's tick when Pusher is off.
class _PollEvent extends BaseUserOnlineEvent {
  const _PollEvent();
}

/// Stops watching the peer (chat closed). Safe to send when nothing is watched.
class StopUserPresenceEvent extends BaseUserOnlineEvent {
  const StopUserPresenceEvent();
}

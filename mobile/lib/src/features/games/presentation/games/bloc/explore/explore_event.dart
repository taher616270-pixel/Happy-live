part of 'explore_bloc.dart';

abstract class ExploreEvent extends Equatable {
  final bool isGamesLoading, isUsersLoading;
  final String gameId;

  const ExploreEvent({
    this.isGamesLoading = true,
    this.isUsersLoading = true,
    this.gameId = '',
  });

  @override
  List<Object?> get props =>
      [
        gameId,
        isGamesLoading,
        isUsersLoading,
      ];
}

class ScrollGameEvent extends ExploreEvent {
  final bool? isScrolled;
  const ScrollGameEvent({this.isScrolled});
}

class FetchGamesEvent extends ExploreEvent {
  const FetchGamesEvent({super.isGamesLoading});
}
class FetchMoreGamersEvent extends ExploreEvent {
  const FetchMoreGamersEvent({super.isUsersLoading});
}

class StopGameEvent extends ExploreEvent {
  const StopGameEvent();
}

class FetchGamersEvent extends ExploreEvent {
  const FetchGamersEvent();
}

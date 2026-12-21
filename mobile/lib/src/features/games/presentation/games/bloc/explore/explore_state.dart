part of 'explore_bloc.dart';
class ExploreState extends Equatable {
  final GamesEntity? catalogue;
  final RequestState reqStateCatalogue;

  final List<GameDataEntity> allGames;
  final List<UserEntity> gamers;
  final RequestState reqStateGamers;
  final RequestState reqStateStopGame;
  final int pageGamers;
  final String gamersMessage;
  final String stopGameMessage;
  final int lastGamersPage;
  final int currentGamersPage;
  final bool isScrolled;
  final String isStopGamers;

  const ExploreState({
    this.catalogue,
    this.reqStateCatalogue = RequestState.loading,

    this.gamers = const [],
    this.gamersMessage = '',
    this.stopGameMessage = '',
    this.isStopGamers = '',
    this.allGames = const [],
    this.reqStateStopGame = RequestState.loading,
    this.reqStateGamers = RequestState.loading,
    this.pageGamers = 2,
    this.lastGamersPage = 1,
    this.currentGamersPage = 1,
    this.isScrolled = false,
  });

  ExploreState copyWith({
    GamesEntity? catalogue,
    RequestState? reqStateCatalogue,

    String? stopGameMessage,
    String? gamersMessage,
    RequestState? reqStateStopGame,
    List<UserEntity>? gamers,
    RequestState? reqStateGamers,
    List<GameDataEntity>? allGames,
    int? pageGamers,
    int? lastGamersPage,
    int? currentGamersPage,
    bool? isScrolled,
    String? isStopGamers,
  }) {
    return ExploreState(
      catalogue: catalogue ?? this.catalogue,
      reqStateCatalogue: reqStateCatalogue ?? this.reqStateCatalogue,

      reqStateStopGame: reqStateStopGame ?? this.reqStateStopGame,
      gamersMessage: gamersMessage ?? this.gamersMessage,
      stopGameMessage: stopGameMessage ?? this.stopGameMessage,
      gamers: gamers ?? this.gamers,
      lastGamersPage: lastGamersPage ?? this.lastGamersPage,
      currentGamersPage: currentGamersPage ?? this.currentGamersPage,
      isScrolled: isScrolled ?? this.isScrolled,
      reqStateGamers: reqStateGamers ?? this.reqStateGamers,
      pageGamers: pageGamers ?? this.pageGamers,
      allGames: allGames ?? this.allGames,
      isStopGamers: isStopGamers ?? this.isStopGamers,
    );
  }

  @override
  List<Object?> get props => [
    catalogue,
    reqStateCatalogue,
    reqStateStopGame,
    isStopGamers,
    stopGameMessage,
    gamersMessage,
    reqStateGamers,
    gamers,
    pageGamers,
    lastGamersPage,
    currentGamersPage,
    isScrolled,
  ];
}

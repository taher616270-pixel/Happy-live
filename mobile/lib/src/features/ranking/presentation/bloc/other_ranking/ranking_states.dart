part of 'ranking_bloc.dart';

class RankingStates extends Equatable {
  final RankingEntity? usersRankDD;
  final RequestState dDState;
  final NetworkExceptions? dDError;

  final RankingEntity? usersRankDh;
  final RequestState dhState;
  final NetworkExceptions? dhError;

  final RankingEntity? usersRankDW;
  final RequestState dWState;
  final NetworkExceptions? dWError;

  final RankingEntity? usersRankDM;
  final RequestState dMState;
  final NetworkExceptions? dMError;

  final RankingEntity? usersRankCD;
  final RequestState cDState;
  final NetworkExceptions? cDError;

  final RankingEntity? usersRankCh;
  final RequestState chState;
  final NetworkExceptions? chError;

  final RankingEntity? usersRankCW;
  final RequestState cWState;
  final NetworkExceptions? cWError;

  final RankingEntity? usersRankCM;
  final RequestState cMState;
  final NetworkExceptions? cMError;

  final RankingEntity? usersRankLh;
  final RequestState lhState;
  final NetworkExceptions? lhError;

  final RankingEntity? usersRankLD;
  final RequestState lDState;
  final NetworkExceptions? lDError;

  final RankingEntity? usersRankLW;
  final RequestState lWState;
  final NetworkExceptions? lWError;

  final RankingEntity? usersRankLM;
  final RequestState lMState;
  final NetworkExceptions? lMError;

  final RankingEntity? usersRankGh;
  final RequestState ghState;
  final NetworkExceptions? ghError;

  final RankingEntity? usersRankGD;
  final RequestState gDState;
  final NetworkExceptions? gDError;

  final RankingEntity? usersRankGW;
  final RequestState gWState;
  final NetworkExceptions? gWError;

  final RankingEntity? usersRankGM;
  final RequestState gMState;
  final NetworkExceptions? gMError;

  final int index;
  final int indexTimeLucky;
  final int indexTimeSender;
  final int indexTimeReceiver;

  final String imageRank;
  final String imageBackground;
  final Color? _backgroundColor;
  Color get backgroundColor =>
      _backgroundColor ?? RankingColors.boardBackgroundDefault;
  const RankingStates({
    this.usersRankCD,
    this.usersRankCM,
    this.usersRankLM,
    this.usersRankCW,
    this.usersRankLW,
    this.usersRankLD,
    this.usersRankDD,
    this.usersRankDM,
    this.usersRankDW,
    this.usersRankDh,
    this.usersRankCh,
    this.usersRankGh,
    this.usersRankLh,
    this.usersRankGD,
    this.usersRankGW,
    this.usersRankGM,
    this.cMState = RequestState.idle,
    this.cDState = RequestState.idle,
    this.cWState = RequestState.idle,
    this.dDState = RequestState.idle,
    this.dMState = RequestState.idle,
    this.dWState = RequestState.idle,
    this.dhState = RequestState.idle,
    this.chState = RequestState.idle,
    this.ghState = RequestState.idle,
    this.lhState = RequestState.idle,
    this.lDState = RequestState.idle,
    this.lWState = RequestState.idle,
    this.lMState = RequestState.idle,
    this.gWState = RequestState.idle,
    this.gDState = RequestState.idle,
    this.gMState = RequestState.idle,
    this.cDError,
    this.cMError,
    this.cWError,
    this.dDError,
    this.dMError,
    this.dWError,
    this.lWError,
    this.lMError,
    this.lDError,
    this.chError,
    this.dhError,
    this.ghError,
    this.lhError,
    this.gMError,
    this.gWError,
    this.gDError,
    this.index = 0,
    this.indexTimeReceiver = 0,
    this.indexTimeSender = 0,
    this.indexTimeLucky = 0,
    this.imageRank = RankingAssets.backgroundCharmRAnk,
    this.imageBackground = RankingAssets.wealthRankingBackground,
    Color? backgroundColor,
  }) : _backgroundColor = backgroundColor;

  RankingStates copyWith({
    RankingEntity? usersRankDh,
    RequestState? dhState,
    NetworkExceptions? dhError,
    RankingEntity? usersRankDD,
    RequestState? dDState,
    NetworkExceptions? dDError,
    RankingEntity? usersRankDW,
    RequestState? dWState,
    NetworkExceptions? dWError,
    RankingEntity? usersRankDM,
    RequestState? dMState,
    NetworkExceptions? dMError,
    RankingEntity? usersRankCh,
    RequestState? chState,
    NetworkExceptions? chError,
    RankingEntity? usersRankCD,
    RequestState? cDState,
    NetworkExceptions? cDError,
    RankingEntity? usersRankCW,
    RequestState? cWState,
    NetworkExceptions? cWError,
    RankingEntity? usersRankCM,
    RequestState? cMState,
    NetworkExceptions? cMError,
    RankingEntity? usersRankLh,
    RequestState? lhState,
    NetworkExceptions? lhError,
    RankingEntity? usersRankLD,
    RequestState? lDState,
    NetworkExceptions? lDError,
    RankingEntity? usersRankLW,
    RequestState? lWState,
    NetworkExceptions? lWError,
    RankingEntity? usersRankLM,
    RequestState? lMState,
    NetworkExceptions? lMError,
    RankingEntity? usersRankGh,
    RequestState? ghState,
    NetworkExceptions? ghError,
    RankingEntity? usersRankGD,
    RequestState? gDState,
    NetworkExceptions? gDError,
    RankingEntity? usersRankGM,
    RequestState? gMState,
    NetworkExceptions? gMError,
    RankingEntity? usersRankGW,
    RequestState? gWState,
    NetworkExceptions? gWError,
    int? index,
    int? indexTimeLucky,
    int? indexTimeSender,
    int? indexTimeReceiver,
    String? imageRank,
    String? imageBackground,
    Color? backgroundColor,
  }) {
    return RankingStates(
      usersRankDD: usersRankDD ?? this.usersRankDD,
      usersRankDM: usersRankDM ?? this.usersRankDM,
      usersRankDW: usersRankDW ?? this.usersRankDW,
      usersRankCD: usersRankCD ?? this.usersRankCD,
      usersRankCM: usersRankCM ?? this.usersRankCM,
      usersRankCW: usersRankCW ?? this.usersRankCW,
      usersRankLW: usersRankLW ?? this.usersRankLW,
      usersRankLM: usersRankLM ?? this.usersRankLM,
      usersRankLD: usersRankLD ?? this.usersRankLD,
      usersRankGD: usersRankGD ?? this.usersRankGD,
      usersRankGW: usersRankGW ?? this.usersRankGW,
      usersRankGM: usersRankGM ?? this.usersRankGM,
      chError: chError ?? this.chError,
      gDError: gDError ?? this.gDError,
      gWError: gWError ?? this.gWError,
      gMError: gMError ?? this.gMError,
      chState: chState ?? this.chState,
      usersRankCh: usersRankCh ?? this.usersRankCh,
      dhError: dhError ?? this.dhError,
      dhState: dhState ?? this.dhState,
      usersRankDh: usersRankDh ?? this.usersRankDh,
      usersRankGh: usersRankGh ?? this.usersRankGh,
      ghState: ghState ?? this.ghState,
      ghError: ghError ?? this.ghError,
      usersRankLh: usersRankLh ?? this.usersRankLh,
      lhState: lhState ?? this.lhState,
      lhError: lhError ?? this.lhError,
      dDState: dDState ?? this.dDState,
      dMState: dMState ?? this.dMState,
      dWState: dWState ?? this.dWState,
      cDState: cDState ?? this.cDState,
      cMState: cMState ?? this.cMState,
      cWState: cWState ?? this.cWState,
      dDError: dDError ?? this.dDError,
      dMError: dMError ?? this.dMError,
      dWError: dWError ?? this.dWError,
      cDError: cDError ?? this.cDError,
      cMError: cMError ?? this.cMError,
      cWError: cWError ?? this.cWError,
      lDState: lDState ?? this.lDState,
      lMState: lMState ?? this.lMState,
      lWState: lWState ?? this.lWState,
      gDState: gDState ?? this.gDState,
      gWState: gWState ?? this.gWState,
      gMState: gMState ?? this.gMState,
      index: index ?? this.index,
      indexTimeReceiver: indexTimeReceiver ?? this.indexTimeReceiver,
      indexTimeSender: indexTimeSender ?? this.indexTimeSender,
      indexTimeLucky: indexTimeLucky ?? this.indexTimeLucky,
      imageRank: imageRank ?? this.imageRank,
      imageBackground: imageBackground ?? this.imageBackground,
      backgroundColor: backgroundColor ?? _backgroundColor,
    );
  }

  @override
  List<Object?> get props => [
    usersRankDh,
    dhState,
    dhError,
    usersRankCh,
    chState,
    chError,
    usersRankGh,
    ghState,
    ghError,
    usersRankLh,
    lhState,
    lhError,
    usersRankDD,
    dDState,
    dDError,
    usersRankDW,
    dWState,
    dWError,
    usersRankDM,
    dMState,
    dMError,
    usersRankCD,
    cDState,
    cDError,
    usersRankCW,
    cWState,
    cWError,
    usersRankCM,
    cMState,
    cMError,
    usersRankLD,
    lDState,
    lDError,
    usersRankLW,
    lWState,
    lWError,
    usersRankLM,
    lMState,
    lMError,
    index,
    indexTimeLucky,
    indexTimeReceiver,
    indexTimeSender,
    imageRank,
    imageBackground,
    _backgroundColor,
    gDError,
    gDState,
    usersRankGD,
    gWError,
    gWState,
    usersRankGW,
    gMError,
    gMState,
    usersRankGM,
  ];
}

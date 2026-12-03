/// The keys the panel lists the podium frames and the stage behind them under (`ranking.frame.<board>.<place>`, declared by the server feature `slots.app_icons`): three frames
/// (first, second, third place) and one background for each of the four boards, the same in every period (`ranking.background.<board>`). A board without a style of its own (the agency and couples ones) has none.
abstract final class RankingFrames {
  const RankingFrames._();

  static const Map<int, String> _boards = {1: 'wealth', 2: 'charm', 3: 'games', 5: 'lucky'};
  static const Map<int, String> _places = {1: 'first', 2: 'second', 3: 'third'};

  /// The key of [place] (1..3) on the board of style slot [legacyIndex], or null where the panel cannot swap it.
  static String? key(int? legacyIndex, int place) {
    final board = _boards[legacyIndex];
    final name = _places[place];
    return board == null || name == null ? null : 'ranking.frame.$board.$name';
  }

  /// The key of the background behind the podium of the board of style slot [legacyIndex], or null where the panel cannot swap it.
  static String? backgroundKey(int? legacyIndex) {
    final board = _boards[legacyIndex];
    return board == null ? null : 'ranking.background.$board';
  }
}

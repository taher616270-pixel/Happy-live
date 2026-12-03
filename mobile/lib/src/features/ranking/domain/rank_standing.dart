import 'package:equatable/equatable.dart';
import 'package:general/src/core/utils/app_num.dart';

/// A row's place on a leaderboard, and the only figures the server is still
/// willing to attach to it.
///
/// The boards used to publish every row's absolute total, so opening a board
/// told you exactly what the person above you had spent or earned. The server
/// stopped sending those keys entirely (they are ABSENT, not zero):
///
///   * `score`/`score_text`   — only on rows the viewer is allowed to see a
///                              figure for: their own row, and a host's row
///                              when the viewer runs that host's agency.
///   * `gap_to_above`         — only on the viewer's own row, and `null` when
///                              there is nothing to chase (rank 1, unranked,
///                              or the first row of a later page).
///
/// Every field here is nullable on purpose. Parsing must never *require* a key
/// that the server may legitimately omit — that is what would put a crash in
/// front of every user on every board at once.
class RankStanding extends Equatable {
  /// 1-based rank. `null` when the row is not on the board.
  final int? rank;

  /// The row belongs to the person looking at it.
  final bool isMe;

  final int? score;
  final String? scoreText;

  /// How much more this row needs to pass the row above it. Always >= 1 when
  /// present: the server adds one so "you are level with them" never reads as
  /// a gap of zero.
  final int? gapToAbove;
  final String? gapToAboveText;

  const RankStanding({
    this.rank,
    this.isMe = false,
    this.score,
    this.scoreText,
    this.gapToAbove,
    this.gapToAboveText,
  });

  /// Reads whatever of the contract is present. A row carrying nothing but a
  /// name parses to [RankStanding.empty] rather than throwing.
  factory RankStanding.fromJson(Map<String, dynamic>? json) {
    if (json == null) return const RankStanding();

    final int? score = _asInt(json['score']);
    final int? gap = _asInt(json['gap_to_above']);

    return RankStanding(
      // A placeholder row ships rank 0; that is "no position", not first place.
      rank: _positiveOrNull(_asInt(json['rank'])),
      isMe: _asBool(json['is_me']),
      score: score,
      // The board is abbreviated HERE, from the raw figure, and only falls back
      // to the server's own string when the number itself is missing. Two
      // formatters - PHP's numToString rounds to two places, this one to one -
      // put "1.23M" on one row and "1.2M" on the next of the same list.
      scoreText: score != null
          ? abbreviate(score)
          : _text(json['score_text']),
      gapToAbove: gap,
      gapToAboveText: gap != null
          ? abbreviateGap(gap)
          : _text(json['gap_to_above_text']),
    );
  }

  /// The agency board ships a raw figure rather than a pre-abbreviated one, and
  /// only to the people who run that agency. Everyone else gets the key
  /// omitted, which lands here as a null score and renders as nothing.
  ///
  /// [gap] is the step to the agency above and is NOT gated: it is a
  /// difference, not a total, and the board exists to show it.
  factory RankStanding.absolute({int? rank, num? score, num? gap}) =>
      RankStanding(
        rank: _positiveOrNull(rank),
        score: score?.round(),
        scoreText: score == null ? null : abbreviate(score),
        gapToAbove: gap?.round(),
        gapToAboveText: gap == null ? null : abbreviateGap(gap),
      );

  /// 1 234 567 -> "1.2M", 12 345 -> "12,345" (AppNum.adaptive, floored). One decimal place, and a bare unit when that place
  /// is a zero: "2M", never "2.0M". This is the only place a board figure is
  /// shortened - it used to live copy-pasted in six widgets, each free to
  /// disagree with the next.
  static String abbreviate(num value) => AppNum.adaptive(value, floor: true);

  /// The step still missing is never shown below what it is: rounded, not floored (a figure achieved is floored, a distance to cover is not).
  static String abbreviateGap(num value) => AppNum.adaptive(value);

  /// Leader of the board. The one row that is shown as a standing instead of a
  /// figure — nobody is above it, so there is no gap to print.
  bool get isLeader => rank == 1;

  /// The viewer is allowed to see this row's figure.
  bool get hasScore => (scoreText ?? '').isNotEmpty;

  /// There is a row above and the server told us how far.
  bool get hasGap => (gapToAbove ?? 0) > 0 && (gapToAboveText ?? '').isNotEmpty;

  bool get isRanked => (rank ?? 0) > 0;

  /// There is something to render in the trailing slot. Callers that wrap the
  /// slot in a pill or a bordered box ask this first, so an empty decoration
  /// is not left sitting next to a name.
  bool get isInformative =>
      isLeader || hasScore || hasGap || (isMe && !isRanked);

  RankStanding copyWith({int? rank, bool? isMe}) => RankStanding(
        rank: rank ?? this.rank,
        isMe: isMe ?? this.isMe,
        score: score,
        scoreText: scoreText,
        gapToAbove: gapToAbove,
        gapToAboveText: gapToAboveText,
      );

  @override
  List<Object?> get props =>
      [rank, isMe, score, scoreText, gapToAbove, gapToAboveText];
}

int? _asInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.round();
  return int.tryParse(v.toString());
}

int? _positiveOrNull(int? v) => (v != null && v > 0) ? v : null;

bool _asBool(dynamic v) {
  if (v is bool) return v;
  if (v is num) return v != 0;
  final s = v?.toString().toLowerCase();
  return s == 'true' || s == '1';
}

String? _text(dynamic v) {
  if (v == null) return null;
  final s = v.toString().trim();
  return s.isEmpty ? null : s;
}

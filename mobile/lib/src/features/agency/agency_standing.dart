import 'package:general/src/components/board_standing/app_standing_label.dart';
import 'package:equatable/equatable.dart';
import 'package:general/src/core/index.dart';

/// Where a row stands on the agencies list, and the only figures the server
/// attaches to it: the place, whether the row is the reader's, its figure
/// when the reader may see it, and how far the row above is ahead. The
/// strings follow [AppNum.adaptive]: in full below 100K, short from it; the achieved figure is cut (never reads more than it is), the gap
/// is rounded.
class AgencyStanding extends Equatable {
  final int? rank;
  final bool isMe;
  final String? scoreText;
  final String? gapText;

  const AgencyStanding({this.rank, this.isMe = false, this.scoreText, this.gapText});

  factory AgencyStanding.fromJson(Map<String, dynamic>? json) {
    if (json == null) return const AgencyStanding();
    final score = _asInt(json['score']);
    final gap = _asInt(json['gap_to_above']);
    final place = _asInt(json['rank']);
    return AgencyStanding(
      rank: (place != null && place > 0) ? place : null,
      isMe: parseValue<bool>(json['is_me'], false),
      scoreText: score != null ? AppNum.adaptive(score, floor: true) : _text(json['score_text']),
      gapText: (gap ?? 0) > 0 ? AppNum.adaptive(gap!) : null,
    );
  }

  /// A figure given as a number, not as server text (the agency list ships raw numbers).
  factory AgencyStanding.absolute({int? rank, num? score, num? gap}) => AgencyStanding(
        rank: (rank != null && rank > 0) ? rank : null,
        scoreText: score == null ? null : AppNum.adaptive(score, floor: true),
        gapText: (gap ?? 0) > 0 ? AppNum.adaptive(gap!) : null,
      );

  bool get isLeader => rank == 1;
  bool get isRanked => (rank ?? 0) > 0;
  bool get _hasScore => (scoreText ?? '').isNotEmpty;
  bool get _hasGap => (gapText ?? '').isNotEmpty;

  /// There is something to draw in the trailing slot.
  bool get isInformative => isLeader || _hasScore || _hasGap || (isMe && !isRanked);

  @override
  List<Object?> get props => [rank, isMe, scoreText, gapText];
}

int? _asInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.round();
  return int.tryParse(v.toString());
}

String? _text(dynamic v) {
  final s = v?.toString().trim();
  return (s == null || s.isEmpty) ? null : s;
}

/// The trailing slot of a agencies row: the kit's [AppStandingLabel] fed from a [AgencyStanding].
class AgencyStandingLabel extends StatelessWidget {
  final AgencyStanding standing;
  final Widget? unitIcon;
  final Color color;
  final Color? gapColor;
  final TextStyle? textStyle;
  final CrossAxisAlignment align;
  final double iconSize;
  final bool centered;

  const AgencyStandingLabel({
    super.key,
    required this.standing,
    required this.color,
    this.unitIcon,
    this.gapColor,
    this.textStyle,
    this.align = CrossAxisAlignment.end,
    this.iconSize = 14,
    this.centered = false,
  });

  @override
  Widget build(BuildContext context) => AppStandingLabel(
        position: standing.rank,
        isMe: standing.isMe,
        scoreText: standing.scoreText,
        gapText: standing.gapText,
        color: color,
        unitIcon: unitIcon,
        gapColor: gapColor,
        textStyle: textStyle,
        align: align,
        iconSize: iconSize,
        centered: centered,
      );
}

import 'package:general/src/components/board_standing/board_standing_strings.dart';
import 'package:general/src/core/index.dart';

/// The trailing slot of a list row that is ordered by a figure.
///
/// Every row says the same sentence, in the same shape:
///
///     To reach the person above : 4.5M 💎
///
/// A label, a colon, an abbreviated figure, and the board's own unit mark. The
/// figure is the step to the row IMMEDIATELY above — never the climb to first
/// place. "Pass the one person ahead of you" is tonight's work; "you are 4.2M
/// behind the leader" is a reason to close the app.
///
/// One line, on every row, for every reader. It used to be two lines of alarm
/// pink saying "20K left for you", drawn on one row out of ten — the reader's,
/// the only row the server computed a distance for. A board that answers "what
/// does it take to move up" for one row answers nothing.
///
/// On a podium card, a column a hundred points wide, the sentence does not
/// fit beside its figure and is stacked instead: the label over the figure
/// and its unit mark, both centred.
///
/// The exceptions:
///
///   * rank 1        — "Top 1". Nobody is above them, so there is no step, and
///                     their total is not published either.
///   * your own row  — a second line ABOVE the step: "My total : 0 💎". You are
///                     the one person entitled to your own figure, and seeing
///                     it next to the distance is what makes the distance mean
///                     something. This is the only row that gets two lines.
///   * a row you are — its absolute figure, plus the step. An agency owner is
///     entitled to     entitled to their own hosts' real numbers; that is the
///     see             owner's explicit exception and it survives untouched.
///   * you, unranked — "Not ranked yet". No row above means no step to print,
///                     and saying so is the whole message.
///
/// Renders nothing rather than a placeholder when there is nothing to say: a
/// dash or a zero in this slot reads as "this person scored nothing", which is
/// a different claim and usually a false one.
class AppStandingLabel extends StatelessWidget {
  /// 1-based place on the list; null when the row is not on it.
  final int? position;

  /// The row belongs to the person looking at it.
  final bool isMe;

  /// The row's figure, already shortened ([compactFigure]); null when the viewer may not see it.
  final String? scoreText;

  /// How much the row above is ahead, already shortened; null when there is no row above.
  final String? gapText;

  /// The board's unit mark (coin / diamond / heart / game pad), drawn after
  /// every figure so the number is read in the currency of the board it sits
  /// on. Never drawn on its own — a unit with no number is decoration.
  final Widget? unitIcon;

  final Color color;

  /// The step's own tint, for surfaces where the figure's colour would be
  /// wrong for it. Falls back to [color], which every caller has already
  /// chosen to be readable on its own background.
  final Color? gapColor;

  final TextStyle? textStyle;
  final CrossAxisAlignment align;
  final double iconSize;

  /// Top-three podium cards centre their content; list rows align to the edge.
  final bool centered;

  const AppStandingLabel({
    super.key,
    this.position,
    this.isMe = false,
    this.scoreText,
    this.gapText,
    required this.color,
    this.unitIcon,
    this.gapColor,
    this.textStyle,
    this.align = CrossAxisAlignment.end,
    this.iconSize = 14,
    this.centered = false,
  });

  bool get _hasScore => (scoreText ?? '').isNotEmpty;
  bool get _isLeader => position == 1;
  bool get _hasGap => (gapText ?? '').isNotEmpty;
  bool get _isRanked => (position ?? 0) > 0;

  @override
  Widget build(BuildContext context) {
    final base = (textStyle ?? context.bodySmall.bold.size(13)).copyWith(
      color: color,
    );

    final rows = <Widget>[];

    if (_hasScore) {
      rows.add(
        _figure(
          context,
          // Only your own figure is announced as yours. A host's row seen by
          // their agency owner carries the bare number: "My total" in front of
          // somebody else's earnings would be a lie about whose they are.
          label: isMe ? BoardStandingStrings.standingMyTotal.tr() : null,
          value: scoreText!,
          style: base,
          tint: color,
        ),
      );
    }

    if (_isLeader) {
      rows.add(
        TextWidget(
          BoardStandingStrings.standingTopOne.tr(),
          isTranslate: false,
          style: base,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
        ),
      );
    } else if (_hasGap) {
      rows.add(
        _figure(
          context,
          label: BoardStandingStrings.standingToReachAbove.tr(),
          value: gapText!,
          style: base,
          tint: gapColor ?? color,
        ),
      );
    } else if (isMe && !_isRanked) {
      // You opened the board and you are not on it. A step needs a row above,
      // and there is no row.
      rows.add(
        TextWidget(
          BoardStandingStrings.standingNotPlacedYet,
          // Set one point under the figure, in the same solid ink: the caller chose [color] to read on its surface, and a layer of
          // alpha over it is the one thing that would stop it reading there (3.4:1 on the board colours).
          style: base.copyWith(fontSize: (base.fontSize ?? 13) - 1),
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
        ),
      );
    }

    if (rows.isEmpty) return const SizedBox.shrink();
    if (rows.length == 1) return rows.first;

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: centered ? CrossAxisAlignment.center : align,
      children: [rows.first, 2.hBox, rows.last],
    );
  }

  /// `label : value 💎`, and on a podium card
  ///
  ///     label
  ///     value 💎
  ///
  /// Three siblings in a Row rather than one interpolated string: the Row
  /// flips with the locale, so in Arabic and Urdu the label lands on the right
  /// and the figure to its left, with no bidi guesswork about where a Latin
  /// "4.5M" belongs inside an Arabic sentence. The colon travels with the
  /// label, which is the only run it is ever adjacent to.
  ///
  /// The figure and its unit mark are measured first and keep what they
  /// measure; the label takes whatever is left of the slot, and the dots are
  /// what is left of the label when even that is not enough. They used to be
  /// two Flexibles of the same flex, which handed the label half of the room
  /// however little the figure needed of its half: "To pass abo..." in a slot
  /// that had room to spare.
  ///
  /// A podium card is a narrow column (a hundred points on a 400pt handset,
  /// and the sentence alone is 66 of them in English), so there the label and
  /// the figure do not share a line. The label goes on top, with no colon
  /// (nothing follows it on its line), the figure and its mark under it, both
  /// centred. A centred label that is given no width to keep (a pill that is
  /// as wide as what is in it) has all the room it asks for and stays on one
  /// line.
  Widget _figure(
    BuildContext context, {
    required String? label,
    required String value,
    required TextStyle style,
    required Color tint,
  }) {
    final line = style.copyWith(color: tint);
    final along = centered ? MainAxisAlignment.center : MainAxisAlignment.end;

    // The figure and the unit mark it is read in, as one piece. Flexible only
    // so that a slot too narrow for even this ends in an ellipsis, which is the
    // honest outcome, and not in an overflow stripe.
    final figure = Row(
      mainAxisSize: MainAxisSize.min,
      mainAxisAlignment: along,
      children: [
        Flexible(
          // The figure is Latin digits and a unit letter: an isolate of its own, so
          // an Arabic or Urdu neighbour never reorders "16K" or drags its letter.
          child: Directionality(
            textDirection: TextDirection.ltr,
            child: TextWidget(
              value,
              isTranslate: false,
              style: line,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ),
        if (unitIcon != null) ...[4.wBox, unitIcon!],
      ],
    );
    if (label == null) return figure;

    // The label is a sentence in all six languages and the figure is the part
    // that must never be cut, so it is set three points under the figure and
    // unbolded.
    final small = line.copyWith(
      fontSize: (line.fontSize ?? 13) - 3,
      fontWeight: FontWeight.w400,
    );

    return LayoutBuilder(
      builder: (_, box) {
        if (centered && box.hasBoundedWidth) {
          return Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.center,
            children: [
              TextWidget(
                label,
                isTranslate: false,
                style: small,
                textAlign: TextAlign.center,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
              figure,
            ],
          );
        }

        return Row(
          mainAxisSize: MainAxisSize.min,
          mainAxisAlignment: along,
          children: [
            Flexible(
              child: TextWidget(
                '$label : ',
                isTranslate: false,
                style: small,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
              ),
            ),
            // Not Flexible: a Row lays out what is not flexible first, at its
            // own width, and hands what is left to what is. The cap is the
            // slot itself, so when nothing fits it is the figure that gives
            // way, after the label has.
            ConstrainedBox(
              constraints: BoxConstraints(maxWidth: box.maxWidth),
              child: figure,
            ),
          ],
        );
      },
    );
  }
}

/// 1 234 567 -> "1.2M": [AppNum.compact], the one short form of the app.
String compactFigure(num value) => AppNum.compact(value);

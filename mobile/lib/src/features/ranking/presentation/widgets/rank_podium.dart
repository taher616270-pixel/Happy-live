import 'package:general/src/features/ranking/ranking_colors.dart';
import 'dart:math' as math;

import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/domain/entities/user_top_entity.dart';
import 'package:general/src/features/ranking/ranking_assets.dart';
import 'package:general/src/features/ranking/ranking_frames.dart';

import 'rank_picture.dart';
import 'rank_standing_widget.dart';
import 'rank_vip_badge.dart';

/// The platform of the first three places. Every size is derived from the screen width (W) and from the frame art's own canvas, so the
/// avatar lands in the frame's hole and the name columns start under the art, never over it: no negative offset, nothing drawn outside
/// its own box. The art is one set for every board; a board differs only by its unit icon.
class RankPodium extends StatelessWidget {
  final List<UserTopEntity> top;
  final Widget? unitIcon;

  /// The board's style slot ([RankingFrames.boardOf]): the frames the panel uploaded for it replace the bundled ones. Null: the bundled art.
  final int? legacyIndex;

  const RankPodium({super.key, required this.top, this.unitIcon, this.legacyIndex});

  /// The frame canvases (width over height) and where their art ends: measured on the files.
  static const double _firstRatio = 750 / 400;
  static const double _otherRatio = 450 / 400;
  static const double _holeOverHeight = 0.288;
  static const double _firstArtEnd = 0.885;
  static const double _otherArtEnd = 0.9;

  static const double _topGap = 8;
  static const double _firstColumn = 150;
  static const double _otherColumn = 130;
  static const double _otherInset = 6;
  static const double _gapDot = 46;

  /// The two kit lines (the label and the figure) the reader's own standing adds under the column of the second or third place.
  static const double readerStandingHeight = 40;

  /// Whether the reader is one of the second and third places: their column carries a standing line the others do not.
  static bool readerBelow(List<UserTopEntity> top) {
    for (var i = 1; i < top.length && i < 3; i++) {
      if ((top[i].userId ?? 0) > 0 && top[i].standing.isMe) return true;
    }
    return false;
  }

  /// Height of the platform for a screen of width [w]: it ends where the sheet begins. [readerBelow] grows it by the reader's standing
  /// line, under that column only: nothing above it moves.
  static double heightFor(double w, {bool readerBelow = false}) {
    final h1 = (w - 30) / _firstRatio;
    final h2 = 0.45 * w / _otherRatio;
    return _otherColumnTop(w, h1, h2) + 48 + (readerBelow ? readerStandingHeight : 0);
  }

  static double _firstColumnTop(double h1) => _topGap + _firstArtEnd * h1 + 2;
  static double _otherFrameTop(double h1) => _firstColumnTop(h1) + 62 + 4;
  static double _otherColumnTop(double w, double h1, double h2) =>
      _otherFrameTop(h1) + _otherArtEnd * h2 + 2;

  UserTopEntity? _at(int i) {
    if (i >= top.length) return null;
    return (top[i].userId ?? 0) > 0 ? top[i] : null;
  }

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, box) {
        final w = box.maxWidth;
        final f1w = w - 30;
        final h1 = f1w / _firstRatio;
        final f2w = 0.45 * w;
        final h2 = f2w / _otherRatio;
        final t23 = _otherFrameTop(h1);
        final c23 = _otherColumnTop(w, h1, h2);
        return SizedBox(
          height: heightFor(w, readerBelow: readerBelow(top)),
          child: Stack(
            children: [
              // The second and third places are drawn first: nothing of theirs may cover the first place's name.
              _other(
                context,
                _at(1),
                2,
                RankingAssets.rankWealthFrame2,
                f2w,
                h2,
                t23,
                c23,
                atStart: true,
              ),
              _other(
                context,
                _at(2),
                3,
                RankingAssets.rankWealthFrame3,
                f2w,
                h2,
                t23,
                c23,
                atStart: false,
              ),
              _first(context, w, f1w, h1),
            ],
          ),
        );
      },
    );
  }

  Widget _first(BuildContext context, double w, double f1w, double h1) {
    final user = _at(0);
    final left = (w - f1w) / 2;
    final children = <Widget>[];
    if (user == null) {
      children.add(
        Positioned(
          top: _topGap + h1 / 2 - _gapDot / 2,
          left: (w - _gapDot) / 2,
          child: const _GapDot(key: ValueKey('rank_gap_1'), number: 1),
        ),
      );
    } else {
      children.add(
        Positioned(
          top: _topGap,
          left: left,
          width: f1w,
          height: h1,
          child: _Framed(
            key: const ValueKey('rank_first_frame'),
            user: user,
            frame: RankingAssets.rankWealthFrame1,
            frameKey: RankingFrames.key(legacyIndex, 1),
            hole: _holeOverHeight * h1 + 2,
          ),
        ),
      );
      children.add(
        Positioned(
          top: _firstColumnTop(h1),
          left: (w - _firstColumn) / 2,
          width: _firstColumn,
          child: _Column(user: user, first: true, unitIcon: unitIcon),
        ),
      );
    }
    return Stack(clipBehavior: Clip.none, children: children).positionedFill();
  }

  Widget _other(
    BuildContext context,
    UserTopEntity? user,
    int place,
    String frame,
    double fw,
    double fh,
    double frameTop,
    double columnTop, {
    required bool atStart,
  }) {
    if (user == null) {
      return PositionedDirectional(
        top: frameTop + fh / 2 - _gapDot / 2,
        start: atStart ? _otherInset + (fw - _gapDot) / 2 : null,
        end: atStart ? null : _otherInset + (fw - _gapDot) / 2,
        child: _GapDot(key: ValueKey('rank_gap_$place'), number: place),
      );
    }
    final inset = _otherInset + (fw - _otherColumn) / 2;
    return Positioned.fill(
      child: Stack(
        children: [
          PositionedDirectional(
            top: frameTop,
            start: atStart ? _otherInset : null,
            end: atStart ? null : _otherInset,
            width: fw,
            height: fh,
            child: _Framed(
              key: ValueKey('rank_frame_$place'),
              user: user,
              frame: frame,
              frameKey: RankingFrames.key(legacyIndex, place),
              hole: _holeOverHeight * fh + 2,
            ),
          ),
          PositionedDirectional(
            top: columnTop,
            start: atStart ? inset : null,
            end: atStart ? null : inset,
            width: _otherColumn,
            child: _Column(user: user, first: false, unitIcon: unitIcon),
          ),
        ],
      ),
    );
  }
}

extension on Widget {
  Widget positionedFill() => Positioned.fill(child: this);
}

/// The avatar under the frame art: the art's hole is [hole] wide and centred, so the avatar fills it.
class _Framed extends StatelessWidget {
  final UserTopEntity user;
  final String frame;
  final String? frameKey;
  final double hole;

  const _Framed({
    super.key,
    required this.user,
    required this.frame,
    required this.frameKey,
    required this.hole,
  });

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap:
          () => Methods().userProfileNavigator(
            context: context,
            userId: '${user.userId}',
          ),
      child: Stack(
        alignment: Alignment.center,
        children: [
          UserImage(
            image: user.avatar ?? '',
            displayName: user.name ?? '',
            imageSize: hole,
            boxFit: BoxFit.cover,
            borderRadius: AppRadius.full.radius,
          ),
          Positioned.fill(
            child: RankPicture(
              iconKey: frameKey,
              asset: frame,
              fit: BoxFit.fill,
              filterQuality: FilterQuality.medium,
            ),
          ),
        ],
      ),
    );
  }
}

/// Name, badges and (for the first place, and for whoever is reading) the standing, written on the stage: the ink is the fixed light one the
/// stage guarantees, or a VIP's own colour while it still reads on the stage's dark.
/// The width of the badge row of a place, and of one level plate in it: the VIP plate gets what is left after the two level plates.
double _badgeRowWidth(bool first) => first ? 150 : 130;
const double _levelBadgeWidth = 30;

class _Column extends StatelessWidget {
  final UserTopEntity user;
  final bool first;
  final Widget? unitIcon;

  const _Column({
    required this.user,
    required this.first,
    required this.unitIcon,
  });

  @override
  Widget build(BuildContext context) {
    final vip = Methods.safeHexColor(user.colorName);
    final ink =
        vip == null
            ? RankingColors.headerInk
            : ColorManager.readableInk(vip, [RankingColors.underArt]);
    final standing = user.standing;
    final showStanding = first || standing.isMe;
    final hasBadges =
        (user.receiverImage ?? '').isNotEmpty ||
        (user.senderImage ?? '').isNotEmpty ||
        (first &&
            (user.extras.text('vip_level_img').isNotEmpty ||
                (user.dataAchievement ?? const []).any((a) => (a.image ?? '').isNotEmpty)));
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        ConstrainedBox(
          constraints: BoxConstraints(maxWidth: first ? 140 : 120),
          child: TextWidget(
            user.name ?? '',
            isTranslate: false,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            textAlign: TextAlign.center,
            style: context.bodyLarge.bold.size(first ? 16 : 15).colorExt(ink),
          ),
        ),
        // The badge row takes room only when the person has a badge: an empty one left a gap between the name and the standing.
        if (hasBadges) ...[
          AppSpace.xs.hBox,
          SizedBox(
            height: 20,
            width: _badgeRowWidth(first),
            child: SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              physics: const NeverScrollableScrollPhysics(),
              child: Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  _badge('levels.badge', {
                    'image': user.receiverImage,
                    'width': _levelBadgeWidth,
                    'height': 20.0,
                  }),
                  _badge('levels.badge', {
                    'image': user.senderImage,
                    'width': _levelBadgeWidth,
                    'height': 20.0,
                  }),
                  if (first && user.extras.text('vip_level_img').isNotEmpty)
                    _badge('vip.badge', rankVipBadgeArgs(user.extras, 20.0, maxWidth: _badgeRowWidth(first) - 2 * _levelBadgeWidth)),
                  if (first)
                    for (final a in user.dataAchievement ?? const [])
                      if ((a.image ?? '').isNotEmpty)
                        Padding(
                          padding: EdgeInsetsDirectional.only(
                            start: AppSpace.xs.w,
                          ),
                          child: ImageViewWidget(
                            url: a.image ?? '',
                            height: 20,
                            width: 20,
                          ),
                        ),
                ],
              ),
            ),
          ),
        ],
        if (showStanding) ...[
          AppSpace.xs.hBox,
          RankStandingWidget(
            standing: standing,
            centered: true,
            color: RankingColors.headerInk,
            textStyle: context.bodySmall.bold.size(13),
            unitIcon: unitIcon,
          ),
        ],
      ],
    );
  }

  Widget _badge(String place, Map<String, Object?> args) => Padding(
    padding: EdgeInsetsDirectional.only(start: AppSpace.xs.w),
    child: PlaceView(place, args: args),
  );
}

/// A place nobody holds: a dotted ring with its number, and no art and no words.
class _GapDot extends StatelessWidget {
  final int number;

  const _GapDot({super.key, required this.number});

  @override
  Widget build(BuildContext context) {
    final ink = RankingColors.headerInk.withValues(alpha: 0.45);
    return SizedBox(
      width: RankPodium._gapDot,
      height: RankPodium._gapDot,
      child: CustomPaint(
        painter: _DashedRing(ink),
        child: Center(
          child: TextWidget(
            '$number',
            isTranslate: false,
            style: context.bodyLarge.bold
                .size(18)
                .colorExt(RankingColors.headerInk),
          ),
        ),
      ),
    );
  }
}

class _DashedRing extends CustomPainter {
  final Color color;

  _DashedRing(this.color);

  @override
  void paint(Canvas canvas, Size size) {
    final paint =
        Paint()
          ..color = color
          ..style = PaintingStyle.stroke
          ..strokeWidth = 2;
    final rect = Offset.zero & size;
    const dashes = 16;
    const sweep = 2 * math.pi / dashes;
    for (var i = 0; i < dashes; i++) {
      canvas.drawArc(rect.deflate(1), i * sweep, sweep * 0.55, false, paint);
    }
  }

  @override
  bool shouldRepaint(_DashedRing old) => old.color != color;
}

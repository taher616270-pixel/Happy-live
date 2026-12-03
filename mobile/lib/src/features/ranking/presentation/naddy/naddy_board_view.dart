import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/utils/app_num.dart';
import 'package:general/src/features/ranking/domain/entities/user_top_entity.dart';
import 'package:general/src/features/ranking/presentation/components/rank_board_view.dart';
import 'package:general/src/features/ranking/presentation/widgets/rank_picture.dart';
import 'package:general/src/features/ranking/presentation/widgets/rank_self_row.dart';
import 'package:general/src/features/ranking/presentation/widgets/rank_vip_badge.dart';
import 'package:general/src/features/ranking/ranking_assets.dart';
import 'package:general/src/features/ranking/ranking_colors.dart';
import 'package:general/src/features/ranking/ranking_frames.dart';
import 'package:general/src/features/ranking/ranking_strings.dart';

import 'naddy_chrome.dart';

/// One board of the Naddy Star ranking page: the gold period capsule, the three periods (one page each), and the reader's own gold bar pinned under them.
/// The data, the periods and the unit icon are the same the other looks draw; only the drawing differs.
class NaddyBoardView extends StatefulWidget {
  final TabController controller;
  final TabController rankController;

  /// The periods the capsule shows, in its order (the hour is not one of them in this look).
  final List<RankPeriod> periods;
  final int legacyIndex;

  const NaddyBoardView({super.key, required this.controller, required this.rankController, required this.periods, required this.legacyIndex});

  @override
  State<NaddyBoardView> createState() => _NaddyBoardViewState();
}

class _NaddyBoardViewState extends State<NaddyBoardView> with AutomaticKeepAliveClientMixin {
  @override
  bool get wantKeepAlive => true;

  @override
  Widget build(BuildContext context) {
    super.build(context);
    return Column(
      children: [
        const SizedBox(height: 4),
        NaddyPeriodCapsule(controller: widget.controller),
        const SizedBox(height: 8),
        Expanded(
          child: AppTabPages(
            controller: widget.controller,
            children: [for (final p in widget.periods) _NaddyPeriodPage(period: p, legacyIndex: widget.legacyIndex)],
          ),
        ),
        AnimatedBuilder(
          animation: widget.controller,
          builder: (context, _) {
            final p = widget.periods[widget.controller.index];
            if (p.isLoading) return const SizedBox.shrink();
            return NaddySelfBar(self: p.data?.userEntity, legacyIndex: widget.legacyIndex);
          },
        ),
      ],
    );
  }
}

class _NaddyPeriodPage extends StatelessWidget {
  final RankPeriod period;
  final int legacyIndex;

  const _NaddyPeriodPage({required this.period, required this.legacyIndex});

  @override
  Widget build(BuildContext context) {
    if (period.isLoading) return const _NaddyLoading();
    final failed = period.state.isError || period.state.isOffline || period.state.userBan;
    if (failed) {
      return _NaddyNotice(
        child: AppAsyncView(reqState: period.state, title: period.emptyTitle, subTitle: RankingStrings.noUsersMsg, onTap: period.refresh, child: const SizedBox.shrink()),
      );
    }
    final data = period.data;
    final top = data?.usersEntity ?? const <UserTopEntity>[];
    final others = data?.otherUsersEntity ?? const <UserTopEntity>[];
    final nobody = top.every((u) => (u.userId ?? 0) <= 0) && others.isEmpty;
    if (nobody) {
      return _NaddyNotice(
        child: AppEmptyState(circled: true, icon: Icons.emoji_events_outlined, title: period.emptyTitle, message: RankingStrings.noUsersMsg, actionLabel: RankingStrings.refresh, onAction: period.refresh),
      );
    }
    final unit = RankSelfRow.unitIconFor(legacyIndex);
    return RefreshIndicatorWidget(
      onRefresh: () async => period.refresh(),
      child: CustomScrollView(
        physics: const AlwaysScrollableScrollPhysics(),
        slivers: [
          SliverToBoxAdapter(child: NaddyPodium(top: top, unitIcon: unit, legacyIndex: legacyIndex)),
          SliverPadding(
            padding: const EdgeInsets.fromLTRB(10, 8, 10, 16),
            sliver: SliverList.separated(
              itemCount: others.length,
              separatorBuilder: (_, __) => const SizedBox(height: 8),
              itemBuilder: (context, i) => NaddyRow(user: others[i], position: i + 4, unitIcon: unit),
            ),
          ),
        ],
      ),
    );
  }
}

/// A failure or an empty board is written on a sheet, not on the stage: the kit's panels write in the ink of a surface.
class _NaddyNotice extends StatelessWidget {
  final Widget child;

  const _NaddyNotice({required this.child});

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(12, 24, 12, 12),
    child: DecoratedBox(
      decoration: BoxDecoration(color: AppRole.surface, borderRadius: BorderRadius.vertical(top: AppRadius.sheet.radiusCircular)),
      child: child,
    ),
  );
}

class _NaddyLoading extends StatelessWidget {
  const _NaddyLoading();

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    physics: const NeverScrollableScrollPhysics(),
    child: Column(
      children: [
        const SizedBox(height: 24),
        const AppSkeleton.circle(size: 96, onPicture: true),
        const SizedBox(height: 10),
        const AppSkeleton(width: 120, height: 14, onPicture: true),
        const SizedBox(height: 48),
        for (var i = 0; i < 4; i++)
          const Padding(padding: EdgeInsets.fromLTRB(10, 0, 10, 8), child: AppSkeleton(width: double.infinity, height: 72, onPicture: true)),
      ],
    ),
  );
}

/// The short form of a figure, from a thousand up (`1.4K`, `5.6M`), as the reference draws it: the app's own `scoreText` stays in full below a hundred thousand, and this look shortens
/// sooner. The raw score is used when the server sent one; the server's own text is the fallback.
String naddyFigure(UserTopEntity user) {
  final score = user.standing.score;
  return score != null ? AppNum.compact(score, floor: true) : (user.standing.scoreText ?? '');
}

/// A figure of a row, in the theme's gold, with the unit icon after it. Nothing when the server sent no figure for this person (it sends one only for the reader's own row and for
/// the rows the reader is entitled to).
class NaddyScore extends StatelessWidget {
  final UserTopEntity user;
  final Widget? unitIcon;
  final double size;

  const NaddyScore({super.key, required this.user, required this.unitIcon, this.size = 16});

  @override
  Widget build(BuildContext context) {
    final standing = user.standing;
    if (!standing.hasScore) return const SizedBox.shrink();
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (unitIcon != null) ...[unitIcon!, const SizedBox(width: 4)],
        Flexible(
          child: TextWidget(
            naddyFigure(user),
            isTranslate: false,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: context.bodyMedium.bold.size(size).colorExt(RankingColors.naddyGold),
          ),
        ),
      ],
    );
  }
}

/// The country flag next to a name, as the reference draws it; nothing for a person with no country.
class NaddyFlag extends StatelessWidget {
  final UserTopEntity user;

  const NaddyFlag({super.key, required this.user});

  @override
  Widget build(BuildContext context) {
    final url = user.flag ?? '';
    if (url.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: const EdgeInsetsDirectional.only(start: 4),
      child: ImageViewWidget(key: ValueKey('naddy_flag_${user.userId}'), url: url, width: 22, height: 15, boxFit: BoxFit.cover, radius: 2, hideStates: true),
    );
  }
}

/// The level plates, the VIP plate and the badges of one person on one line, scaled down together when the line is wider than its place.
class NaddyBadges extends StatelessWidget {
  final UserTopEntity user;
  final double height;
  final MainAxisAlignment alignment;

  const NaddyBadges({super.key, required this.user, this.height = 18, this.alignment = MainAxisAlignment.center});

  @override
  Widget build(BuildContext context) {
    final achievements = [for (final a in user.dataAchievement ?? const <AchievementDataEntity>[]) if ((a.image ?? '').isNotEmpty) a.image!];
    final hasVip = user.extras.text('vip_level_img').isNotEmpty;
    final has = (user.receiverImage ?? '').isNotEmpty || (user.senderImage ?? '').isNotEmpty || hasVip || achievements.isNotEmpty;
    if (!has) return SizedBox(height: height);
    Widget gap() => const SizedBox(width: 4);
    return SizedBox(
      height: height,
      child: FittedBox(
        fit: BoxFit.scaleDown,
        child: Row(
          mainAxisSize: MainAxisSize.min,
          mainAxisAlignment: alignment,
          children: [
            if (hasVip) ...[PlaceView('vip.badge', args: rankVipBadgeArgs(user.extras, height)), gap()],
            if ((user.receiverImage ?? '').isNotEmpty) ...[PlaceView('levels.badge', args: {'image': user.receiverImage, 'width': height * 1.5, 'height': height}), gap()],
            if ((user.senderImage ?? '').isNotEmpty) ...[PlaceView('levels.badge', args: {'image': user.senderImage, 'width': height * 1.5, 'height': height}), gap()],
            for (final image in achievements) ...[ImageViewWidget(url: image, height: height, width: height), gap()],
          ],
        ),
      ),
    );
  }
}

/// Where a frame's hole is, measured on the file of its slot: the picture's width over its height, the avatar's size and centre as fractions of the picture, and how round the avatar is
/// (0.5 a circle). Replacing a frame file means writing the new file's numbers here, in the one table.
class NaddyFrameSpec {
  final String asset;
  final double ratio;
  final double hole;
  final double cx;
  final double cy;
  final double radius;

  const NaddyFrameSpec({required this.asset, required this.ratio, required this.hole, required this.cx, required this.cy, required this.radius});

  /// The slots, by place (1..3).
  static const NaddyFrameSpec first = NaddyFrameSpec(asset: RankingAssets.naddyFrame1, ratio: 550 / 326, hole: 0.2255, cx: 0.498, cy: 0.494, radius: 0.14);
  static const NaddyFrameSpec second = NaddyFrameSpec(asset: RankingAssets.naddyFrame2, ratio: 108 / 100, hole: 0.556, cx: 0.481, cy: 0.525, radius: 0.5);
  static const NaddyFrameSpec third = NaddyFrameSpec(asset: RankingAssets.naddyFrame3, ratio: 108 / 100, hole: 0.556, cx: 0.481, cy: 0.525, radius: 0.5);

  static NaddyFrameSpec of(int place) => place == 1 ? first : (place == 2 ? second : third);
}

/// A person's picture under the frame of a place. The panel's upload for the place (`ranking.frame.<board>.<place>`) is drawn instead of the look's file, fitted in the same box.
class NaddyFramed extends StatelessWidget {
  final UserTopEntity user;
  final int place;
  final String? frameKey;
  final double width;

  const NaddyFramed({super.key, required this.user, required this.place, required this.frameKey, required this.width});

  @override
  Widget build(BuildContext context) {
    final spec = NaddyFrameSpec.of(place);
    final height = width / spec.ratio;
    final d = spec.hole * width;
    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      onTap: () => Methods().userProfileNavigator(context: context, userId: '${user.userId}'),
      child: SizedBox(
        width: width,
        height: height,
        child: Stack(
          clipBehavior: Clip.none,
          children: [
            Positioned(
              left: spec.cx * width - d / 2,
              top: spec.cy * height - d / 2,
              width: d,
              height: d,
              child: UserImage(image: user.avatar ?? '', displayName: user.name ?? '', imageSize: d, boxFit: BoxFit.cover, borderRadius: BorderRadius.circular(spec.radius * d)),
            ),
            Positioned.fill(child: RankPicture(iconKey: frameKey, asset: spec.asset, fit: BoxFit.contain, filterQuality: FilterQuality.medium)),
          ],
        ),
      ),
    );
  }
}

/// The platform of the first three places, as the reference draws it: the first in the middle under its wide frame, the second and the third (the second at the left, the third at the
/// right, in both directions) each on a card, blue and rose, with a smaller frame over its top. Every size comes from the screen width and the frames' own proportions.
class NaddyPodium extends StatelessWidget {
  final List<UserTopEntity> top;
  final Widget? unitIcon;
  final int? legacyIndex;

  const NaddyPodium({super.key, required this.top, this.unitIcon, this.legacyIndex});

  static const double _topGap = 6;
  static const double _firstLines = 76;
  static const double _cardLines = 72;

  /// How far down the picture of the first frame ends (its wings and jewel end above the foot of the canvas).
  static const double _firstArtEnd = 0.93;

  /// How much of the second and third frames stands above their card.
  static const double _overCard = 0.34;

  UserTopEntity? _at(int i) => i < top.length && (top[i].userId ?? 0) > 0 ? top[i] : null;

  static double _firstWidth(double w) => w - 24;
  static double _firstHeight(double w) => _firstWidth(w) / NaddyFrameSpec.first.ratio;
  static double _cardWidth(double w) => 0.46 * w;
  static double _frameWidth(double w) => 0.36 * w;
  static double _frameHeight(double w) => _frameWidth(w) / NaddyFrameSpec.second.ratio;
  static double _cardHeight(double w) => (1 - _overCard) * _frameHeight(w) + _cardLines + 22;
  static double _cardTop(double w) => _topGap + _firstArtEnd * _firstHeight(w) + _firstLines + _overCard * _frameHeight(w);

  static double heightFor(double w) => _cardTop(w) + _cardHeight(w) + 8;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, box) {
        final w = box.maxWidth;
        final f1w = _firstWidth(w);
        final first = _at(0);
        return SizedBox(
          height: heightFor(w),
          child: Stack(
            clipBehavior: Clip.none,
            children: [
              _card(_at(2), 3, RankingAssets.naddyCardRose, w, left: false),
              _card(_at(1), 2, RankingAssets.naddyCardBlue, w, left: true),
              if (first != null) ...[
                Positioned(
                  top: _topGap,
                  left: (w - f1w) / 2,
                  child: NaddyFramed(key: const ValueKey('rank_first_frame'), user: first, place: 1, frameKey: RankingFrames.key(legacyIndex, 1), width: f1w),
                ),
                Positioned(
                  top: _topGap + _firstArtEnd * _firstHeight(w),
                  left: (w - 240) / 2,
                  width: 240,
                  child: KeyedSubtree(key: const ValueKey('naddy_place_1'), child: _Lines(user: first, unitIcon: unitIcon, nameSize: 17)),
                ),
              ],
            ],
          ),
        );
      },
    );
  }

  Widget _card(UserTopEntity? user, int place, String art, double w, {required bool left}) {
    if (user == null) return const SizedBox.shrink();
    final cw = _cardWidth(w);
    final fw = _frameWidth(w);
    final fh = _frameHeight(w);
    const inset = 8.0;
    return Positioned(
      key: ValueKey('naddy_place_$place'),
      left: left ? inset : null,
      right: left ? null : inset,
      top: _cardTop(w),
      width: cw,
      height: _cardHeight(w),
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          Positioned.fill(
            key: ValueKey('naddy_card_$place'),
            child: DecoratedBox(
              decoration: BoxDecoration(
                image: DecorationImage(image: AssetImage(art), fit: BoxFit.fill, scale: 3, centerSlice: const Rect.fromLTRB(72, 72, 432, 300), filterQuality: FilterQuality.medium),
              ),
            ),
          ),
          Positioned(
            top: -_overCard * fh,
            left: (cw - fw) / 2,
            child: NaddyFramed(key: ValueKey('rank_frame_$place'), user: user, place: place, frameKey: RankingFrames.key(legacyIndex, place), width: fw),
          ),
          Positioned(top: (1 - _overCard) * fh + 2, left: 6, right: 6, child: _Lines(user: user, unitIcon: unitIcon, nameSize: 14)),
        ],
      ),
    );
  }
}

/// The name, the plates under it and the figure under them: one column, the same for the three places.
class _Lines extends StatelessWidget {
  final UserTopEntity user;
  final Widget? unitIcon;
  final double nameSize;

  const _Lines({required this.user, required this.unitIcon, required this.nameSize});

  @override
  Widget build(BuildContext context) {
    final vip = Methods.safeHexColor(user.colorName);
    final ink = vip == null ? RankingColors.headerInk : ColorManager.readableInk(vip, [RankingColors.underArt]);
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Flexible(child: TextWidget(user.name ?? '', isTranslate: false, maxLines: 1, overflow: TextOverflow.ellipsis, textAlign: TextAlign.center, style: context.bodyLarge.bold.size(nameSize).colorExt(ink))),
            NaddyFlag(user: user),
          ],
        ),
        const SizedBox(height: 4),
        NaddyBadges(user: user, height: 18),
        const SizedBox(height: 4),
        NaddyScore(user: user, unitIcon: unitIcon, size: nameSize),
      ],
    );
  }
}

/// A row from the fourth place down: a dark plate with a gold edge, the position at the start, the square picture, the name over the plates, and the figure at the end.
class NaddyRow extends StatelessWidget {
  final UserTopEntity user;
  final int position;
  final Widget? unitIcon;

  const NaddyRow({super.key, required this.user, required this.position, this.unitIcon});

  static const double height = 76;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: () => Methods().userProfileNavigator(context: context, userId: '${user.userId}'),
      child: Container(
        height: height,
        padding: const EdgeInsetsDirectional.only(start: 14, end: 16),
        decoration: const BoxDecoration(
          image: DecorationImage(image: AssetImage(RankingAssets.naddyRow), fit: BoxFit.fill, scale: 3, centerSlice: Rect.fromLTRB(36, 36, 1044, 264)),
        ),
        child: Row(
          children: [
            SizedBox(
              width: 30,
              child: Center(
                child: TextWidget('${user.standing.rank ?? position}', isTranslate: false, style: context.bodyMedium.bold.size(17).colorExt(RankingColors.naddyGold)),
              ),
            ),
            const SizedBox(width: 6),
            _Square(user: user, size: 52),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(
                    children: [
                      Flexible(child: TextWidget(user.name ?? '', isTranslate: false, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.bold.size(15).colorExt(RankingColors.headerInk))),
                      NaddyFlag(user: user),
                    ],
                  ),
                  const SizedBox(height: 4),
                  Align(alignment: AlignmentDirectional.centerStart, child: NaddyBadges(user: user, height: 16, alignment: MainAxisAlignment.start)),
                ],
              ),
            ),
            const SizedBox(width: 8),
            ConstrainedBox(constraints: const BoxConstraints(maxWidth: 110), child: NaddyScore(user: user, unitIcon: unitIcon)),
          ],
        ),
      ),
    );
  }
}

/// The rounded-square picture with a thin gold edge that a row and the reader's bar carry.
class _Square extends StatelessWidget {
  final UserTopEntity user;
  final double size;

  const _Square({required this.user, required this.size});

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.all(1.5),
    decoration: BoxDecoration(color: RankingColors.naddyGold, borderRadius: BorderRadius.circular(12)),
    child: UserImage(image: user.avatar ?? '', displayName: user.name ?? '', imageSize: size, boxFit: BoxFit.cover, borderRadius: BorderRadius.circular(10)),
  );
}

/// The reader's own place, a gold bar pinned to the foot of the board: the picture, the name, the position (two dashes while unranked) and the figure. Nothing until the board
/// has told who the reader is.
class NaddySelfBar extends StatelessWidget {
  final UserTopEntity? self;
  final int legacyIndex;

  const NaddySelfBar({super.key, required this.self, required this.legacyIndex});

  @override
  Widget build(BuildContext context) {
    final entity = self;
    if (entity == null || (entity.userId ?? 0) <= 0) return const SizedBox.shrink();
    final standing = entity.standing;
    final bottom = MediaQuery.viewPaddingOf(context).bottom;
    final ink = RankingColors.naddyOnGold;
    return Container(
      key: const ValueKey('naddy_self_bar'),
      height: 78 + bottom,
      padding: EdgeInsetsDirectional.only(start: 14, end: 16, bottom: bottom),
      decoration: const BoxDecoration(
        image: DecorationImage(image: AssetImage(RankingAssets.naddySelf), fit: BoxFit.fill, centerSlice: Rect.fromLTWH(48, 32, 32, 32)),
      ),
      child: Row(
        children: [
          SizedBox(
            width: 34,
            child: Center(child: TextWidget(standing.isRanked ? '${standing.rank}' : '--', isTranslate: false, style: context.bodyMedium.bold.size(17).colorExt(ink))),
          ),
          const SizedBox(width: 6),
          _Square(user: entity, size: 52),
          const SizedBox(width: 10),
          Expanded(
            child: Row(
              children: [
                Flexible(child: TextWidget(entity.name ?? '', isTranslate: false, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.bold.size(16).colorExt(ink))),
                NaddyFlag(user: entity),
              ],
            ),
          ),
          const SizedBox(width: 8),
          ConstrainedBox(
            constraints: BoxConstraints(maxWidth: MediaQuery.sizeOf(context).width * 0.34),
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                RankSelfRow.unitIconFor(legacyIndex),
                const SizedBox(width: 4),
                Flexible(
                  child: TextWidget(standing.score != null ? naddyFigure(entity) : (standing.scoreText ?? '0'), isTranslate: false, maxLines: 1, overflow: TextOverflow.ellipsis, style: context.bodyMedium.bold.size(16).colorExt(ink)),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

import 'package:general/src/core/index.dart';
import 'package:general/src/features/ranking/data/data_source/ranking_remote_data_source.dart';
import 'package:general/src/features/ranking/data/model/rank_prizes_model.dart';
import 'package:general/src/features/ranking/ranking_assets.dart';
import 'package:general/src/features/ranking/ranking_colors.dart';
import 'package:general/src/features/ranking/ranking_strings.dart';

/// The prizes of the boards, asked of the server once for each board while the page is open. A server without the ranking prizes (404), an answer that
/// is not the one expected, or a board with no prize all end the same way: no prize for that board, and the button is not drawn.
class RankPrizesStore extends ChangeNotifier {
  /// The name of the board the server knows it by (`ranking/prizes?board=`), for the style slot of a board; null for a slot with no name.
  static String? boardOf(int legacyIndex) => const {1: 'wealth', 2: 'charm', 3: 'games', 4: 'agency', 5: 'lucky'}[legacyIndex];

  final Map<String, RankPrizes> _loaded = {};
  final Set<String> _asked = {};

  /// The prizes of a board: none until the answer is here.
  RankPrizes of(int legacyIndex) => _loaded[boardOf(legacyIndex)] ?? RankPrizes.none;

  /// Asks for the board's prizes the first time only.
  Future<void> ensure(int legacyIndex) async {
    final board = boardOf(legacyIndex);
    if (board == null || !_asked.add(board)) return;
    final prizes = await di<BaseRankingRemoteDataSource>().fetchPrizes(board);
    if (prizes == null) {
      // a failure that may pass is not "no prize": nothing is kept, and the next time the board is opened it is asked again
      _asked.remove(board);
      return;
    }
    _loaded[board] = prizes;
    if (!_disposed) notifyListeners();
  }

  bool _disposed = false;

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }
}

/// The prize button of the ranking page's top bar: a cup, drawn only for a board that has prizes, which opens the sheet of the places and what they are
/// paid for the period that is open (the hourly tab shows the day's). The picture is an icon the panel can swap (`ranking.header.prizes`).
class RankPrizesButton extends StatefulWidget {
  /// The tab bar of the boards.
  final TabController controller;

  /// The style slot of each board, in tab order.
  final List<int> legacyIndexes;

  /// The inner tab (hour, day, week, month) now open on a board.
  final int Function(int legacyIndex) innerTab;

  final RankPrizesStore store;

  /// What the button draws until the panel uploads its own picture (`ranking.header.prizes`): the cup in the header's ink by default; a look draws its own mark.
  final Widget Function(BuildContext context)? fallback;

  /// Whether a picture the panel uploaded is painted in the header's ink (a one-colour mark, the default); a look with a coloured gift draws the upload as it is.
  final bool tint;

  const RankPrizesButton({super.key, required this.controller, required this.legacyIndexes, required this.innerTab, required this.store, this.fallback, this.tint = true});

  @override
  State<RankPrizesButton> createState() => _RankPrizesButtonState();
}

class _RankPrizesButtonState extends State<RankPrizesButton> {
  int _boardAt() {
    final at = (widget.controller.animation?.value ?? widget.controller.index.toDouble()).round().clamp(0, widget.legacyIndexes.length - 1);
    return widget.legacyIndexes[at];
  }

  void _ask() => widget.store.ensure(_boardAt());

  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_ask);
    _ask();
  }

  @override
  void dispose() {
    widget.controller.removeListener(_ask);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: Listenable.merge([widget.store, widget.controller.animation ?? widget.controller]),
      builder: (context, _) {
        final board = _boardAt();
        final prizes = widget.store.of(board);
        if (prizes.isEmpty) return const SizedBox.shrink();
        return AppIconButton(
          key: const ValueKey('rank_prizes_button'),
          semanticLabel: RankingStrings.prizes.tr(),
          onPressed: () => _open(context, board),
          child: AppFeatureIcon(
            iconKey: 'ranking.header.prizes',
            fallback: widget.fallback ?? (_) => Icon(Icons.emoji_events_outlined, color: RankingColors.headerInk, size: 24),
            tint: widget.tint,
            color: RankingColors.headerInk,
            size: widget.tint ? 24 : 34,
          ),
        );
      },
    );
  }

  void _open(BuildContext context, int board) {
    final tab = widget.innerTab(board);
    final ranges = widget.store.of(board).forTab(tab);
    showAppBottomSheet<void>(
      context,
      title: RankingStrings.prizes.tr(),
      child: RankPrizesList(ranges: ranges, schedule: RankPrizes.scheduleOfTab[tab.clamp(0, 3)]),
    );
  }
}

/// The places and what they are paid, one row for each range of places.
class RankPrizesList extends StatelessWidget {
  final List<PrizeRange> ranges;
  final String schedule;

  const RankPrizesList({super.key, required this.ranges, required this.schedule});

  String get _scheduleName => switch (schedule) {
    'weekly' => RankingStrings.weekly,
    'monthly' => RankingStrings.monthly,
    _ => RankingStrings.daily,
  };

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          TextWidget(_scheduleName, style: context.bodyMedium.colorExt(AppRole.textSecondary)),
          AppSpace.sm.hBox,
          if (ranges.isEmpty)
            Padding(
              padding: EdgeInsets.symmetric(vertical: AppSpace.xxl.h),
              child: Center(child: TextWidget(RankingStrings.noPrizes, style: context.bodyMedium.colorExt(AppRole.textSecondary))),
            )
          else
            Flexible(
              child: SingleChildScrollView(
                child: Column(children: [for (final r in ranges) _RangeRow(range: r)]),
              ),
            ),
        ],
      ),
    );
  }
}

class _RangeRow extends StatelessWidget {
  final PrizeRange range;

  const _RangeRow({required this.range});

  @override
  Widget build(BuildContext context) {
    final place = range.isSingle ? '#${range.min}' : '#${range.min} - #${range.max}';
    return Padding(
      padding: EdgeInsets.symmetric(vertical: AppSpace.sm.h),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 84.w,
            child: TextWidget(place, isTranslate: false, style: context.bodyLarge.bold.colorExt(AppRole.textPrimary)),
          ),
          Expanded(
            child: Wrap(
              spacing: AppSpace.md.w,
              runSpacing: AppSpace.sm.h,
              children: [for (final p in range.prizes) _PrizeChip(prize: p)],
            ),
          ),
        ],
      ),
    );
  }
}

class _PrizeChip extends StatelessWidget {
  final Prize prize;

  const _PrizeChip({required this.prize});

  @override
  Widget build(BuildContext context) {
    final coins = prize.kind == 'coins';
    final label = coins ? '${prize.amount ?? 0}' : prize.name;
    final days = prize.days;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        if (coins)
          ImageWidget(image: RankingAssets.rankWealthIcon, height: 22.h, width: 22.w)
        else if (prize.image.isNotEmpty)
          ImageViewWidget(url: prize.image, height: 32.h, width: 32.w, boxFit: BoxFit.contain),
        AppSpace.xs.wBox,
        ConstrainedBox(
          constraints: BoxConstraints(maxWidth: 160.w),
          child: TextWidget(
            days == null ? label : '$label · $days ${RankingStrings.days.tr()}',
            isTranslate: false,
            maxLines: 2,
            overflow: TextOverflow.ellipsis,
            style: context.bodyMedium.colorExt(AppRole.textPrimary),
          ),
        ),
      ],
    );
  }
}

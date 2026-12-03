import 'package:general/src/components/most_used/most_used_tracker.dart';
import 'package:general/src/features/gift/gift_most_used.dart';
import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/features/gift/gift_user_fields.dart';
import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/features/gift/domain/entities/gifts_entity.dart';
import 'package:general/src/features/gift/data/gift_data.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/presentation/gift.dart';

/// First tab of the gift box: the user's own most-sent gifts, sorted by use
/// count (device-local, per account — see [MostUsedTracker]). Reuses the
/// shared gift grid so selection/download/animation behave exactly like the
/// category tabs; each hosting design passes its own palette.
class MostUsedGiftView extends StatefulWidget {
  final MyDataModel myDataModel;

  /// Mirror of the hosting sheet's category filter: the sheet hides
  /// lucky gifts outside places, so the Most Used tab must too.
  final bool includeLucky;
  final double gridPaddingTop;
  final Color? cardBackgroundColor;
  final Color selectedBorderColor;
  final Color normalPriceColor;
  final Color selectedPriceColor;
  final bool enableAnimation;
  final bool showDownloadProgress;
  final bool showMusicIcon;

  /// The `mico` look draws the grid with its own cell.
  final bool micoLayout;

  const MostUsedGiftView({
    required this.myDataModel,
    required this.includeLucky,
    required this.gridPaddingTop,
    required this.cardBackgroundColor,
    required this.selectedBorderColor,
    required this.normalPriceColor,
    required this.selectedPriceColor,
    required this.enableAnimation,
    required this.showDownloadProgress,
    required this.showMusicIcon,
    this.micoLayout = false,
    super.key,
  });

  @override
  State<MostUsedGiftView> createState() => _MostUsedGiftViewState();
}

class _MostUsedGiftViewState extends State<MostUsedGiftView> {
  List<GiftsEntity> _gifts = const [];
  bool _loaded = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final items = await giftMostUsed.topItems();
    if (!mounted) return;
    final catalogue = {
      for (final list in di<FetchGiftBloc>().state.categoryGifts.values)
        for (final gift in list)
          if (gift.id != null) gift.id!: gift,
    };
    var gifts = items
        .map(GiftsModel.fromJson)
        .map((gift) => gift.withCatalogEntry(catalogue[gift.id]))
        .cast<GiftsEntity>()
        .toList();
    if (!widget.includeLucky) {
      gifts = gifts.where((g) => g.type != 'lucky_gift').toList();
    }
    setState(() {
      _gifts = gifts;
      _loaded = true;
    });

    // Match the category tabs' behavior: auto-select the first gift when the
    // tab shows and nothing else is selected yet.
    if (gifts.isNotEmpty && GiftScreen.chosenGift == null) {
      final first = gifts.first;
      GiftScreen.chosenGift = first;
      di<GiftBloc>().add(
        ChangeGiftDataEvent(
          numOfGift: 0,
          giftId: first.id,
          giftPrice: first.price,
          categoryId: giftMostUsedCategoryId,
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!_loaded) {
      return Center(child: AppLoading(color: AppRole.gold));
    }

    if (_gifts.isEmpty) {
      return Center(
        child: AppEmptyState(
          accentColor: AppRole.gold,
          title: GiftStrings.mostUsed,
          message: GiftStrings.mostUsedGiftEmptyMsg,
          titleStyle: context.bodyMedium.colorExt(AppRole.onDark),
          messageStyle: context.bodySmall.colorExt(AppRole.onDark),
        ),
      );
    }

    return PageViewGiftWidget(
      giftType: TypeGift.normal,
      data: _gifts,
      state: RequestState.loaded,
      message: '',
      userCoins: widget.myDataModel.myStore?.coins.toString() ?? '',
      myData: widget.myDataModel,
      categoryId: giftMostUsedCategoryId,
      gridPaddingTop: widget.gridPaddingTop,
      cardBackgroundColor: widget.cardBackgroundColor,
      selectedBorderColor: widget.selectedBorderColor,
      normalPriceColor: widget.normalPriceColor,
      selectedPriceColor: widget.selectedPriceColor,
      enableAnimation: widget.enableAnimation,
      showDownloadProgress: widget.showDownloadProgress,
      showMusicIcon: widget.showMusicIcon,
      micoLayout: widget.micoLayout,
    );
  }
}
import 'package:general/src/features/animated_media/cache/ensure_asset.dart';
import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/features/gift/gift_assets.dart';
import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/features/gift/domain/entities/gifts_entity.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/presentation/gift.dart';
import 'package:general/src/features/gift/presentation/view/component/normal_gift/gift_vip_badge.dart';

class PageViewGiftWidget<T extends GiftsEntity> extends StatefulWidget {
  final List<T> data;
  final RequestState state;
  final TypeGift giftType;
  final String message;
  final String userCoins;
  final MyDataModel myData;
  final int? categoryId;
  final double gridPaddingTop;
  final Color? cardBackgroundColor;
  final Color selectedBorderColor;
  final Color normalPriceColor;
  final Color selectedPriceColor;
  final bool enableAnimation;
  final bool showDownloadProgress;
  final bool showMusicIcon;
  final TabController? tabController;

  /// The `mico` look of the sheet: its grid (4 columns, 101 x 107 cells) and its cell.
  final bool micoLayout;

  const PageViewGiftWidget({
    super.key,
    required this.myData,
    required this.data,
    required this.giftType,
    required this.userCoins,
    required this.state,
    required this.message,
    this.categoryId,
    required this.gridPaddingTop,
    this.cardBackgroundColor,
    required this.selectedBorderColor,
    required this.normalPriceColor,
    required this.selectedPriceColor,
    required this.enableAnimation,
    required this.showDownloadProgress,
    required this.showMusicIcon,
    this.tabController,
    this.micoLayout = false,
  });

  @override
  State<PageViewGiftWidget<T>> createState() => _PageViewGiftWidgetState<T>();
}

class _PageViewGiftWidgetState<T extends GiftsEntity>
    extends State<PageViewGiftWidget<T>> {
  late final PageController _pageController;

  @override
  void initState() {
    super.initState();
    _pageController = PageController();
  }

  @override
  void dispose() {
    _pageController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    switch (widget.state) {
      case RequestState.loaded:
        return _buildGiftGrid(context);
      case RequestState.loading:
        return Center(child: AppLoading(color: AppRole.gold));
      case RequestState.idle:
        return const SizedBox();
      default:
        return AppErrorView(accentColor: AppRole.gold);
    }
  }

  Widget _buildGiftGrid(BuildContext context) {
    if (widget.micoLayout) return _buildMicoGrid(context);
    // For non-Vibe app: keep original vertical scrolling
    return Padding(
      padding: context.paddingOnly(
          start: 10, end: AppSpace.md, top: widget.gridPaddingTop, bottom: AppSpace.md),
      child: GridView.builder(
        gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
          childAspectRatio: 0.745,
          crossAxisCount: 4,
          crossAxisSpacing: 5,
          mainAxisSpacing: 5,
        ),
        itemCount: widget.data.length,
        padding: EdgeInsets.zero,
        shrinkWrap: true,
        itemBuilder: (context, index) {
          final gift = widget.data[index];
          final isBagItem = widget.giftType == TypeGift.bag;

          return GiftCard(
            gift: gift,
            index: index,
            myDataModel: widget.myData,
            isBagItem: isBagItem,
            categoryId: widget.categoryId,
            cardBackgroundColor: widget.cardBackgroundColor,
            selectedBorderColor: widget.selectedBorderColor,
            normalPriceColor: widget.normalPriceColor,
            selectedPriceColor: widget.selectedPriceColor,
            enableAnimation: widget.enableAnimation,
            showDownloadProgress: widget.showDownloadProgress,
            showMusicIcon: widget.showMusicIcon,
          );
        },
      ),
    );
  }
}

/// The height of a `mico` cell at text scale 1; the price line grows with the text scale so the price is never cut.
const double _micoCellHeight = 107;
const double _micoPriceSp = 15;

extension on _PageViewGiftWidgetState {
  Widget _buildMicoGrid(BuildContext context) {
    final grown = (MediaQuery.textScalerOf(context).scale(_micoPriceSp) - _micoPriceSp).clamp(0.0, 40.0);
    return Padding(
      padding: context.paddingOnly(start: AppSpace.sm, end: AppSpace.sm, top: widget.gridPaddingTop, bottom: AppSpace.xs),
      child: GridView.builder(
        gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
          crossAxisCount: 4,
          mainAxisExtent: _micoCellHeight + grown * 1.5,
        ),
        itemCount: widget.data.length,
        padding: EdgeInsets.zero,
        itemBuilder: (context, index) {
          final gift = widget.data[index];
          return GiftCard(
            gift: gift,
            index: index,
            myDataModel: widget.myData,
            isBagItem: widget.giftType == TypeGift.bag,
            categoryId: widget.categoryId,
            cardBackgroundColor: widget.cardBackgroundColor,
            selectedBorderColor: widget.selectedBorderColor,
            normalPriceColor: widget.normalPriceColor,
            selectedPriceColor: widget.selectedPriceColor,
            enableAnimation: widget.enableAnimation,
            showDownloadProgress: widget.showDownloadProgress,
            showMusicIcon: widget.showMusicIcon,
            micoLayout: true,
          );
        },
      ),
    );
  }
}

class GiftCard extends StatefulWidget {
  final GiftsEntity gift;
  final int index;
  final MyDataModel myDataModel;
  final bool isBagItem;
  final int? categoryId;
  final Color? cardBackgroundColor;
  final Color selectedBorderColor;
  final Color normalPriceColor;
  final Color selectedPriceColor;
  final bool enableAnimation;
  final bool showDownloadProgress;
  final bool showMusicIcon;

  /// The `mico` cell: the picture and the price under it (the name only where there is no price), a pink frame when chosen.
  final bool micoLayout;

  const GiftCard({
    super.key,
    required this.gift,
    required this.index,
    required this.myDataModel,
    this.isBagItem = false,
    this.categoryId,
    this.cardBackgroundColor,
    required this.selectedBorderColor,
    required this.normalPriceColor,
    required this.selectedPriceColor,
    required this.enableAnimation,
    required this.showDownloadProgress,
    required this.showMusicIcon,
    this.micoLayout = false,
  });

  @override
  State<GiftCard> createState() => _GiftCardState();
}

class _GiftCardState extends State<GiftCard>
    with SingleTickerProviderStateMixin {
  final ValueNotifier<double?> downloadProgress = ValueNotifier<double?>(null);
  late final AnimationController _scaleController;
  late final Animation<double> _scaleAnimation;

  @override
  void initState() {
    super.initState();

    _scaleController = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 700),
    );

    _scaleAnimation = Tween<double>(
      begin: 1.0,
      end: 1.15, // 👈 grows bigger
    ).animate(
      CurvedAnimation(
        parent: _scaleController,
        curve: Curves.easeInOut,
      ),
    );

    // Check if this gift is already selected on init (auto-selection case)
    if (widget.enableAnimation) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        final currentState = di<GiftBloc>().state;
        final isSelected = currentState.numOfGift == widget.index &&
            currentState.selectedCategoryId == widget.categoryId;
        if (isSelected) {
          _scaleController.repeat(reverse: true);
        }
      });
    }
  }

  @override
  void dispose() {
    _scaleController.dispose();
    super.dispose();
  }

  Future<void> _handleGiftTap(BuildContext context, GiftState state) async {
    if (GiftBottomBar.typeCandy.value == TypeCandy.non) {
      final isCurrentlySelected = state.numOfGift == widget.index &&
          state.selectedCategoryId == widget.categoryId;
      if (isCurrentlySelected) {
        GiftScreen.chosenGift = null;
        di<GiftBloc>().add(
          const ChangeGiftDataEvent(
              numOfGift: -1, giftId: -1, giftPrice: -1, categoryId: -1),
        );
      } else {
        GiftScreen.chosenGift = widget.gift;
        di<GiftBloc>().add(
          ChangeGiftDataEvent(
            numOfGift: widget.index,
            giftId: widget.gift.id,
            giftPrice: widget.gift.price,
            categoryId: widget.categoryId,
          ),
        );
      }
    }

    if (downloadProgress.value != null) return;

    final giftUrl = widget.gift.showImg ?? '';
    final type = widget.gift.giftType;
    if (!const {'svga', 'mp4', 'vap', 'alpha'}.contains(type)) return;

    if (await cachedAsset(giftUrl, imageType: type) == null) {
      downloadProgress.value = 0.0;
      di<GiftBloc>().add(const SetGiftDownloadingEvent(isDownloading: true));

      await ensureAsset(giftUrl,
          imageType: type, onProgress: (progress) => downloadProgress.value = progress);

      downloadProgress.value = null;
      di<GiftBloc>().add(const SetGiftDownloadingEvent(isDownloading: false));
      return;
    }
  }

  @override
  Widget build(BuildContext context) {
    return BlocConsumer<GiftBloc, GiftState>(
      bloc: di<GiftBloc>(),
      listenWhen: (prev, curr) =>
          prev.numOfGift != curr.numOfGift ||
          prev.selectedCategoryId != curr.selectedCategoryId,
      listener: (_, state) {
        if (widget.enableAnimation) {
          final isSelected = state.numOfGift == widget.index &&
              state.selectedCategoryId == widget.categoryId;

          if (isSelected) {
            _scaleController.repeat(reverse: true);
          } else {
            _scaleController.stop();
            _scaleController.value = 1.0;
          }
        }
      },
      builder: (context, state) {
        final isSelected = state.numOfGift == widget.index &&
            state.selectedCategoryId == widget.categoryId;

        return InkWell(
          onTap: () => _handleGiftTap(context, state),
          child: Container(
            padding: context.paddingZero(),
            decoration: BoxDecoration(
              borderRadius: AppRadius.sm.radius,
              color: widget.cardBackgroundColor,
              border: Border.all(
                color: isSelected
                    ? widget.selectedBorderColor
                    : ColorManager.transparent,
                width: widget.micoLayout ? 1.5 : 1.0,
              ),
            ),
            child: Stack(
              clipBehavior: Clip.none,
              children: [
                Positioned.fill(
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: widget.micoLayout && !widget.isBagItem
                        ? [
                            AppSpace.xs.hBox,
                            _buildImage(size: _micoImage),
                            AppSpace.sm.hBox,
                            if (widget.gift.price == null) _buildName(context) else _buildPrice(context, isSelected),
                          ]
                        : [
                            AppSpace.xs.hBox,
                            _buildImage(),
                            AppSpace.md.hBox,
                            _buildName(context),
                            if (widget.isBagItem) _buildExpiry(context),
                            if (!widget.isBagItem) _buildPrice(context, isSelected),
                            if (widget.isBagItem) _buildQuantity(context),
                            AppSpace.xs.hBox,
                          ],
                  ),
                ),
                if (widget.showDownloadProgress)
                  ValueListenableBuilder<double?>(
                    valueListenable: downloadProgress,
                    builder: (_, value, __) {
                      if (value == null) return const SizedBox.shrink();

                      return Container(
                        decoration: BoxDecoration(
                          color: AppRole.shadow(0.45),
                          borderRadius: AppRadius.lg.radius,
                        ),
                        child: Center(
                          child: Padding(
                            padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w),
                            child: AppProgress.linear(
                              value: value,
                              color: AppRole.onDark,
                            ),
                          ),
                        ),
                      );
                    },
                  ),
                PositionedDirectional(
                  start: 2,
                  top: 2,
                  child: GiftBadgeStrip(
                    // a gift already in the bag was paid for: it asks for no level
                    vipLevel: widget.isBagItem ? 0 : widget.gift.vipLevel,
                    badges: widget.gift.badges,
                  ),
                ),
                if (widget.gift.isMusic == 1 && widget.showMusicIcon)
                  PositionedDirectional(
                      end: -2,
                      top: -2,
                      child: Container(
                        padding: context.paddingAll(AppSpace.xs),
                        decoration: BoxDecoration(
                            color: AppRole.accent, borderRadius: AppRadius.sm.radius),
                        child: Image.asset(
                          GiftAssets.musicIcon,
                          scale: 1.8,
                        ),
                      ))
              ],
            ),
          ),
        );
      },
    );
  }

  static const double _micoImage = 58;

  Widget _buildImage({double? size}) {
    return Center(
      child: ScaleTransition(
        scale: _scaleAnimation,
        child: ClipRRect(
          borderRadius: AppRadius.sm.radius,
          child: ImageViewWidget(
            boxFit: BoxFit.contain,
            url: widget.gift.img ?? '',
            height: size ?? 60.h,
            width: size ?? 60.w,
          ),
        ),
      ),
    );
  }

  Widget _buildName(BuildContext context) {
    // The full name stays visible in the cell: a long name shrinks to fit
    // the card width instead of scrolling/clipping mid-word.
    return Padding(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.xs.w),
      child: FittedBox(
        fit: BoxFit.scaleDown,
        child: Text(
          widget.gift.name ?? '',
          style: context.bodyMedium.size(11).w600.colorExt(AppRole.onDark),
          textAlign: TextAlign.center,
          maxLines: 1,
          softWrap: false,
        ),
      ),
    );
  }

  Widget _buildPrice(BuildContext context, bool isSelected) {
    final row = Row(
      mainAxisSize: widget.micoLayout ? MainAxisSize.min : MainAxisSize.max,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          PlaceWidget('wallet.coin_icon', args: {'size': widget.micoLayout ? 16.0 : 13.5, 'fallbackAsset': GiftAssets.coinPayment}),
          AppSpace.sm.wBox,
          FittedBox(
            child: Text(
              widget.gift.price?.toString() ?? '',
              style: widget.micoLayout
                  ? context.bodyMedium.size(_micoPriceSp).colorExt(widget.normalPriceColor).w400
                  : context.bodyMedium
                      .size(9)
                      .colorExt(isSelected
                          ? widget.selectedPriceColor
                          : widget.normalPriceColor)
                      .w400
                      .copyWith(height: 0.3),
            ),
          ),
        ],
    );
    return Padding(
      padding: EdgeInsets.only(bottom: AppSpace.xs.h),
      // the mico cell is narrow: at a large text scale the price shrinks to fit instead of running out of the cell
      child: widget.micoLayout ? FittedBox(fit: BoxFit.scaleDown, child: row) : row,
    );
  }

  Widget _buildExpiry(BuildContext context) {
    return Container(
      padding: context.paddingSymmetric(horizontal: AppSpace.xs),
      decoration: BoxDecoration(
        color: AppRole.gold,
        borderRadius: AppRadius.full.radius,
      ),
      child: TextWidget(
        GiftStrings.expiresInWithValue
            .tr(namedArgs: {'days': '${widget.gift.expiry ?? 0}'}),
        isTranslate: false,
        style: context.bodySmall.colorExt(AppRole.textPrimary).size(8),
        maxLines: 2,
        textAlign: TextAlign.center,
      ),
    );
  }

  Widget _buildQuantity(BuildContext context) {
    return Container(
      padding: context.paddingSymmetric(horizontal: AppSpace.xs, vertical: AppSpace.xs),
      child: TextWidget(
        GiftStrings.multiplier.tr(namedArgs: {'count': '${widget.gift.quantity ?? 0}'}),
        style: context.bodySmall.colorExt(AppRole.textPrimary).size(10),
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        textAlign: TextAlign.center,
      ),
    );
  }
}

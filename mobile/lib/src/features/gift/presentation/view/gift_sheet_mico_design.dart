import 'package:general/src/features/gift/gift_types.dart';
import 'package:general/src/features/gift/gift_user_fields.dart';
import 'package:general/src/features/gift/gift_strings.dart';
import 'package:general/src/features/gift/gift_sheet_colors.dart';
import 'package:general/src/features/gift/data/gift_data.dart';
import 'package:general/src/features/gift/domain/gift_lucky_port.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/domain/entities/gifts_entity.dart';
import 'package:general/src/features/gift/domain/gift_transport.dart';
import 'package:general/src/features/gift/presentation/gift.dart';
import 'package:general/src/features/gift/presentation/view/widgets/most_used_gift_view.dart';
import 'package:general/src/features/gift/presentation/view/widgets/search_textfield.dart';

/// The share of the screen the `mico` sheet takes (SPEC 5.1: 463 of 891). The sheet draws at this height and nothing else; the screen behind stays visible above it.
const double giftMicoHeightFactor = 0.52;

GiftSheetColors _micoColors() => GiftSheetColors.mico;

const double _recipientsHeight = 58;
const double _tabsHeight = 44;
const double _bagIcon = 24;

/// The `mico` look of the gift sheet (look `mico` of `gifts.sheet`): one opaque surface with the recipients, the tabs, a four column grid and the send bar.
/// Only the drawing differs from `classic`: the tabs, the grid, the bag, the combo, the balance and every check come from the same code.
class GiftSheetMicoDesign extends StatelessWidget {
  const GiftSheetMicoDesign({
    required this.state,
    required this.filteredCategories,
    required this.giftController,
    required this.myDataModel,
    required this.isSingleUser,
    required this.userId,
    required this.userImage,
    required this.userName,
    required this.transport,
    this.colors = _micoColors,
    super.key,
  });

  final FetchGiftsStates state;
  final List<GiftCategoryEntity> filteredCategories;
  final TabController? giftController;
  final MyDataModel myDataModel;
  final bool isSingleUser;
  final String? userId;
  final String? userImage;
  final String? userName;
  final GiftTransport transport;

  /// The colours of the look (mico's own by default); read where the sheet builds.
  final GiftSheetColors Function() colors;

  PageViewGiftWidget _grid(
    BuildContext context, {
    required TypeGift type,
    required List<GiftsEntity> data,
    required RequestState reqState,
    required String message,
    required int categoryId,
  }) {
    return PageViewGiftWidget(
      giftType: type,
      data: data,
      state: reqState,
      message: message,
      userCoins: myDataModel.myStore?.coins.toString() ?? '',
      myData: myDataModel,
      categoryId: categoryId,
      gridPaddingTop: 0,
      cardBackgroundColor: null,
      selectedBorderColor: GiftSheetPaletteScope.of(context).pink,
      normalPriceColor: GiftSheetPaletteScope.of(context).ink,
      selectedPriceColor: GiftSheetPaletteScope.of(context).ink,
      enableAnimation: false,
      showDownloadProgress: true,
      showMusicIcon: false,
      micoLayout: true,
    );
  }

  /// The sheet is drawn with the colours of the look: the mico sheet's own fixed ones, or the ones another look hands in.
  @override
  Widget build(BuildContext context) => GiftSheetPaletteScope(colors: colors(), child: Builder(builder: _sheet));

  Widget _sheet(BuildContext context) {
    return Container(
      width: double.infinity,
      decoration: BoxDecoration(
        color: GiftSheetPaletteScope.of(context).surface,
        borderRadius: BorderRadius.vertical(top: 12.radiusCircular),
      ),
      child: Column(
        children: [
          if (!transport.hasFixedRecipient)
            isSingleUser
                ? GiftUserOnly(
                    userId: userId ?? '',
                    transport: transport,
                    userImage: userImage ?? '',
                    userName: userName ?? '',
                    selectedBorderColor: GiftSheetPaletteScope.of(context).pink,
                  )
                : GiftUser(
                    transport: transport,
                    containerHeight: _recipientsHeight,
                    useModernLayout: false,
                    selectedBorderColor: GiftSheetPaletteScope.of(context).pink,
                    labelTextColor: GiftSheetPaletteScope.of(context).ink,
                    seatNumberBackgroundColor: GiftSheetPaletteScope.of(context).ink,
                    seatNumberTextColor: GiftSheetPaletteScope.of(context).surface,
                    allButtonBackgroundColor: GiftSheetPaletteScope.of(context).capsule,
                    allButtonTextColor: GiftSheetPaletteScope.of(context).ink,
                    allButtonBorderRadius: AppRadius.full,
                    micoLayout: true,
                  ),
          SizedBox(
            height: _tabsHeight,
            child: Row(
              children: [
                Expanded(
                  child: GiftMicoTabs(
                    controller: giftController,
                    labels: [GiftStrings.mostUsed.tr(), ...filteredCategories.map((c) => c.title)],
                  ),
                ),
                // the bag stays at the end of the row and does not scroll with the tabs
                Padding(
                  padding: context.paddingSymmetric(horizontal: AppSpace.md),
                  child: SizedBox(
                    width: _bagIcon,
                    height: _bagIcon,
                    child: GiftBagButton(color: GiftSheetPaletteScope.of(context).ink),
                  ),
                ),
              ],
            ),
          ),
          Expanded(
            child: ValueListenableBuilder<bool>(
              valueListenable: GiftTabBarWithSearchState.showBagGiftNotifier,
              builder: (context, showBag, _) {
                if (showBag) {
                  return _grid(
                    context,
                    type: TypeGift.bag,
                    data: state.bagGifts,
                    reqState: state.bagReqState,
                    message: state.bagMessage,
                    categoryId: -2,
                  );
                }
                return AppTabPages(
                  controller: giftController,
                  children: [
                    MostUsedGiftView(
                      myDataModel: myDataModel,
                      includeLucky: GiftLucky.offeredOn(transport),
                      gridPaddingTop: 0,
                      cardBackgroundColor: null,
                      selectedBorderColor: GiftSheetPaletteScope.of(context).pink,
                      normalPriceColor: GiftSheetPaletteScope.of(context).ink,
                      selectedPriceColor: GiftSheetPaletteScope.of(context).ink,
                      enableAnimation: false,
                      showDownloadProgress: true,
                      showMusicIcon: false,
                      micoLayout: true,
                    ),
                    ...filteredCategories.map(
                      (category) => _grid(
                        context,
                        type: TypeGift.fromString(category.type),
                        data: state.getGiftsById(category.id),
                        reqState: state.getReqStateById(category.id),
                        message: state.getMessageById(category.id),
                        categoryId: category.id,
                      ),
                    ),
                  ],
                );
              },
            ),
          ),
          GiftBottomBar(
            showData: true,
            transport: transport,
            sizeFactor: 1.0,
            containerBackgroundColor: ColorManager.transparent,
            containerTopPadding: 0,
            coinImageScale: 4,
            rechargeTextColor: GiftSheetPaletteScope.of(context).pink,
            showRechargeArrow: true,
            rechargeArrowColor: GiftSheetPaletteScope.of(context).pink,
            sendButtonBorderWidth: 1,
            sendButtonBorderColor: GiftSheetPaletteScope.of(context).pink,
            numberDropdownIconColor: GiftSheetPaletteScope.of(context).ink,
            sendButtonGradientColors: GiftSheetPaletteScope.of(context).send,
            sendButtonBorderRadius: AppRadius.full,
            // the sizes list ("other") keeps the classic behaviour, in mico colours
            dialogBackgroundColor: GiftSheetPaletteScope.of(context).capsule,
            dialogBorderColor: ColorManager.transparent,
            selectionColor: GiftSheetPaletteScope.of(context).pink,
            numberFormatPrefix: '',
            micoLayout: true,
          ),
        ],
      ),
    );
  }
}

/// The tabs of the `mico` sheet: 17sp labels, a white line (10 x 2) under the chosen one, and a fade on the edge that has more tabs beyond it.
/// A tap on a tab leaves the bag view and the search, then moves the pages, like the tab bar of the other looks.
class GiftMicoTabs extends StatefulWidget {
  const GiftMicoTabs({required this.controller, required this.labels, super.key});

  final TabController? controller;
  final List<String> labels;

  @override
  State<GiftMicoTabs> createState() => _GiftMicoTabsState();
}

class _GiftMicoTabsState extends State<GiftMicoTabs> {
  final ScrollController _scroll = ScrollController();
  final List<GlobalKey> _keys = [];
  bool _moreBefore = false;
  bool _moreAfter = false;
  int? _lastIndex;

  @override
  void initState() {
    super.initState();
    widget.controller?.addListener(_changed);
  }

  @override
  void didUpdateWidget(GiftMicoTabs old) {
    super.didUpdateWidget(old);
    if (old.controller != widget.controller) {
      old.controller?.removeListener(_changed);
      widget.controller?.addListener(_changed);
    }
  }

  @override
  void dispose() {
    widget.controller?.removeListener(_changed);
    _scroll.dispose();
    super.dispose();
  }

  void _changed() {
    if (!mounted) return;
    setState(() {});
    final index = widget.controller?.index;
    if (index == _lastIndex || index == null || index >= _keys.length) return;
    _lastIndex = index;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final ctx = index < _keys.length ? _keys[index].currentContext : null;
      if (ctx != null && mounted) Scrollable.ensureVisible(ctx, duration: const Duration(milliseconds: 200), alignment: 0.5);
    });
  }

  bool _onMetrics(ScrollMetrics m) {
    final before = m.extentBefore > 1;
    final after = m.extentAfter > 1;
    if (before != _moreBefore || after != _moreAfter) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        setState(() {
          _moreBefore = before;
          _moreAfter = after;
        });
      });
    }
    return false;
  }

  @override
  Widget build(BuildContext context) {
    while (_keys.length < widget.labels.length) {
      _keys.add(GlobalKey());
    }
    final index = widget.controller?.index ?? 0;
    final fade = AppSpace.xxl;
    return ValueListenableBuilder<bool>(
      valueListenable: GiftTabBarWithSearchState.showBagGiftNotifier,
      builder: (context, bagShown, _) => NotificationListener<ScrollMetricsNotification>(
        onNotification: (n) => _onMetrics(n.metrics),
        child: NotificationListener<ScrollNotification>(
          onNotification: (n) => _onMetrics(n.metrics),
          child: ShaderMask(
            blendMode: BlendMode.dstIn,
            shaderCallback: (rect) {
              final w = rect.width == 0 ? 1.0 : rect.width;
              final edge = (fade / w).clamp(0.0, 0.4);
              return LinearGradient(
                begin: AlignmentDirectional.centerStart,
                end: AlignmentDirectional.centerEnd,
                colors: [
                  _moreBefore ? ColorManager.transparent : GiftSheetPaletteScope.of(context).ink,
                  GiftSheetPaletteScope.of(context).ink,
                  GiftSheetPaletteScope.of(context).ink,
                  _moreAfter ? ColorManager.transparent : GiftSheetPaletteScope.of(context).ink,
                ],
                stops: [0, edge, 1 - edge, 1],
              ).createShader(rect, textDirection: Directionality.of(context));
            },
            child: SingleChildScrollView(
              controller: _scroll,
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (var i = 0; i < widget.labels.length; i++)
                    GestureDetector(
                      key: _keys[i],
                      behavior: HitTestBehavior.opaque,
                      onTap: () {
                        GiftTabBarWithSearchState.showBagGiftNotifier.value = false;
                        GiftTabBarWithSearchState.showSearchNotifier.value = false;
                        widget.controller?.animateTo(i);
                      },
                      child: _tab(context, widget.labels[i], active: i == index && !bagShown),
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _tab(BuildContext context, String label, {required bool active}) {
    return Padding(
      padding: context.paddingSymmetric(horizontal: AppSpace.md),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text(
            label,
            maxLines: 1,
            style: context.bodyMedium.size(17).colorExt(active ? GiftSheetPaletteScope.of(context).ink : GiftSheetPaletteScope.of(context).tabInactive).copyWith(fontWeight: active ? FontWeight.w600 : FontWeight.w400),
          ),
          AppSpace.xs.hBox,
          Container(
            width: 10,
            height: 2,
            decoration: BoxDecoration(color: active ? GiftSheetPaletteScope.of(context).ink : ColorManager.transparent, borderRadius: AppRadius.full.radius),
          ),
        ],
      ),
    );
  }
}

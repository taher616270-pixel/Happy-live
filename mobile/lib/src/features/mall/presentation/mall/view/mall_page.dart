import 'dart:async';
import 'package:general/src/features/mall/bag_time_left.dart';
import 'package:general/src/features/mall/mall_routes.dart';
import 'package:general/src/features/animated_media/cache/ensure_asset.dart';
import 'package:general/src/features/mall/test_mall_bag_param.dart';
import 'package:general/src/features/mall/bag_types.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/place_value.dart';
import 'package:general/src/features/mall/mall_assets.dart';
import 'package:general/src/features/mall/mall_strings.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/components/spend_price/price_parse.dart';
import 'package:general/src/features/mall/mall.dart';
import 'package:general/src/features/mall/presentation/mall/bloc/mall_send_bloc/mall_send_bloc.dart';
import 'package:general/src/features/mall/presentation/component/mall_send_sheet.dart';
import 'package:general/src/features/mall/send_mall_param.dart';
import 'package:general/src/features/mall/presentation/mall/view/widgets/store_pick_pages.dart';
import 'package:general/src/features/mall/presentation/component/store_look_preview.dart';
import 'package:general/src/features/mall/presentation/component/store_vip_badge.dart';

part 'components/mall_tab_bar.dart';
part 'components/mall_tab_bar_view.dart';
part 'widgets/mall_product_item.dart';

class MallPage extends StatefulWidget {
  final int? index;

  const MallPage({this.index, super.key});

  @override
  State<MallPage> createState() => _MallPageState();
}

class _MallPageState extends State<MallPage> with TickerProviderStateMixin {
  late TabController controller;

  /// Fixed for the life of the page: the controller's length is built from it.
  final List<StoreShelf> _tabs = StoreShelf.shown;

  final MallBloc _mallBloc = di<MallBloc>();

  @override
  void initState() {
    super.initState();
    controller = TabController(
        length: _tabs.length,
        vsync: this,
        initialIndex: widget.index ?? 0);
    di<MallBloc>().add(ChangeAppBarUIMallEvent(index: widget.index ?? 0));

    _loadIfNeeded(controller.index);
    _tabIndex = controller.index;
    controller.addListener(
      () {
        di<MallBloc>().add(ChangeAppBarUIMallEvent(index: controller.index));
        _loadIfNeeded(controller.index);
        _enter(controller.index);
      },
    );
    _loadedWatch = _mallBloc.stream.listen((_) => _applyEntry());
  }

  late int _tabIndex;
  StreamSubscription<GetDataMallStates>? _loadedWatch;

  /// The kind a SWIPE just entered and which of its picks it starts at: the first when it came from the kind before it, the last when it came
  /// from the kind after it. Applied as soon as the kind's picks are known (its tab may still be loading). A tap on a kind's name never sets it:
  /// the pick the user chose there stays.
  ({int wareType, bool atLast})? _entry;

  /// True while a finger is dragging the kinds' pages, and while the store hands a swipe over to the next kind: the two ways a swipe changes the kind.
  bool _fingerOnKinds = false;
  bool _handingOver = false;

  void _enter(int index) {
    if (index == _tabIndex) return;
    final cameFromBefore = index > _tabIndex;
    _tabIndex = index;
    if (!(_fingerOnKinds || _handingOver)) {
      _entry = null; // a tap on a kind's name: no pending entry of an earlier swipe either
      return;
    }
    _entry = (wareType: _tabs[index].wareType, atLast: !cameFromBefore);
    _applyEntry();
  }

  void _applyEntry() {
    final entry = _entry;
    if (entry == null) return;
    final state = _mallBloc.state;
    final request = state.tab(entry.wareType).request;
    final ids = StoreKinds.of(entry.wareType)?.pickIds(state.extras[entry.wareType]) ?? const <int>[];
    if (ids.isEmpty && (request == RequestState.idle || request == RequestState.loading)) return;
    _entry = null;
    if (ids.isEmpty) return;
    _mallBloc.add(SelectKindPickEvent(wareType: entry.wareType, pick: entry.atLast ? ids.last : ids.first));
  }

  bool _handedOver = false;

  /// A sideways swipe that ran into the end of a kind's picks moves on to the next kind (the one before it at the start). One hand-over per swipe.
  bool _onScroll(ScrollNotification n) {
    if (n.depth == 0 && n.metrics is PageMetrics) {
      // the kinds' own pages: a finger on them is a swipe between kinds, the controller moving by itself (a tap on a name) is not
      if (n is ScrollStartNotification && n.dragDetails != null) _fingerOnKinds = true;
      if (n is ScrollEndNotification) _fingerOnKinds = false;
      return false;
    }
    if (n.metrics is! PageMetrics) return false;
    if (n is ScrollStartNotification) {
      _handedOver = false;
    } else if (n is OverscrollNotification && !_handedOver && n.dragDetails != null && !controller.indexIsChanging) {
      // Two guards, both stay: `_handedOver` is the one that says one hand-over per swipe; `indexIsChanging` keeps a hand-over from starting while
      // the pages are still moving to a kind (the animation of a tap on a name, or of the hand-over before). Taking out only one of them changes nothing a
      // test can see; taking out both lets one long drag run through several kinds.
      final to = controller.index + (n.overscroll < 0 ? -1 : 1);
      if (to < 0 || to >= _tabs.length) return false;
      _handedOver = true;
      _handingOver = true;
      try {
        controller.animateTo(to);
      } finally {
        _handingOver = false;
      }
    }
    return false;
  }

  /// Loads the tab at [index] unless it already holds its data.
  void _loadIfNeeded(int index) {
    final wareType = _tabs[index].wareType;
    if (_mallBloc.state.tab(wareType).request != RequestState.loaded) {
      _mallBloc.add(GetMallTabEvent(wareType: wareType, isLoading: true));
    }
  }

  /// Pull-to-refresh of a tab: asks for the list again and ends when the answer has come (the pull spinner stays until then).
  Future<void> _reloadTab(int wareType) {
    final done = Completer<void>();
    _mallBloc.add(GetMallTabEvent(wareType: wareType, done: done));
    return done.future;
  }

  @override
  void dispose() {
    _loadedWatch?.cancel();
    controller.dispose();
    di<MallBloc>().add(const ChangeAppBarUIMallEvent(index: 0));
    super.dispose();
  }

  /// A tab's body: its kind's own (e.g. a category strip over the grid) or the plain grid.
  Widget _tabBody(BuildContext context, GetDataMallStates state, StoreShelf tab) {
    Widget grid({
      required List<MallEntity> items,
      required bool isLoading,
      Key? gridKey,
    }) =>
        _MallTabBarView(
          key: gridKey,
          mall: items,
          tabType: tab.type,
          wareType: tab.wareType,
          isLoading: isLoading,
        );

    return StoreKinds.of(tab.wareType)?.buildTab(
          context,
          StoreKindTab(
            state: state,
            bloc: _mallBloc,
            grid: grid,
            pages: ({required ids, required selected, required onSelect, required page}) =>
                StorePickPages(ids: ids, selected: selected, onSelect: onSelect, page: page),
          ),
        ) ??
        grid(
          items: state.tab(tab.wareType).items,
          isLoading: state.tab(tab.wareType).request.isLoading,
        );
  }

  @override
  Widget build(BuildContext context) {
    final normalPage = BlocListener<MallSendBloc, MallSendState>(
      bloc: di<MallSendBloc>(),
      listener: (context, state) {
        if (state is SendSuccessState) {
          AppToast.success(context, state.message);
        } else if (state is SendErrorState) {
          Places.call('wallet.spend_failure', {'context': context, 'price': state.price, 'message': state.message});
        } else if (state is SendLoadingState) {
          AppToast.show(context, '', tone: AppToastTone.success, loading: true);
        }
      },
      child: BlocListener<MallBuyBloc, MallBuyState>(
        bloc: di<MallBuyBloc>(),
        listener: (_, state) {
          if (state is BuySuccessState) {
            AppToast.success(context, state.massage);
            Places.call('wallet.balance', {'op': 'refresh'});
          } else if (state is BuyErrorState) {
            Places.call('wallet.spend_failure', {'context': context, 'price': state.price, 'message': state.massage});
            final reload = state.reloadWareType;
            if (reload != null) {
              // Somebody else got it: show the shop as it is now.
              _mallBloc.add(GetMallTabEvent(wareType: reload));
            }
          } else if (state is BuyLoadingState) {
            AppToast.show(context, '', tone: AppToastTone.success, loading: true);
          }
        },
        child: BlocBuilder<MallBloc, GetDataMallStates>(
          bloc: _mallBloc,
          buildWhen: (prev, curr) =>
              prev.tabs != curr.tabs ||
              prev.selectedItem != curr.selectedItem ||
              prev.extras != curr.extras ||
              prev.picks != curr.picks,
          builder: (context, state) {
            return AppScaffold(
              backgroundColor: ColorManager.scaffoldBgAlt,
              appBar: AppBarWidget(
                backgroundColor: ColorManager.scaffoldBg,
                title: MallStrings.store.tr(),
                actions: [
                  AppButton(
                    label: MallStrings.myBag.tr(),
                    variant: AppButtonVariant.ghost,
                    size: AppButtonSize.sm,
                    expand: false,
                    onPressed: () {
                      Navigator.pushNamed(context, MallRoutes.bag);
                    },
                  )
                ],
              ),
              body: Column(
                children: [
                  _MallTabBar(controller: controller, tabs: _tabs),
                  AppSpace.xs.hBox,
                  Expanded(
                    child: NotificationListener<ScrollNotification>(
                      onNotification: _onScroll,
                      child: AppTabPages(
                      controller: controller,
                      children: [
                        for (final tab in _tabs)
                          AppAsyncView(
                            title: tab.emptyTitle.tr(),
                            subTitle: MallStrings.subEmptyStore.tr(),
                            reqState: state.tab(tab.wareType).request,
                            isNeedLoadingWidget: true,
                            // the empty and the error panel pull down to refresh (no refresh button): the future ends when the tab has loaded
                            onRefresh: () => _reloadTab(tab.wareType),
                            onTap: () {
                              _mallBloc
                                  .add(GetMallTabEvent(wareType: tab.wareType));
                            },
                            child: _tabBody(context, state, tab),
                          ),
                      ],
                    ),
                    ),
                  ),
                ],
              ),
            );
          },
        ),
      ),
    );

    return normalPage;
  }
}

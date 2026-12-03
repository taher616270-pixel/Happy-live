import 'dart:async';

import 'package:general/src/features/animated_media/cache/ensure_asset.dart';
import 'package:general/src/features/mall/test_mall_bag_param.dart';
import 'package:general/src/features/mall/bag_types.dart';
import 'package:general/src/features/mall/mall_strings.dart';
import 'package:general/src/features/mall/mall_assets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/mall/mall.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/mall/presentation/component/mall_send_sheet.dart';
import 'package:general/src/features/mall/presentation/bag/bloc/bag_send_bloc/bag_send_bloc.dart';
import 'package:general/src/features/mall/bag_params.dart';
import 'package:skeletonizer/skeletonizer.dart';

import 'package:general/src/features/mall/bag_item_parameters.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/mall/bag_sections.dart';
import 'package:general/src/features/mall/bag_entries.dart';

part '../view/components/bag_tab_bar.dart';

part '../view/components/bag_tab_bar_view.dart';

part '../view/widgets/bag_product_item.dart';

part '../view/widgets/bag_section_view.dart';

class BagPage extends StatefulWidget {
  const BagPage({this.sectionLoader = fetchBagSections, super.key});

  final Future<Map<String, List<BagSectionItem>>> Function() sectionLoader;

  @override
  State<BagPage> createState() => _BagPageState();
}

class _BagPageState extends State<BagPage> with TickerProviderStateMixin {
  late TabController controller;

  /// The enabled kinds plus the stopped ones the user still owns items of. It
  /// changes when a stopped kind's bag arrives, and the controller is rebuilt.
  List<StoreTab> _tabs = StoreTab.shown;
  late ValueNotifier<int> valueListenable;

  /// The tabs features added after the store's own kinds (Places `mall.bag_section`).
  final List<BagSectionSpec> _sections = bagSectionSpecs();

  /// The tabs on screen, in the store's order: [_tabs] and [_sections] together.
  List<BagEntry> _entries = const [];
  final MyBagBloc _bloc = di<MyBagBloc>();

  @override
  void initState() {
    super.initState();
    valueListenable = ValueNotifier<int>(0);
    _tabs = StoreTab.shownInBag(_ownedStopped(_bloc.state));
    _entries = bagEntries(_tabs, _sections);
    controller = _newController(0);
    _loadIfNeeded(controller.index);
    // A stopped kind has no tab unless the user still owns items of it: ask
    // for its bag quietly and the tab appears once something comes back.
    for (final tab in StoreTab.stopped) {
      if (_bloc.state.requestFor(tab) != RequestState.loaded) {
        _bloc.add(loadBagEventFor(tab));
      }
    }
  }

  Set<StoreTab> _ownedStopped(MyBagState state) => {
    for (final tab in StoreTab.stopped)
      if (state.requestFor(tab) == RequestState.loaded &&
          state.bagFor(tab).isNotEmpty)
        tab,
  };

  TabController _newController(int index) {
    final c = TabController(
      length: _entries.length,
      vsync: this,
      initialIndex: index,
    );
    c.addListener(() {
      final tab = _entries[c.index].tab;
      if (tab != null) {
        di<MyBagBloc>().add(ChangeAppBarUIEvent(index: _tabs.indexOf(tab)));
        _loadIfNeeded(c.index);
      }
      valueListenable.value++;
    });
    return c;
  }

  /// Rebuilds the tab list when the owned stopped kinds changed, keeping the
  /// tab the user is on.
  void _syncTabs(MyBagState state) {
    final next = StoreTab.shownInBag(_ownedStopped(state));
    final nextEntries = bagEntries(next, _sections);
    if (listEquals(nextEntries, _entries)) return;
    final current = _entries[controller.index.clamp(0, _entries.length - 1)];
    final old = controller;
    final at = nextEntries.indexOf(current);
    setState(() {
      _tabs = next;
      _entries = nextEntries;
      controller = _newController(at < 0 ? 0 : at);
    });
    WidgetsBinding.instance.addPostFrameCallback((_) => old.dispose());
  }

  /// Pull to refresh on an empty or failed tab: asks again and waits for the bloc's answer (a pull that gets no new state ends after 10 s).
  Future<void> _reload(StoreTab tab) async {
    final answer = _bloc.stream.first;
    _bloc.add(loadBagEventFor(tab));
    try {
      await answer.timeout(const Duration(seconds: 10));
    } on TimeoutException {
      return;
    }
  }

  /// Loads the tab at [index] unless it already holds its data.
  void _loadIfNeeded(int index) {
    final tab = _entries[index].tab;
    if (tab == null) return;
    if (_bloc.state.requestFor(tab) != RequestState.loaded) {
      _bloc.add(loadBagEventFor(tab, isLoading: true));
    }
  }

  @override
  void dispose() {
    controller.dispose();
    valueListenable.value = 0;
    di<MyBagBloc>().add(const ChangeAppBarUIEvent(index: 0));
    di<MyBagBloc>().add(const SelectBagItemEvent(selectedItem: null));

    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final normalPage = BlocBuilder<UseUnUseBloc, UseUnUseState>(
      bloc: di<UseUnUseBloc>(),
      buildWhen: (prev, curr) => false,
      builder: (context, state) {
        return BlocConsumer<MyBagBloc, MyBagState>(
          bloc: _bloc,
          listenWhen:
              (prev, curr) => [
                for (final tab in StoreTab.stopped) ...[
                  prev.requestFor(tab) != curr.requestFor(tab),
                  prev.bagFor(tab) != curr.bagFor(tab),
                ],
              ].contains(true),
          listener: (context, state) => _syncTabs(state),
          buildWhen:
              (prev, curr) => [
                for (final tab in StoreTab.values) ...[
                  prev.requestFor(tab) != curr.requestFor(tab),
                  prev.bagFor(tab) != curr.bagFor(tab),
                  prev.selectedFor(tab) != curr.selectedFor(tab),
                ],
              ].contains(true),
          builder: (context, state) {
            return AppScaffold(
              backgroundColor: ColorManager.scaffoldBgAlt,
              appBar: AppBarWidget(
                backgroundColor: ColorManager.scaffoldBg,
                title: MallStrings.myBag.tr(),
              ),
              body: Column(
                children: [
                  BagTabBar(controller: controller, entries: _entries),
                  AppSpace.xs.hBox,
                  Expanded(
                    child: AppTabPages(
                      controller: controller,
                      children: [
                        for (final entry in _entries)
                          if (entry.tab case final tab?)
                            AppAsyncView(
                              isNeedLoadingWidget: true,
                              reqState: state.requestFor(tab),
                              title: tab.emptyTitle.tr(),
                              subTitle: tab.emptySub.tr(),
                              onTap: () => _bloc.add(loadBagEventFor(tab)),
                              onRefresh: () => _reload(tab),
                              child: BagTabBarView(
                                bagList: state.bagFor(tab),
                                selectedItem: state.selectedFor(tab),
                                tabType: tab.type,
                                isLoading: state.requestFor(tab).isLoading,
                              ),
                            )
                          else
                            BagSectionView(
                              slug: entry.section!.slug,
                              load: widget.sectionLoader,
                              onTap: entry.section!.onTap,
                            ),
                      ],
                    ),
                  ),
                ],
              ),
            );
          },
        );
      },
    );

    return normalPage;
  }
}

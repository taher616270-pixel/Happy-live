import 'package:general/src/features/wallet/wallet_slots.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_cubit.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/wallet_strings.dart';
import 'package:general/src/features/wallet/presentation/bloc/wallet_tab_cubit.dart';
import 'package:general/src/features/wallet/presentation/bloc/my_store/my_store_bloc.dart';
import '../components/coins_tab_bar.dart';
import 'components/wallet_tabs.dart';
import 'components/coins_tab_bar_view.dart';

class CoinsScreen extends StatefulWidget {
  final int? index;

  const CoinsScreen({super.key, this.index});

  @override
  State<CoinsScreen> createState() => CoinsScreenState();
}

class CoinsScreenState extends State<CoinsScreen>
    with TickerProviderStateMixin {
  late TabController _controller;
  List<WalletTabEntry> _extras = const [];

  @override
  void initState() {
    super.initState();
    di<WalletTabCubit>().select(0);

    di<MyStoreBloc>().store.refresh();
    // [index] can arrive from a route argument (deep link from the host
    // center), so an out-of-range one falls back to coins: a feature's tab may not exist for this user
    // and an out-of-range initialIndex asserts at construction.
    _extras = WalletTabs.extras(context);
    _controller = _newController(widget.index ?? 0);

    // what the coins tab shows besides the balance (the gateways' packages) loads itself when the wallet opens
    for (final section in WalletCoinSection.registered()) {
      section.load?.call();
    }

    // Opening straight on a tab does not fire the listener, so the header
    // colour/label would keep describing the first tab until the user swiped.
    if (_controller.index != 0) _syncSelectedTab();
  }

  TabController _newController(int initial) {
    final length = WalletTabs.baseCount + _extras.length;
    return TabController(
      length: length,
      vsync: this,
      initialIndex: initial >= 0 && initial < length ? initial : 0,
    )..addListener(() {
        if (_controller.indexIsChanging) return;
        _syncSelectedTab();
      });
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  /// A feature's tab can appear after the screen opened (the condition waits on
  /// the user's data), so the tab count is re-read on every build.
  void _refreshExtras(List<WalletTabEntry> now) {
    if (now.length == _extras.length &&
        List.generate(now.length, (i) => now[i].id == _extras[i].id)
            .every((same) => same)) {
      return;
    }
    final old = _controller;
    _extras = now;
    _controller = _newController(old.index);
    WidgetsBinding.instance.addPostFrameCallback((_) => old.dispose());
  }

  /// Tells the header and the tab bar which tab is selected: coins or a feature's.
  void _syncSelectedTab() => di<WalletTabCubit>().select(_controller.index);

  @override
  Widget build(BuildContext context) {
    _refreshExtras(WalletTabs.extras(context));
    final normalPage = BlocBuilder<WalletTabCubit, int>(
      bloc: di<WalletTabCubit>(),
      builder: (context, tabIndex) {
        return AppScaffold(
          resizeToAvoidBottomInset: false,
          title: WalletStrings.wallet.tr(),
          body: DefaultTabController(
            length: _controller.length,
            child: Column(
              children: [
                CoinsTabBar(
                  controller: _controller,
                  extraTabs: _extras,
                ),
                Expanded(
                  child: RefreshIndicatorWidget(
                    onRefresh: () async {
                      for (final section in WalletCoinSection.registered()) {
                        section.refresh?.call();
                      }
                      di<MyStoreBloc>().store.refresh();
                      if (di.isRegistered<UserDiamondCubit>()) di<UserDiamondCubit>().refresh();
                    },
                    child: CoinsTabBarView(
                      controller: _controller,
                      extraTabs: _extras,
                    ),
                  ),
                )
              ],
            ),
          ),
        );
      },
    );

    return normalPage;
  }
}

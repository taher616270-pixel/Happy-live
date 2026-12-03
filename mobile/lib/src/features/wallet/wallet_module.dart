import 'package:general/src/features/wallet/wallet_routes.dart';
import 'package:general/src/features/wallet/web_recharge_result.dart';
import 'package:general/src/features/wallet/wallet_web_links.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/features/wallet/presentation/coin_icon.dart';
import 'package:general/src/components/web_view/web_view_bridge.dart';
import 'package:general/src/features/wallet/domain/use_case/my_store_use_case.dart';
import 'package:general/src/features/wallet/presentation/bloc/my_store/my_store_bloc.dart';
import 'package:general/src/features/wallet/spend/wallet_spend_places.dart';
import 'package:general/src/features/wallet/wallet_balance.dart';
import 'package:flutter/material.dart';
import 'package:get_it/get_it.dart';

import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/widgets/image_widget.dart';
import 'package:general/src/core/network/dio_factory.dart';
import 'package:general/src/features/wallet/data/data_source/wallet_remote_data_source.dart';
import 'package:general/src/features/wallet/data/repo_imp/wallet_repo_imp.dart';
import 'package:general/src/features/wallet/domain/base_repo/wallet_base_repository.dart';
import 'package:general/src/features/wallet/domain/use_case/coins_log_uc.dart';
import 'package:general/src/features/wallet/presentation/bloc/coins_log/coins_log_bloc.dart';
import 'package:general/src/features/wallet/presentation/view/coins_log_screen.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/wallet/presentation/bloc/wallet_tab_cubit.dart';
import 'package:general/src/features/wallet/presentation/view/components/wallet_tabs.dart';
import 'package:general/src/features/wallet/presentation/view/coins_screen.dart';
import 'package:general/src/features/wallet/wallet_assets.dart';
import 'package:general/src/features/wallet/wallet_slots.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_api.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_cubit.dart';
import 'package:general/src/features/wallet/diamonds/user_diamond_tab.dart';
import 'package:general/src/features/wallet/presentation/diamond_icon.dart';
import 'package:general/src/features/wallet/wallet_strings.dart';

/// Id of the wallet row in the profile menu.
const String walletMenuEntryId = 'wallet';

/// The wallet row, first on the classic profile card. `after('wallet')` rows (store, VIP, bag...) follow it.
final ProfileMenuEntry walletMenuEntry = ProfileMenuEntry(
  id: walletMenuEntryId,
  order: 0,
  feature: walletFeature,
  titleKey: WalletStrings.wallet,
  spots: const {ProfileMenuSkin('classic'): ProfileMenuSpot.before('wallet')},
  iconKey: 'wallet.menu.icon',
  iconBuilder: (_) => ImageWidget(image: WalletAssets.walletIcon, height: 28, width: 28),
  onTap: (context) => Navigator.pushNamed(context, WalletRoutes.coinsPage),
);

/// Opens the wallet screen (`wallet.open`): `call({context, tab: int?})` pushes it (on tab `tab` when given); `route` is its route
/// name, for a screen that pops back to it.
final PlaceEntry walletOpenEntry = PlaceEntry(
  id: 'open',
  feature: walletFeature,
  data: {
    'route': WalletRoutes.coinsPage,
    'call': (Map<String, Object?> args) async {
      await Navigator.of(args['context'] as BuildContext).pushNamed(WalletRoutes.coinsPage, arguments: args['tab']);
      return <String, Object?>{};
    },
  },
);

/// What other features may ask of the wallet screen's tab strip, by key (`wallet.layout`): `baseCount` (`int Function()`, the
/// tabs the wallet draws itself) and `extras` (`List<String> Function(BuildContext)`, the ids of the tabs features registered).
final PlaceEntry walletLayoutEntry = PlaceEntry(
  id: 'layout',
  feature: walletFeature,
  data: {
    'baseCount': () => WalletTabs.baseCount,
    'extras': (BuildContext context) => [for (final tab in WalletTabs.extras(context)) tab.id],
  },
);

/// The wallet (slug `wallet`): the coins tab and the screen that holds it and the tabs features add (`coins_page`), the coin record (the
/// "record" button on the coin card opens `GET /api/coins-log`), and its row in the profile menu. What a wallet can do beyond
/// showing a balance comes in through its slots: the gateways' coin packages (the `wallet.coin_section` place), the top-up rows
/// (the `wallet.topup` place, the charge agency's door) and the tabs after coins (the `wallet.tab` place: its own user diamonds; the host's
/// dollars are in his agency page, not here). Closing the app
/// switch removes the screen, the record route and the row.
class WalletModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    // The currency picture other features draw (the panel's coin image), asked for by key: they import nothing of the wallet.
    Places.register(
      'wallet.coin_icon',
      PlaceEntry(id: 'coin', feature: 'wallet', data: {
        'build': (Map<String, Object?> args) {
          final size = (args['size'] as num?)?.toDouble();
          // the user diamond follows the panel's own picture, like the coin
          if (args['kind'] == 'userDiamond') {
            return DiamondIcon(size: size ?? (args['height'] as num?)?.toDouble(), fit: args['fit'] as BoxFit? ?? BoxFit.contain);
          }
          // A named picture of the wallet that is NOT the coin (`diamondIcon`...), drawn as it is.
          final kind = WalletAssets.byKind(args['kind']);
          if (kind != null) {
            return Image.asset(
              kind,
              width: (args['width'] as num?)?.toDouble() ?? size,
              height: (args['height'] as num?)?.toDouble() ?? size,
              scale: (args['scale'] as num?)?.toDouble(),
              fit: args['fit'] as BoxFit?,
            );
          }
          // The coin is ONE picture: the panel's, else the wallet's baked default. `fallbackAsset` / `fallbackKind` (and the coin kinds
          // `coin`, `coinsIcon`, `coinsVip`) are what the features asked for before the coin was one: they are read no more, so a coin never differs by screen.
          final width = (args['width'] as num?)?.toDouble();
          final height = (args['height'] as num?)?.toDouble();
          return CoinIcon(
            // a place that names no size (it sized the baked picture by `scale`) gets a text-height coin, never the file's own pixels
            size: size ?? (width == null && height == null ? 16 : null),
            width: width,
            height: height,
            fit: args['fit'] as BoxFit? ?? BoxFit.contain,
          );
        },
      }),
    );
    di.registerLazySingleton<WalletRemoteDataSource>(
      () => WalletRemoteDataSourceImp(di<DioFactory>()),
    );
    di.registerLazySingleton<WalletBaseRepository>(
      () => WalletRepositoryImp(remoteDataSource: di()),
    );
    di.registerLazySingleton(() => CoinsLogUC(repository: di()));
    di.registerLazySingleton(() => CoinsLogBloc(di()));
    di.registerLazySingleton(() => UserDiamondCubit(
          UserDiamondApi(di<DioFactory>()),
          onConverted: (_) {
            if (di.isRegistered<MyStoreBloc>()) di<MyStoreBloc>().store.refresh();
          },
        ));
    Places.register(walletTabPlace, userDiamondTab);
    di.registerLazySingleton(() => MyStoreUseCase(repository: di()));
    di.registerLazySingleton(() => MyStoreBloc(getMyStoreUseCase: di()),
        dispose: (bloc) => bloc.close());
    Places.register('menu.refresh', walletMenuRefreshEntry());
    registerSpendPlaces();
    Places.register(
      walletBalancePlace,
      walletBalanceEntry(
          () => di.isRegistered<MyStoreBloc>() ? di<MyStoreBloc>().store : null,
          onChanged: () {
            if (di.isRegistered<MyStoreBloc>()) di<MyStoreBloc>().add(const GetMyStoreEvent());
          }),
    );
    // A payment or an order form finished inside core's WebViewEvents: show it and refresh the balance.
    WebViewBridge.onPageResult(showWebRechargeResult);
    // The recharge button of a page in a web view (the charge king's bar).
    WebViewBridge.command(walletRechargeWebPrefix, openRechargeFromWeb);

    di.registerLazySingleton(() => WalletTabCubit());
    profileMenuEntries.register(walletMenuEntry);
    Places.register('wallet.layout', walletLayoutEntry);
    Places.register('wallet.open', walletOpenEntry);
    stripGates.register(StripGate(id: 'wallet', feature: walletFeature, blocks: (route) => route == WalletRoutes.coinsPage));

  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) {
    if (!AppFeatures.isEnabled(walletFeature)) return null;
    switch (settings.name) {
      case WalletRoutes.coinsPage:
        // Optional int argument = the tab to open on (e.g. the host center's profits card deep-links straight to the profits
        // tab). Every existing caller passes nothing and still lands on the first tab.
        final tabIndex = settings.arguments;
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => CoinsScreen(index: tabIndex is int ? tabIndex : null),
        );
      case WalletRoutes.coinsLogScreen:
        return MaterialPageRoute(
          settings: settings,
          builder: (_) => const CoinsLogScreen(),
        );
    }
    return null;
  }
}

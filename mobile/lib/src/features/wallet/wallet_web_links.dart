import 'package:general/src/core/base/app_features.dart';
import 'package:general/src/core/utils/methods.dart';
import 'package:general/src/features/wallet/wallet_routes.dart';
import 'package:general/src/features/wallet/wallet_slots.dart';

/// The page a web view asks the wallet to open (`open_recharge:<kind>`): only `coins` is known.
/// `WalletModule` installs it on `WebViewBridge`; anything else, or a closed wallet, does nothing.
const String walletRechargeWebPrefix = 'open_recharge:';

void openRechargeFromWeb(String kind) {
  if (kind != 'coins') return;
  if (!AppFeatures.isEnabled(walletFeature)) return;
  final navigator = SafeNavigator.state;
  if (navigator == null) return;
  navigator.pushNamed(WalletRoutes.coinsPage);
}

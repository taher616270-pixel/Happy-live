
/// Assets owned by the wallet feature.
abstract final class WalletAssets {
  static String get refreshIcon => "lib/src/features/wallet/assets/icons/refresh-icon.png";
  static String get walletIcon => "lib/src/features/wallet/assets/icons/wallet.webp";
  static String get diamondsIcon => "lib/src/features/wallet/assets/icons/diamonds_icon.png";
  static String get diamondIcon => "lib/src/features/wallet/assets/icons/dimond_icon.png";
  static String get userDiamond => "lib/src/features/wallet/assets/icons/user_diamond.png";
  static String get coin => "lib/src/features/wallet/assets/icons/coin.png";

  /// The picture a place asks for by name (`diamondIcon`...), or null. The coin is not one of them: it is `CoinIcon` (the panel's picture, else [coin]).
  static String? byKind(Object? kind) => switch (kind) {
        'diamondsIcon' => diamondsIcon,
        'diamondIcon' => diamondIcon,
        'userDiamond' => userDiamond,
        'refreshIcon' => refreshIcon,
        _ => null,
      };
}

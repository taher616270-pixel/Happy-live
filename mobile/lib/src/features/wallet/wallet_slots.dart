import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';

/// App-switch slug of the wallet.
const String walletFeature = 'wallet';

/// The places the wallet draws from, by key. The wallet fills nothing here: other features register a [PlaceEntry] under the key and
/// the wallet reads it. A key nobody registered is empty, and the wallet draws nothing for it.
const String walletTopUpPlace = 'wallet.topup';
const String walletTabPlace = 'wallet.tab';
const String walletCoinSectionPlace = 'wallet.coin_section';

/// A way to top up beyond the wallet's own (the charge agency's "shipping from the agency"). Registered with data `titleKey`
/// (translation key), `onTap` (`void Function(BuildContext)`) and optionally `visible` (`bool Function(BuildContext)`).
class WalletTopUpMethod {
  const WalletTopUpMethod({required this.id, required this.titleKey, required this.onTap, this.visible});

  final String id;
  final String titleKey;
  final void Function(BuildContext context) onTap;
  final bool Function(BuildContext context)? visible;

  static List<WalletTopUpMethod> registered() => [
        for (final e in Places.entries(walletTopUpPlace))
          if (e.get<String>('titleKey') != null && e.get<void Function(BuildContext)>('onTap') != null)
            WalletTopUpMethod(
              id: e.id,
              titleKey: e.get<String>('titleKey')!,
              onTap: e.get<void Function(BuildContext)>('onTap')!,
              visible: e.get<bool Function(BuildContext)>('visible'),
            ),
      ];
}

/// A tab a feature adds after the wallet's own (the agency's diamonds and profits). Registered with data `titleKey`, `builder`
/// (`WidgetBuilder`, the whole body) and optionally `visible` (`bool Function(BuildContext)`), `balanceCard` (`WidgetBuilder`, the card under the header:
/// a tab without one draws none) and `backdrop` (`WidgetBuilder`, what shows faded behind the tab bar; it returns a Positioned).
class WalletTabEntry {
  const WalletTabEntry({
    required this.id,
    required this.titleKey,
    required this.builder,
    this.visible,
    this.balanceCard,
    this.backdrop,
  });

  final String id;
  final String titleKey;
  final WidgetBuilder builder;
  final bool Function(BuildContext context)? visible;
  final WidgetBuilder? balanceCard;
  final WidgetBuilder? backdrop;

  static List<WalletTabEntry> registered() => [
        for (final e in Places.entries(walletTabPlace))
          if (e.get<String>('titleKey') != null && e.get<WidgetBuilder>('builder') != null)
            WalletTabEntry(
              id: e.id,
              titleKey: e.get<String>('titleKey')!,
              builder: e.get<WidgetBuilder>('builder')!,
              visible: e.get<bool Function(BuildContext)>('visible'),
              balanceCard: e.get<WidgetBuilder>('balanceCard'),
              backdrop: e.get<WidgetBuilder>('backdrop'),
            ),
      ];
}

/// A block a feature draws in the coins tab (the gateways' coin packages). Registered with data `builder` and optionally `load` /
/// `refresh` (`void Function()`).
class WalletCoinSection {
  const WalletCoinSection({required this.id, required this.builder, this.load, this.refresh});

  final String id;
  final WidgetBuilder builder;
  final void Function()? load;
  final void Function()? refresh;

  static List<WalletCoinSection> registered() => [
        for (final e in Places.entries(walletCoinSectionPlace))
          if (e.get<WidgetBuilder>('builder') != null)
            WalletCoinSection(
              id: e.id,
              builder: e.get<WidgetBuilder>('builder')!,
              load: e.get<void Function()>('load'),
              refresh: e.get<void Function()>('refresh'),
            ),
      ];
}

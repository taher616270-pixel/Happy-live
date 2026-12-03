import 'package:general/src/features/wallet/wallet_slots.dart';
import 'package:general/src/core/index.dart';

/// Which tabs the wallet screen has: the base's own (coins) followed by the ones features
/// registered in the `wallet.tab` place, in their order. The wallet names none of them.
class WalletTabs {
  const WalletTabs._();

  /// The tabs the wallet draws itself: coins.
  static const int baseCount = 1;

  /// The feature's tab at [index] of the tab strip, or null for coins (or an index past the tabs).
  static WalletTabEntry? extraAt(List<WalletTabEntry> extras, int index) {
    final at = index - baseCount;
    return at >= 0 && at < extras.length ? extras[at] : null;
  }

  /// Registered tabs to draw now, honouring each entry's own condition.
  static List<WalletTabEntry> extras(BuildContext context) =>
      WalletTabEntry.registered().where((e) => e.visible?.call(context) ?? true).toList();

  /// The tab-bar labels of [extras], translated, in order.
  static List<Widget> labels(BuildContext context, List<WalletTabEntry> extras) =>
      [
        for (final tab in extras)
          TextWidget(tab.titleKey.tr(),
              key: ValueKey('wallet_tab_label_${tab.id}'),
              style: context.bodyMedium
                  .size(14)
                  .colorExt(ColorManager.textPrimary)),
      ];

  /// The bodies of [extras], each the registering feature's own widget.
  static List<Widget> bodies(List<WalletTabEntry> extras) => [
        for (final tab in extras)
          KeyedSubtree(
            key: ValueKey('wallet_tab_${tab.id}'),
            child: Builder(builder: tab.builder),
          ),
      ];
}

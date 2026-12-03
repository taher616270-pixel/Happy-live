import 'package:general/src/features/wallet/wallet_slots.dart';
import 'package:general/src/core/index.dart';
import 'coins_view.dart';
import 'wallet_tabs.dart';

class CoinsTabBarView extends StatelessWidget {
  final TabController controller;
  final List<WalletTabEntry> extraTabs;

  const CoinsTabBarView({
    required this.controller,
    this.extraTabs = const [],
    super.key,
  });

  @override
  Widget build(BuildContext context) {
    return AppTabPages(
      controller: controller,
      physics: const NeverScrollableScrollPhysics(),

      children: [
        const CoinsView(),
        ...WalletTabs.bodies(extraTabs),
      ],
    );
  }
}

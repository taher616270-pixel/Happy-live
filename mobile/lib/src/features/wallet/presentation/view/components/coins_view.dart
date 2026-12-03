import 'package:general/src/features/wallet/wallet_strings.dart';
import 'package:general/src/features/wallet/wallet_slots.dart';
import 'package:general/src/features/wallet/presentation/components/wallet_card_insets.dart';
import 'package:general/src/features/wallet/presentation/view/components/wallet_topup_rows.dart';
import 'package:general/src/features/wallet/presentation/bloc/my_store/my_store_bloc.dart';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/wallet_assets.dart';

/// The coins tab: the "recharge" header with its refresh button, the top-up rows features registered (the `wallet.topup` place) and the
/// blocks features draw under them (the `wallet.coin_section` place, the gateways' coin packages). The wallet knows none of them by name.
class CoinsView extends StatefulWidget {
  const CoinsView({super.key});

  @override
  State<CoinsView> createState() => _CoinsViewState();
}

class _CoinsViewState extends State<CoinsView> {
  @override
  Widget build(BuildContext context) {
    final sections = WalletCoinSection.registered();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        110.hBox,
        // the header starts where the coins card's text does, the list under it where the card's edge does
        Padding(
          padding: EdgeInsetsDirectional.symmetric(horizontal: WalletCardInsets.content),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              TextWidget(
                WalletStrings.recharge.tr(),
                style: context.bodyMedium
                    .size(15)
                    .w600
                    .colorExt(ColorManager.secondaryText),
              ),
              InkWell(
                onTap: () {
                  di<MyStoreBloc>().store.refresh();
                  for (final section in sections) {
                    section.refresh?.call();
                  }
                },
                child: Image.asset(
                  WalletAssets.refreshIcon,
                  scale: 2,
                  color: AppRole.textSecondary,
                ),
              ),
            ],
          ),
        ),
        5.hBox,
        Expanded(
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: context.paddingSymmetric(vertical: 10).copyWith(start: WalletCardInsets.edge, end: WalletCardInsets.edge),
            children: [
              const WalletTopUpRows(),
              for (final section in sections)
                KeyedSubtree(
                  key: ValueKey('wallet_coin_section_${section.id}'),
                  child: Builder(builder: section.builder),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

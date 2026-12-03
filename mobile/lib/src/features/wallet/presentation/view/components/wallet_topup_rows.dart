import 'package:general/src/features/wallet/wallet_slots.dart';
import 'package:general/src/features/wallet/presentation/coin_icon.dart';
import 'package:general/src/core/index.dart';

/// One row per extra way to top up that a feature registered
/// (the `wallet.topup` place): "charge from an agency" and the like. The wallet
/// knows none of them by name; what a tap opens is the registering feature's
/// business. With nothing registered (or every row hidden by its own
/// condition) this draws nothing.
class WalletTopUpRows extends StatelessWidget {
  const WalletTopUpRows({super.key});

  @override
  Widget build(BuildContext context) {
    final rows = WalletTopUpMethod.registered()
        .where((m) => m.visible?.call(context) ?? true)
        .toList();
    if (rows.isEmpty) return const SizedBox.shrink();

    return Column(
      children: [
        for (final method in rows)
          Container(
            key: ValueKey('wallet_topup_${method.id}'),
            decoration: BoxDecoration(
              color: ColorManager.surfaceCardColor,
              borderRadius: 10.radius,
            ),
            margin: context.paddingSymmetric(vertical: 5),
            padding: context.paddingSymmetric(vertical: 8, horizontal: 18),
            child: GestureDetector(
              onTap: () => method.onTap(context),
              child: Row(
                children: [
                  CoinIcon(
                    width: 40.w,
                    height: 40.h,
                  ),
                  15.wBox,
                  TextWidget(
                    method.titleKey.tr(),
                    style: context.bodyMedium.bold
                        .colorExt(ColorManager.textPrimary),
                  ),
                  const Spacer(),
                  Icon(
                    Icons.keyboard_arrow_down_outlined,
                    color: ColorManager.textPrimary,
                  ),
                ],
              ),
            ),
          ),
      ],
    );
  }
}

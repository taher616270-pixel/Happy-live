import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/charge_agency_assets.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';

/// A coin count the way every charge-agency screen draws it: Latin digits, left to right, with the coin beside it.
/// Whole: for what the agent is about to send, the balance after it and a package he buys.
String chargeCoinText(int coins) => AppNum.full(coins);

/// For a balance or a record: whole below 100,000, then short and cut (never rounded up).
String chargeCoinShort(int coins) => AppNum.adaptive(coins, floor: true);

class ChargeCoinAmount extends StatelessWidget {
  const ChargeCoinAmount({super.key, required this.value, required this.style, this.coinSize = 24, this.signPrefix = ''});

  final int value;
  final TextStyle style;
  final double coinSize;
  final String signPrefix;

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: TextDirection.ltr,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          // a figure of 100 billion and past scales down to the width it has, one line, never a broken row
          Flexible(
            child: FittedBox(fit: BoxFit.scaleDown, alignment: AlignmentDirectional.centerStart, child: Text('$signPrefix${chargeCoinShort(value)}', style: style, maxLines: 1)),
          ),
          AppSpace.sm.wBox,
          Image.asset(ChargeAgencyAssets.coin, width: coinSize.w, height: coinSize.w),
        ],
      ),
    );
  }
}

/// The thin card of the sub-screens: the coin, "Available Balance" and the number at the end.
class ChargeBalanceStrip extends StatelessWidget {
  const ChargeBalanceStrip({super.key, required this.coins});

  final int coins;

  @override
  Widget build(BuildContext context) {
    return AppCard(
      padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.md.h),
      child: Row(
        children: [
          Image.asset(ChargeAgencyAssets.coin, width: 24.w, height: 24.w),
          AppSpace.sm.wBox,
          Expanded(
            child: TextWidget(
              ChargeAgencyStrings.availableBalance.tr(),
              style: context.bodyMedium.colorExt(AppRole.textSecondary),
            ),
          ),
          Directionality(
            textDirection: TextDirection.ltr,
            child: Text(chargeCoinShort(coins), style: context.titleMedium.w700.colorExt(AppRole.textPrimary)),
          ),
        ],
      ),
    );
  }
}

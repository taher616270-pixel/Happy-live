import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/charge_agency_strings.dart';
import 'package:general/src/features/payment_gateways/presentation/charge_agency/view/widgets/charge_agency_widgets.dart';

/// The amount card of the picked target: the field, the quick amounts, the held-to-balance line and the preview of what is left.
class ChargeAmountSection extends StatelessWidget {
  const ChargeAmountSection({super.key, required this.controller, required this.balance});

  final TextEditingController controller;
  final int? balance;

  static const _quick = [100, 500, 1000, 5000];

  @override
  Widget build(BuildContext context) {
    final amount = AppNum.toInt64OrNull(controller.text.trim());
    final held = balance;
    final over = held != null && amount != null && amount > held;
    return AppCard(
      padding: EdgeInsets.all(AppSpace.lg.w),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          TextWidget(ChargeAgencyStrings.amount.tr(), style: context.bodyLarge.w600.colorExt(AppRole.textPrimary)),
          AppSpace.sm.hBox,
          Directionality(
            textDirection: TextDirection.ltr,
            child: AppTextField.styled(
              ChargeAgencyStrings.amountYouWantToTransfer.tr(),
              controller: controller,
              keyboardType: TextInputType.number,
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              hintStyle: context.bodyMedium.colorExt(AppRole.textSecondary),
            ),
          ),
          AppSpace.sm.hBox,
          Wrap(
            spacing: AppSpace.sm.w,
            runSpacing: AppSpace.sm.h,
            children: [
              for (final q in _quick)
                GestureDetector(
                  key: ValueKey('charge_quick_$q'),
                  onTap: () => controller.text = '$q',
                  child: AppChip(label: chargeCoinText(q), tone: amount == q ? AppChipTone.accent : AppChipTone.neutral),
                ),
            ],
          ),
          if (over) ...[
            AppSpace.sm.hBox,
            TextWidget(ChargeAgencyStrings.amountExceedsBalance.tr(), style: context.bodySmall.colorExt(AppRole.dangerText)),
          ],
          if (held != null && amount != null && amount > 0 && !over) ...[
            AppSpace.md.hBox,
            const AppDivider(),
            AppSpace.sm.hBox,
            Row(
              children: [
                Expanded(child: TextWidget(ChargeAgencyStrings.balanceAfterTransfer.tr(), style: context.bodyMedium.colorExt(AppRole.textSecondary))),
                Directionality(
                  textDirection: TextDirection.ltr,
                  child: Text(chargeCoinText(held - amount), style: context.bodyLarge.w700.colorExt(AppRole.textPrimary)),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// Whether [text] is a whole coin count above zero (the shape the send accepts).
/// A whole number of coins up to 9e15 (the ceiling every coin figure has; the server refuses more): digits only, no leading zero.
bool chargeAmountValid(String text) {
  final trimmed = text.trim();
  if (!RegExp(r'^[1-9]\d{0,15}$').hasMatch(trimmed)) return false;
  final value = AppNum.toInt64OrNull(trimmed);
  return value != null && value <= chargeAmountCeiling;
}

const int chargeAmountCeiling = 9000000000000000;

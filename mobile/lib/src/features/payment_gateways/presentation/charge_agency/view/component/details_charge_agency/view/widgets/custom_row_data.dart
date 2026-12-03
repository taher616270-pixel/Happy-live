part of 'package:general/src/features/payment_gateways/presentation/charge_agency/view/component/details_charge_agency/view/details_charge_agency_screen.dart';

/// One operation of the agency (the home's last five and every history row): the other side's image and name, the time, and the amount at the end.
/// What the agency sent is a sale, so it is the ordinary ink with a minus (never the danger colour: red would say loss); what it received is the
/// success ink with a plus. A tap opens the operation's details.
class ChargeOperationRow extends StatelessWidget {
  const ChargeOperationRow({super.key, required this.model, required this.received});

  final DetailsChargeAgencyModel model;

  /// True when the agency received it (the other side is the sender).
  final bool received;

  @override
  Widget build(BuildContext context) {
    final other = received ? model.senderEntity : model.receiverEntity;
    final isAgency = other?.type == 'agency';
    final name = other?.name ?? '';
    final ink = received ? AppRole.successText : AppRole.textPrimary;
    final vip = isAgency ? null : Methods.safeHexColor(other?.colorNamed);
    return InkWell(
      onTap: () => _TransactionDetailsDialog.show(context, model, received),
      child: ConstrainedBox(
        constraints: BoxConstraints(minHeight: 64.h),
        child: Padding(
          padding: EdgeInsets.symmetric(horizontal: AppSpace.lg.w, vertical: AppSpace.sm.h),
          child: MergeSemantics(
            child: Row(
              children: [
                // an agency is a thing (a rounded square with the one corner ratio), a person is a circle
                UserImage(
                  shape: isAgency ? AvatarShape.entity : AvatarShape.person,
                  image: EndPoints.getImage(other?.img ?? ''),
                  displayName: name,
                  imageSize: 44.w,
                ),
                AppSpace.md.wBox,
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Flexible(
                            child: GradientNameText(
                              shimmer: isAgency ? false : (other?.colorNamed ?? '') != '',
                              width: ScreenUtil().screenWidth * 0.4,
                              text: name,
                              color: vip ?? AppRole.textPrimary,
                              mainAxisAlignment: MainAxisAlignment.start,
                              textAlign: TextAlign.start,
                              textStyle: context.bodyMedium.w600.colorExt(vip ?? AppRole.textPrimary),
                            ),
                          ),
                          if (isAgency) ...[
                            AppSpace.sm.wBox,
                            const AppChip(label: ChargeAgencyStrings.agencyLabel, translate: true),
                          ],
                        ],
                      ),
                      TextWidget(
                        formatTime(model.time ?? ''),
                        style: context.bodySmall.colorExt(AppRole.textSecondary),
                      ),
                    ],
                  ),
                ),
                AppSpace.md.wBox,
                ChargeCoinAmount(
                  value: model.value ?? 0,
                  coinSize: 16,
                  signPrefix: received ? '+' : '−',
                  style: context.bodyMedium.w700.colorExt(ink),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

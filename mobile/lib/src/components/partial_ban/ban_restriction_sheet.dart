import 'package:intl/intl.dart' as intl;

import 'package:general/src/components/partial_ban/partial_ban_strings.dart';
import 'package:general/src/core/index.dart';

/// The bottom sheet for a partial ban (HTTP 377, `ban.scope` restriction): one
/// feature is refused, the rest of the app keeps working. Shows the server's own
/// sentence (it follows the request language), the reason and the end date.
class BanRestrictionSheet extends StatelessWidget {
  const BanRestrictionSheet({super.key, required this.notice});

  final BanNotice notice;

  @override
  Widget build(BuildContext context) {
    final message = notice.message;
    final reason = notice.reason;
    final end = notice.expiresAt;
    final emphasis =
        context.bodyMedium.w600.colorExt(ColorManager.textPrimary);
    return Container(
      width: double.infinity,
      padding: context.paddingSymmetric(horizontal: 24, vertical: 24),
      decoration: BoxDecoration(
        color: ColorManager.scaffoldBg,
        borderRadius: BorderRadius.vertical(top: Radius.circular(20.r)),
      ),
      child: SafeArea(
        top: false,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextWidget(
              PartialBanStrings.featureRestrictedTitle.tr(),
              textAlign: TextAlign.center,
              style: context.bodyLarge.w600.colorExt(AppRole.dangerText),
            ),
            if (message != null) ...[
              10.hBox,
              TextWidget(
                message,
                textAlign: TextAlign.center,
                style: context.bodyMedium
                    .copyWith(color: ColorManager.secondaryText),
              ),
            ],
            if (reason != null) ...[
              14.hBox,
              TextWidget(
                '${StringManager.banReason.tr()}: $reason',
                textAlign: TextAlign.center,
                style: emphasis,
              ),
            ],
            if (notice.isPermanent) ...[
              8.hBox,
              TextWidget(
                StringManager.banPermanentNotice.tr(),
                textAlign: TextAlign.center,
                style: emphasis,
              ),
            ] else if (end != null) ...[
              8.hBox,
              TextWidget(
                StringManager.banEndsOnNotice
                    .tr(namedArgs: {'date': formatBanDate(context, end)}),
                textAlign: TextAlign.center,
                style: emphasis,
              ),
            ],
            24.hBox,
            AppButton(
              label: StringManager.ok.tr(),
              onPressed: () => Navigator.of(context).pop(),
            ),
          ],
        ),
      ),
    );
  }
}

/// Local date and time in the app language; falls back to digits when the
/// locale's date symbols are not loaded.
String formatBanDate(BuildContext context, DateTime date) {
  try {
    return intl.DateFormat.yMMMd(context.locale.toString())
        .add_jm()
        .format(date);
  } catch (_) {
    return intl.DateFormat('yyyy-MM-dd HH:mm').format(date);
  }
}

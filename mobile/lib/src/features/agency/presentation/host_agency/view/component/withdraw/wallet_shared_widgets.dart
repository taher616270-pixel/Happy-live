import 'package:general/src/features/agency/agency_strings.dart';
import 'package:general/src/core/index.dart';

/// Shared visual language for a dollar wallet's "Send" / "Withdraw" action
/// row. Reused as-is by the personal profits wallet ([DollarsView]) and the
/// agency wallet screen so the two wallets are indistinguishable except for
/// their data source (owner decision 2026-08-31: same page, same components).
class WalletActionButton extends StatelessWidget {
  final String icon;
  final String label;
  final bool filled;
  final VoidCallback onTap;

  const WalletActionButton({
    super.key,
    required this.icon,
    required this.label,
    required this.filled,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    // the main button is the accent with its own ink (owner 2026-11-04: a warm hue is for a coin or VIP mark, never a main button)
    final Color bg = filled ? AppRole.accent : ColorManager.surfaceCardColor;
    final Color fg = filled ? AppRole.onAccent : ColorManager.textPrimary;
    return InkWell(
      onTap: onTap,
      borderRadius: 14.radius,
      child: Container(
        padding: context.paddingSymmetric(vertical: 14),
        decoration: BoxDecoration(
          color: bg,
          borderRadius: 14.radius,
          border:
              filled ? null : Border.all(color: ColorManager.cardBorderColor),
        ),
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Image.asset(icon, height: 20.h, color: fg),
            8.wBox,
            TextWidget(
              label,
              style: context.bodyMedium.w600.size(15).colorExt(fg),
            ),
          ],
        ),
      ),
    );
  }
}

/// One row of a dollar ledger. [WalletLogEntity] (personal) and
/// [AgencyWalletLogEntity] (agency) share this exact shape — only the extra
/// "host" segment differs, so callers pass it (already formatted) inside
/// [subtitleParts] instead of this widget knowing about either entity.
/// Empty/`-` parts are dropped, so a row with nothing to say beyond its title
/// still renders cleanly with just the date.
class LedgerRow extends StatelessWidget {
  final String title;
  final double amount;
  final bool isCredit;
  final List<String> subtitleParts;
  final String? createdAt;

  const LedgerRow({
    super.key,
    required this.title,
    required this.amount,
    required this.isCredit,
    this.subtitleParts = const [],
    this.createdAt,
  });

  // a dollar amount through the app's one formatter: in full to the cent below 100K, short from it, never more than it is
  static String formatAmount(double amount) => AppNum.adaptive(amount, maxFractionDigits: 2, floor: true);

  @override
  Widget build(BuildContext context) {
    final Color amountColor = isCredit ? AppRole.success : AppRole.danger;
    final String sign = isCredit ? '+' : '-';
    final List<String> parts = [
      ...subtitleParts.where((p) => p.isNotEmpty && p != '-'),
      if (createdAt != null && createdAt!.isNotEmpty) createdAt!,
    ];

    return Container(
      padding: context.paddingSymmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        color: ColorManager.surfaceCardColor,
        borderRadius: 12.radius,
        border: Border.all(color: ColorManager.cardBorderColor, width: 1),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          Container(
            width: 34.h,
            height: 34.h,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: amountColor.withValues(alpha: 0.12),
              shape: BoxShape.circle,
            ),
            child: Icon(
              isCredit ? Icons.south_west_rounded : Icons.north_east_rounded,
              color: amountColor,
              size: 18.h,
            ),
          ),
          12.wBox,
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextWidget(
                  title,
                  isTranslate: false,
                  style: context.bodyMedium.w600
                      .size(14)
                      .colorExt(ColorManager.textPrimary),
                ),
                if (parts.isNotEmpty) ...[
                  6.hBox,
                  Row(
                    children: [
                      for (var i = 0; i < parts.length; i++) ...[
                        if (i > 0)
                          TextWidget(
                            ' · ',
                            isTranslate: false,
                            style: context.bodySmall
                                .colorExt(ColorManager.secondaryText),
                          ),
                        Flexible(
                          child: TextWidget(
                            parts[i],
                            isTranslate: false,
                            overflow: TextOverflow.ellipsis,
                            style: context.bodySmall
                                .colorExt(ColorManager.secondaryText),
                          ),
                        ),
                      ],
                    ],
                  ),
                ],
              ],
            ),
          ),
          10.wBox,
          TextWidget(
            '$sign${formatAmount(amount)}\$',
            isTranslate: false,
            style: context.bodyMedium.w700.size(15).colorExt(amountColor),
          ),
        ],
      ),
    );
  }
}

/// Shared list chrome for a paginated dollar ledger: empty/error/loading via
/// [AppAsyncView], pull-to-refresh, and an infinite-scroll spinner.
///
/// When [maxItems] is set this becomes a short, non-paginated preview (no
/// load-more spinner, no scroll-triggered fetch) — used for the "recent
/// activity" strip on the wallet home screens, so it never duplicates the
/// dedicated full-history screen fed by the same bloc.
class PaginatedListSection<T> extends StatelessWidget {
  final RequestState requestState;
  final List<T>? data;
  final bool isPaginating;
  final ScrollController? scrollController;
  final Future<void> Function() onRefresh;
  final VoidCallback onRetry;
  final Widget Function(T item) itemBuilder;
  final int? maxItems;
  final EdgeInsetsGeometry? padding;

  const PaginatedListSection({
    super.key,
    required this.requestState,
    required this.data,
    required this.isPaginating,
    required this.onRefresh,
    required this.onRetry,
    required this.itemBuilder,
    this.scrollController,
    this.maxItems,
    this.padding,
  });

  @override
  Widget build(BuildContext context) {
    final List<T> items = maxItems == null
        ? (data ?? const [])
        : (data ?? const []).take(maxItems!).toList();
    final bool showLoadMoreSpinner = isPaginating && maxItems == null;

    return AppAsyncView(
      reqState: requestState,
      title: AgencyStrings.noRecordsNowTitle.tr(),
      subTitle: AgencyStrings.noRecordsNowSubTitle.tr(),
      onTap: onRetry,
      child: RefreshIndicator(
        color: ColorManager.primary,
        backgroundColor: ColorManager.scaffoldBg,
        onRefresh: onRefresh,
        child: ListView.separated(
          controller: scrollController,
          padding:
              padding ?? context.paddingSymmetric(horizontal: 20, vertical: 5),
          physics: const AlwaysScrollableScrollPhysics(),
          itemCount: items.length + (showLoadMoreSpinner ? 1 : 0),
          separatorBuilder: (_, __) => 10.hBox,
          itemBuilder: (context, index) {
            if (index >= items.length) {
              return const AppLoading.inline();
            }
            return itemBuilder(items[index]);
          },
        ),
      ),
    );
  }
}

/// Opens a wallet bottom sheet ("Send" chooser, send-to-user / shipping-agent
/// search) on an opaque, themed surface ([ColorManager.sheetBg]) with a
/// rounded top and a drag handle. Never [ColorManager.scaffoldBg]: it turns
/// transparent while the panel paints the page, and the sheet then showed the
/// wallet page straight through its content (owner report, build 61).
Future<T?> showWalletSheet<T>({
  required BuildContext context,
  required WidgetBuilder builder,
}) {
  return showAppBottomSheet<T>(context, child: Builder(builder: builder));
}

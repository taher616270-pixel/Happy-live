import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_models.dart';
import 'package:general/src/features/payment_gateways/charge_agency_assets.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_format.dart';
import 'package:general/src/features/payment_gateways/presentation/agency_wallet/agency_wallet_strings.dart';

/// A list that loads: skeleton rows of the shape of the rows while it loads, the empty state, the error view with its retry, or the rows. The loader is the
/// screen's; this keeps the answer and asks again on the retry. Every screen of the agency wallet that shows a list is this.
class AsyncBody<T> extends StatefulWidget {
  const AsyncBody({super.key, required this.load, required this.builder, required this.isEmpty, required this.emptyTitle, this.skeletonHeight = 72});

  final Future<T> Function() load;
  final Widget Function(BuildContext context, T data, Future<void> Function() reload) builder;
  final bool Function(T data) isEmpty;
  final String emptyTitle;
  final double skeletonHeight;

  @override
  State<AsyncBody<T>> createState() => _AsyncBodyState<T>();
}

class _AsyncBodyState<T> extends State<AsyncBody<T>> {
  late Future<T> _future = widget.load();

  Future<void> _reload() async {
    setState(() {
      _future = widget.load();
    });
    try {
      await _future;
    } catch (e) {
      Methods.printLog('agency wallet: the list did not load ($e); the error view shows it');
    }
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<T>(
      future: _future,
      builder: (context, snap) {
        if (snap.connectionState != ConnectionState.done) {
          return ListView(
            padding: EdgeInsets.all(AppSpace.lg.w),
            physics: const NeverScrollableScrollPhysics(),
            children: [
              for (var i = 0; i < 4; i++) ...[AppSkeleton(height: widget.skeletonHeight, radius: AppRadius.md), SizedBox(height: AppSpace.md.h)],
            ],
          );
        }
        if (snap.hasError) {
          return AppErrorView(message: AgencyWalletStrings.loadFailed.tr(), onRetry: () => setState(() {
            _future = widget.load();
          }));
        }
        final T data = snap.data as T;
        if (widget.isEmpty(data)) {
          return AppEmptyState(title: widget.emptyTitle.tr());
        }
        return widget.builder(context, data, _reload);
      },
    );
  }
}

/// The sentence a failed call gives the agent: the message the server wrote (its own, translated) when there is one, else [fallback]. Never an exception text.
String failureText(Object error, String fallback) {
  if (error is DioException) {
    final data = error.response?.data;
    final message = data is Map ? data['message'] : null;
    if (message is String && message.trim().isNotEmpty) return message;
  }
  return fallback.tr();
}

/// The coin icon of the platform and a figure written with AppNum on ONE line (a number up to 9e15 scales down instead of breaking). Whole by default (what
/// the user agrees to); [short] is for a balance, a list or a record: whole below 100,000, then short and cut, never rounded up.
class CoinAmount extends StatelessWidget {
  const CoinAmount(this.coins, {super.key, this.size = 20, this.iconSize = 22, this.short = false});

  final Object? coins;
  final bool short;
  final double size;
  final double iconSize;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      textDirection: TextDirection.ltr,
      children: [
        PlaceWidget('wallet.coin_icon', args: {'size': iconSize.h, 'fallbackAsset': ChargeAgencyAssets.coin}),
        SizedBox(width: AppSpace.xs.w),
        Flexible(
          child: FittedBox(
            fit: BoxFit.scaleDown,
            alignment: AlignmentDirectional.centerStart,
            child: Text(short ? AppNum.adaptive(coins, floor: true) : AppNum.full(coins), textDirection: TextDirection.ltr, maxLines: 1, style: TextStyle(fontSize: size.sp, fontWeight: FontWeight.w800, color: AppRole.textPrimary)),
          ),
        ),
      ],
    );
  }
}

/// The price of a package: with a discount the original price struck, the price after it, and the badge; without one the price alone. All three are the
/// server's text: nothing is worked out here.
class PriceLine extends StatelessWidget {
  const PriceLine({super.key, required this.usd, required this.usdDue, this.discountPercent, this.size = 18, this.short = false});

  final bool short;
  final String usd;
  final String usdDue;
  final String? discountPercent;
  final double size;

  bool get _discounted => discountPercent != null && discountPercent!.isNotEmpty && (double.tryParse(discountPercent!) ?? 0) != 0;

  static String percentLabel(String percent) {
    final p = double.tryParse(percent);
    return p == null ? percent : (p == p.roundToDouble() ? p.round().toString() : percent);
  }

  @override
  Widget build(BuildContext context) {
    final money = short ? moneyFigure : moneyText;
    final due = Text(money(usdDue),textDirection: TextDirection.ltr, maxLines: 1, style: TextStyle(fontSize: size.sp, fontWeight: FontWeight.w800, color: AppRole.textPrimary));
    if (!_discounted) return FittedBox(fit: BoxFit.scaleDown, alignment: AlignmentDirectional.centerEnd, child: due);
    return FittedBox(
      fit: BoxFit.scaleDown,
      alignment: AlignmentDirectional.centerEnd,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        textDirection: TextDirection.ltr,
        children: [
          Text(money(usd),textDirection: TextDirection.ltr, maxLines: 1, style: TextStyle(fontSize: (size - 4).sp, color: AppRole.textSecondary, decoration: TextDecoration.lineThrough)),
          SizedBox(width: AppSpace.sm.w),
          due,
          SizedBox(width: AppSpace.sm.w),
          AppMiniLabel(label: AgencyWalletStrings.discountBadge.tr(namedArgs: {'percent': percentLabel(discountPercent!)}), tone: AppMiniLabelTone.accentSolid, textDirection: TextDirection.ltr),
        ],
      ),
    );
  }
}

/// The state of a request as a chip of the kit.
class RequestStatusChip extends StatelessWidget {
  const RequestStatusChip(this.status, {super.key});

  final RequestStatus status;

  @override
  Widget build(BuildContext context) {
    final (String label, AppMiniLabelTone tone) = switch (status) {
      RequestStatus.approved => (AgencyWalletStrings.requestStatusApproved, AppMiniLabelTone.success),
      RequestStatus.rejected => (AgencyWalletStrings.requestStatusRejected, AppMiniLabelTone.danger),
      RequestStatus.pending => (AgencyWalletStrings.requestStatusPending, AppMiniLabelTone.warning),
    };
    return AppMiniLabel(label: label.tr(), tone: tone);
  }
}

import 'package:general/src/features/wallet/wallet_routes.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/wallet/wallet_end_points.dart';
import 'package:general/src/components/spend_price/price_parse.dart';
import 'package:general/src/features/wallet/spend/spend_confirm_dialog.dart';
import 'package:general/src/features/wallet/wallet_strings.dart';

/// What the server charges and what the user holds, either of which can be null: a read that failed is "unknown", never zero.
class SpendQuote {
  final int? balance;
  final int? price;

  const SpendQuote({this.balance, this.price});
}

/// The user confirmed a spend. [price] is what the dialog showed (null when the app could not know it in advance).
class SpendApproval {
  final int? price;

  const SpendApproval(this.price);
}

/// Reads a [SpendQuote]. [priceConfigKey] names the `configs` row the server
/// charges from (e.g. `family_price`); null when the caller already holds the
/// price from a catalog.
typedef SpendQuoteLoader = Future<SpendQuote> Function({String? priceConfigKey});

/// The wallet's side of the spend gate (`SpendGate`): it answers the `spend.*` places.
///
/// Before the request: [confirm] shows the price, the live balance and what is
/// left after, and only a Confirm lets the caller go on. When the balance does
/// not cover the price the same dialog shows how much is missing and a
/// Recharge button instead of Confirm - the request is never sent.
///
/// After a refused request: [reportFailure] re-reads the balance. If it no
/// longer covers the price (something else spent it between the confirm and
/// the charge) the user gets the same shortfall dialog; any other refusal is
/// shown as the server worded it. This deliberately does not match the
/// server's message text or rely on HTTP 407 alone: the message is translated
/// server-side and 407 also carries unrelated refusals ("Not available now").
///
/// The server stays the only thing that decides - every debit is a
/// conditional UPDATE there. Nothing here is trusted in its place.
abstract final class SpendGuard {
  /// Replaced in tests. The default reads `config/keys-values`, which returns
  /// the caller's live `user_coins` with `enable-special` and any requested
  /// config price in the same round trip.
  static SpendQuoteLoader quoteLoader = _loadQuote;

  /// Null when the user cancelled or went to recharge - the caller must not
  /// send the request.
  static Future<SpendApproval?> confirm(
    BuildContext context, {
    String? title,
    int? price,
    String? priceConfigKey,
    int? fallbackPrice,
    String? itemName,
    Widget? preview,
    String? note,
  }) async {
    int? shownPrice = price;
    final result = await AppDialog.open<bool>(
      context: context,
      builder: (_) => SpendConfirmDialog(
        title: title,
        price: price,
        itemName: itemName,
        preview: preview,
        note: note,
        loadQuote: () async {
          final quote = await quoteLoader(priceConfigKey: priceConfigKey);
          // A config price that could not be read falls back to the copy the
          // caller already holds (e.g. my-data.family_price) before "unknown".
          shownPrice ??= quote.price ?? fallbackPrice;
          return SpendQuote(balance: quote.balance, price: shownPrice);
        },
        onRecharge: _openRecharge,
      ),
    );
    return result == true ? SpendApproval(shownPrice) : null;
  }

  /// The client-side check already knows the balance does not cover [price]
  /// (a gift sheet pricing a send against the balance it shows): the same
  /// shortfall view, from those numbers, with no round trip.
  static Future<void> showShortfall(
    BuildContext context, {
    required int price,
    required int balance,
  }) {
    return AppDialog.open<bool>(
      context: context,
      builder: (_) => SpendConfirmDialog(
        title: WalletStrings.spendNotEnoughCoins.tr(),
        price: price,
        loadQuote: () async => SpendQuote(balance: balance),
        onRecharge: _openRecharge,
      ),
    );
  }

  /// A spend the user confirmed came back refused. [price] is what was
  /// confirmed (null when the app could not know it in advance).
  static Future<void> reportFailure({
    required int? price,
    required String message,
    BuildContext? context,
  }) async {
    final quote = await quoteLoader();
    final ctx = (context != null && context.mounted)
        ? context
        : SafeNavigator.context;
    if (ctx == null || !ctx.mounted) return;

    final balance = quote.balance;
    final short = balance != null && price != null && balance < price;
    if (!short) {
      AppToast.error(
        ctx,
        // Some refusals arrive with no message at all (a paid create, a gift
        // refused mid-request); never show an empty red toast.
        message.trim().isEmpty
            ? FailureMessage.unexpectedErrorOccurred.tr()
            : message,
      );
      return;
    }
    await AppDialog.open<bool>(
      context: ctx,
      builder: (_) => SpendConfirmDialog(
        title: WalletStrings.spendNotEnoughCoins.tr(),
        price: price,
        loadQuote: () async => quote,
        onRecharge: _openRecharge,
      ),
    );
  }

  static void _openRecharge(BuildContext dialogContext) {
    final navigator = Navigator.of(dialogContext);
    navigator.pop(false);
    navigator.pushNamed(WalletRoutes.coinsPage);
  }

  /// What the `config/keys-values` answer says: the live `user_coins` and the price under [priceConfigKey] (any shape the server sends a big figure in).
  @visibleForTesting
  static SpendQuote quoteOf(Object? data, String? priceConfigKey) {
    if (data is! Map) return const SpendQuote();
    return SpendQuote(
      balance: AppNum.toInt64OrNull(data['user_coins']),
      price: priceConfigKey == null ? null : parsePrice(data[priceConfigKey]),
    );
  }

  static Future<SpendQuote> _loadQuote({String? priceConfigKey}) async {
    try {
      final response = await DioFactory().post(
        WalletEndPoints.getConfigKey,
        data: {
          'keys': [if (priceConfigKey != null) priceConfigKey],
          'enable-special': 1,
        },
      );
      return quoteOf(response.data is Map ? response.data['data'] : null, priceConfigKey);
    } catch (_) {
      return const SpendQuote();
    }
  }
}

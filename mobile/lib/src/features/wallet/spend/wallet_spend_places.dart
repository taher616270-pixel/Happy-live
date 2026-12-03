import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/wallet/spend/spend_guard.dart';
import 'package:general/src/core/utils/app_num.dart';

/// The wallet answers the spend gate (the features ask these places): confirm, shortfall, failure and quote.
const spendConfirmPlace = 'wallet.confirm_spend';
const spendShortfallPlace = 'wallet.spend_shortfall';
const spendFailurePlace = 'wallet.spend_failure';
const spendQuotePlace = 'wallet.spend_quote';

PlaceEntry _entry(Future<Map<String, Object?>> Function(Map<String, Object?>) call) =>
    PlaceEntry(id: 'wallet', feature: 'wallet', data: {'call': call});

void registerSpendPlaces() {
  Places.register(
    spendConfirmPlace,
    _entry((a) async {
      final approval = await SpendGuard.confirm(
        a['context'] as BuildContext,
        title: a['title'] as String?,
        price: AppNum.toInt64OrNull(a['price']),
        priceConfigKey: a['priceConfigKey'] as String?,
        fallbackPrice: AppNum.toInt64OrNull(a['fallbackPrice']),
        itemName: a['itemName'] as String?,
        preview: a['preview'] as Widget?,
        note: a['note'] as String?,
      );
      return {'approved': approval != null, 'price': approval?.price};
    }),
  );
  Places.register(
    spendShortfallPlace,
    _entry((a) async {
      await SpendGuard.showShortfall(
        a['context'] as BuildContext,
        price: AppNum.toInt64(a['price']),
        balance: AppNum.toInt64(a['balance']),
      );
      return const {};
    }),
  );
  Places.register(
    spendFailurePlace,
    _entry((a) async {
      await SpendGuard.reportFailure(
        price: AppNum.toInt64OrNull(a['price']),
        message: a['message'] as String? ?? '',
        context: a['context'] as BuildContext?,
      );
      return const {};
    }),
  );
  Places.register(
    spendQuotePlace,
    _entry((a) async {
      final q = await SpendGuard.quoteLoader(priceConfigKey: a['priceConfigKey'] as String?);
      return {'balance': q.balance, 'price': q.price};
    }),
  );
}

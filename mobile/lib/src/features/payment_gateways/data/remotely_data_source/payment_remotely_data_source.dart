import 'package:general/src/components/idempotency_key/idempotency_key.dart';
import 'package:general/src/features/payment_gateways/payment_gateways_end_points.dart';
import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/data/model/coins_model.dart';
import 'package:general/src/features/payment_gateways/gateway_handlers.dart';

abstract class BasePaymentRemotelyDataSource {
  Future<BaseResponse<List<PaymentGatewayModel>>> getCoins(String? type);

  Future<BaseResponse<String>> buyCoins({
    required String productId,
    required String method,
    required String idempotencyKey,
  });

  Future<BaseResponse<String>> redirectPaymentLink(String link);
}

class PaymentRemotelyDataSource extends BasePaymentRemotelyDataSource {
  final DioFactory dioFactory;

  PaymentRemotelyDataSource({required this.dioFactory});

  @override
  Future<BaseResponse<List<PaymentGatewayModel>>> getCoins(String? type) async {
    final response = await dioFactory.get(
      PaymentGatewaysEndPoints.getCoins,
      queryParameters: {if (type != null) 'type': type},
    );

    List<PaymentGatewayModel> data = (response.data['data'] as List<dynamic>)
        .map((element) => PaymentGatewayModel.fromJson(element))
        .toList();

    // each gateway's add-on gets its own row to prepare itself (the store products of Google Play, the retry of purchases the server
    // never confirmed); one that fails is its own business and never fails the list
    for (final handler in paymentGatewayHandlers.visible()) {
      final row = data.firstWhere(
        (item) => item.title == handler.id,
        orElse: () => const PaymentGatewayModel(),
      );
      unawaited(handler.prepare(row).catchError((Object error) {
        Methods.printLog('⚠️ Ignored payment gateway prepare error (${handler.id}): $error');
      }));
    }

    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => PaymentGatewayModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<String>> buyCoins({
    required String productId,
    required String method,
    required String idempotencyKey,
  }) async {
    // a#91 (Maryam's review): coins/buyCoins has no EnsureIdempotentCharge
    // middleware yet, so this doesn't regress an existing guard today — kept
    // consistent with the other purchase routes anyway, ready for whenever
    // the middleware is attached. Key is minted once per tap by
    // BuyCoinsParam — forwarded as-is.
    final response = await dioFactory.post(
      PaymentGatewaysEndPoints.buyCoins,
      data: {
        // "pay_method": method,
        "coin_id": productId,
      },
      headers: {IdempotencyKey.header: idempotencyKey},
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => json ?? "",
    );
  }

  @override
  Future<BaseResponse<String>> redirectPaymentLink(String link) async {
    final response = await dioFactory.get(
      link,
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => json ?? "",
    );
  }
}

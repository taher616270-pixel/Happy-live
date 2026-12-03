import 'package:general/src/components/idempotency_key/idempotency_key.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_api.dart';
import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_models.dart';
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/features/payment_gateways/charge_agency_end_points.dart';
import 'dart:io';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/data/model/agency_payment_method_model.dart';
import 'package:general/src/features/payment_gateways/data/model/charge_agency_info_model.dart';
import 'package:general/src/features/payment_gateways/data/model/details_charge_agency_model.dart';
import 'package:general/src/features/payment_gateways/data/model/shipping_agents_full_data.dart';
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/components/agency_kit/charge_to_param.dart';

abstract class BaseChargeAgencyRemoteDataSource {
  /// The agent own payment methods (a free name and a picture): the server takes the agency from the signed-in user, never from here.
  Future<List<AgencyPaymentMethodModel>> fetchAgencyPaymentMethods();

  Future<void> addAgencyPaymentMethod({required String name, required File image});

  Future<void> editAgencyPaymentMethod({required int id, String? name, File? image});

  Future<void> removeAgencyPaymentMethod(int id);

  Future<void> reorderAgencyPaymentMethods(List<int> ids);

  Future<String> chargeCoinForUsers(ChargeToParam params);

  Future<BaseResponse<List<DetailsChargeAgencyModel>>>
      fetchChargeAgenciesDetails(FetchChargeAgencyDetailsParam params);

  Future<BaseResponse<ChargeAgencyInfoModel>> fetchChargeAgencyInfo(int? id);

  Future<BaseResponse<ChargeAgencyInfoModel>> updateChargeAgency(
      UpdateChargeAgencyParam params);

  Future<BaseResponse<List<ShippingAgentsFullDataModel>>>
      fetchShippingAgentsFullDataModel(
          FetchShippingAgentsFullDataModelParam? params);

}

/// The calls of the charging agency: its own payment methods, the records, and the wallet (top-up by an approved transfer, withdraw, the typed ID, the figures, the
/// movements; the agency is the signed-in account's and an amount is never worked out here).
class ChargeAgencyRemotelyDataSource extends BaseChargeAgencyRemoteDataSource implements AgencyWalletGateway, ReceiptUploader {
  final DioFactory _dio;

  ChargeAgencyRemotelyDataSource(this._dio);

  static String _fileName(File file) => file.path.split(RegExp(r'[\\/]')).last;

  @override
  Future<List<AgencyPaymentMethodModel>> fetchAgencyPaymentMethods() async {
    final response = await _dio.get(ChargeAgencyEndPoints.agencyPaymentMethods);
    return AgencyPaymentMethodModel.listFrom(response.data['data']);
  }

  @override
  Future<void> addAgencyPaymentMethod({required String name, required File image}) async {
    await _dio.post(
      ChargeAgencyEndPoints.agencyPaymentMethods,
      data: FormData.fromMap({'name': name, 'image': await MultipartFile.fromFile(image.path, filename: _fileName(image))}),
    );
  }

  @override
  Future<void> editAgencyPaymentMethod({required int id, String? name, File? image}) async {
    await _dio.post(
      ChargeAgencyEndPoints.agencyPaymentMethod(id),
      data: FormData.fromMap({
        if (name != null) 'name': name,
        if (image != null) 'image': await MultipartFile.fromFile(image.path, filename: _fileName(image)),
      }),
    );
  }

  @override
  Future<void> removeAgencyPaymentMethod(int id) async {
    await _dio.delete(ChargeAgencyEndPoints.agencyPaymentMethod(id));
  }

  @override
  Future<void> reorderAgencyPaymentMethods(List<int> ids) async {
    await _dio.post(ChargeAgencyEndPoints.agencyPaymentMethodsReorder, data: {'ids': ids});
  }

  @override
  Future<String> chargeCoinForUsers(ChargeToParam params) async {
    final response = await _dio.post(
      ChargeAgencyEndPoints.chargeCoinForUser,
      data: {
        'id': params.userId,
        "amount": params.amount,
        "type": params.userType
      },
      headers: {IdempotencyKey.header: params.idempotencyKey},
    );
    return response.data["message"];
  }

  @override
  Future<BaseResponse<List<DetailsChargeAgencyModel>>>
      fetchChargeAgenciesDetails(FetchChargeAgencyDetailsParam params) async {
    final response = await _dio.get(
      ChargeAgencyEndPoints.getChargeAgencyDetails(params.type, params.page),
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => DetailsChargeAgencyModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<ChargeAgencyInfoModel>> fetchChargeAgencyInfo(
      int? id) async {
    final response = await _dio.get(
      ChargeAgencyEndPoints.getChargeAgency(id),
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => ChargeAgencyInfoModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<ChargeAgencyInfoModel>> updateChargeAgency(
      UpdateChargeAgencyParam params) async {
    FormData formData;

    if (params.image == null) {
      formData = FormData.fromMap({
        if (params.name != null) "name": params.name,
        if (params.appOwnerId != null)
          "app_owner_id": params.appOwnerId.toString(),
        if (params.phone != null) "phone": params.phone,
        if (params.agencyId != null) "agency_id": params.agencyId,
      });
    } else {
      File file = params.image!;
      String fileName = file.path.split('/').last;

      formData = FormData.fromMap({
        "image": await MultipartFile.fromFile(file.path, filename: fileName),
        if (params.name != null) "name": params.name,
        if (params.appOwnerId != null)
          "app_owner_id": params.appOwnerId.toString(),
        if (params.phone != null) "phone": params.phone,
        if (params.agencyId != null) "agency_id": params.agencyId,
      });
    }

    final response = await _dio.post(
      ChargeAgencyEndPoints.updateChargeAgency,
      data: formData,
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => ChargeAgencyInfoModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<List<ShippingAgentsFullDataModel>>>
      fetchShippingAgentsFullDataModel(
          FetchShippingAgentsFullDataModelParam? params) async {
    Map<String, dynamic> body = {
      'page': params?.page ?? 1,
    };
    final response = await _dio.post(
      ChargeAgencyEndPoints.getShippingAgentsFullData,
      data: body,
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => ShippingAgentsFullDataModel.fromJson(element))
          .toList(),
    );
  }

  static const String _base = ChargeAgencyEndPoints.agencyWallet;

  dynamic _data(Response<dynamic> r) => r.data is Map ? (r.data as Map)['data'] : null;

  @override
  Future<List<TopupMethod>> topupMethods() async => TopupMethod.listFrom(_data(await _dio.get('$_base/topup/methods')));

  @override
  Future<List<TopupProduct>> topupProducts(int methodId) async => TopupProduct.listFrom(_data(await _dio.get('$_base/topup/methods/$methodId/products')));

  /// The key comes from the screen: a retry of this very request carries the same one.
  @override
  Future<TopupRequest> sendTopup({required int coinId, required String receipt, required String idempotencyKey}) async {
    final r = await _dio.post(
      '$_base/topup/requests',
      data: {'coin_id': coinId, 'receipt': receipt},
      headers: {IdempotencyKey.header: idempotencyKey},
    );
    return TopupRequest.fromJson(Map<String, dynamic>.from(_data(r) as Map));
  }

  @override
  Future<List<TopupRequest>> topupRequests() async => TopupRequest.listFrom(_data(await _dio.get('$_base/topup/requests')));

  @override
  Future<WithdrawOverview> withdrawOverview() async => WithdrawOverview.fromJson(Map<String, dynamic>.from(_data(await _dio.get('$_base/withdraw/overview')) as Map));

  @override
  Future<List<WithdrawMethod>> withdrawMethods() async => WithdrawMethod.listFrom(_data(await _dio.get('$_base/withdraw/methods')));

  @override
  Future<WithdrawQuote> quote({required String coins, required int methodId}) async {
    final r = await _dio.post('$_base/withdraw/quote', data: {'coins': coins, 'method_id': methodId});
    return WithdrawQuote.fromJson(Map<String, dynamic>.from(_data(r) as Map));
  }

  /// [expectedNet] is the net the agent confirmed: the server refuses (409) when the price moved since.
  @override
  Future<WithdrawRequest> sendWithdraw({required String coins, required int methodId, required Map<int, String> fields, required String expectedNet, required String idempotencyKey}) async {
    final r = await _dio.post(
      '$_base/withdraw/requests',
      data: {'coins': coins, 'method_id': methodId, 'fields': {for (final e in fields.entries) '${e.key}': e.value}, 'expected_net': expectedNet},
      headers: {IdempotencyKey.header: idempotencyKey},
    );
    return WithdrawRequest.fromJson(Map<String, dynamic>.from(_data(r) as Map));
  }

  @override
  Future<List<WithdrawRequest>> withdrawRequests() async => WithdrawRequest.listFrom(_data(await _dio.get('$_base/withdraw/requests')));

  /// What the typed ID is. An empty list = nothing found (the server answers 404 for every miss, whatever the reason).
  @override
  Future<List<ResolveMatch>> resolve(String typed) async {
    try {
      return ResolveMatch.listFrom(_data(await _dio.get('$_base/resolve', queryParameters: {'q': typed})));
    } on DioException catch (e) {
      if (e.response?.statusCode == 404) return const [];
      rethrow;
    }
  }

  @override
  Future<AgencyStats> stats(StatsPeriod period) async =>
      AgencyStats.fromJson(Map<String, dynamic>.from(_data(await _dio.get('$_base/stats', queryParameters: {'period': period.name})) as Map));

  @override
  Future<ActivityPage> activity({String type = 'all', String status = 'all', String? cursor}) async => ActivityPage.fromJson(Map<String, dynamic>.from(_data(await _dio.get(
        '$_base/activity',
        queryParameters: {'type': type, 'status': status, if (cursor != null) 'cursor': cursor},
      )) as Map));

  @override
  Future<void> transferCoins({required ResolveKind kind, required String ref, required String amount, required String idempotencyKey}) async {
    await _dio.post(
      '$_base/charge-agency',
      data: {'type': kind == ResolveKind.agency ? 'agency' : 'user', 'id': ref, 'amount': amount},
      headers: {IdempotencyKey.header: idempotencyKey},
    );
  }

  /// The signed upload of the platform: ask for the link (folder agency-topup), PUT the bytes to it, answer the object name. The server judges the picture again.
  @override
  Future<String> upload({required List<int> bytes, required String fileName, required String mime, void Function(double progress)? onProgress}) async {
    final link = await _dio.post('${EndPoints.baseURL}/generate-upload-link', data: {'name': fileName, 'type': mime, 'size': bytes.length, 'folder': 'agency-topup'});
    final url = link.data is Map ? (link.data as Map)['upload_url'] : null;
    final name = link.data is Map ? (link.data as Map)['name'] : null;
    if (url is! String || url.isEmpty || name is! String || name.isEmpty) throw Exception('upload link missing');
    await _dio.put(
      url,
      data: Stream.fromIterable([bytes]),
      options: Options(headers: {'Content-Type': mime, 'Content-Length': bytes.length.toString()}, method: 'PUT'),
      onSendProgress: (sent, total) => onProgress?.call(total <= 0 ? 0 : sent / total),
    );
    return name;
  }
}

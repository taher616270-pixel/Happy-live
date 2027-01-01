import 'package:general/src/features/vip/vip_idempotency_key.dart';
import 'package:general/src/features/vip/vip_parameters.dart';
import 'package:general/src/features/vip/vip_end_points.dart';
import 'package:general/src/features/vip/vip.dart';

import '../models/vip_bag_item_model.dart';

abstract class BaseVipRemotelyDataSource {
  Future<BaseResponse<List<VipCatalogModel>>> getVipCenter();
  Future<BaseResponse<List<VipBagItemModel>>> getBoughtVip();
  Future<BaseResponse<List<VipThemeSetting>>> getVipThemeSettings();
  Future<String> sendVip(BuyVipParameter buyVipParameter);
  Future<String> buyVip(BuyVipParameter buyVipParameter);
  Future<String> useVip(BuyVipParameter buyVipParameter);
}

class VipRemotelyDataSource extends BaseVipRemotelyDataSource {
  final DioFactory? dioFactory;

  VipRemotelyDataSource({this.dioFactory});

  @override
  Future<BaseResponse<List<VipCatalogModel>>> getVipCenter() async {
    final response = await dioFactory?.get(
      VipEndPoints.vipList,
    );
    return BaseResponse.fromJson(
      response?.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => VipCatalogModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<String> buyVip(BuyVipParameter buyVipParameter) async {
    final body = {
      'type': '0',
      'vip_id': buyVipParameter.vipId,
    };
    // a#91 (Maryam's 2nd review): the key is generated ONCE per tap, at the
    // Event layer (BuyVipEvent) — never here. The UI disables the buy
    // button while a request is in flight (the store screen), so a
    // rapid double-tap physically cannot fire a second request; this data
    // source only ever forwards the key it was given.
    final response = await dioFactory?.post(
      VipEndPoints.buyVip,
      data: body,
      headers: {VipIdempotencyKey.header: buyVipParameter.idempotencyKey},
    );
    return response?.data['message'];
  }

  @override
  Future<String> useVip(BuyVipParameter buyVipParameter) async {
    final body = {
      'type': buyVipParameter.type,
      'vip_id': buyVipParameter.vipId,
    };
    final response = await dioFactory?.post(VipEndPoints.vipUse, data: body);
    return response?.data['data'].toString()??'';
  }

@override
  Future<String> sendVip(BuyVipParameter buyVipParameter) async {
    final body = {
      'to_user_id': buyVipParameter.toUserId,
      'vip_id': buyVipParameter.vipId,
    };
    // a#91 — see buyVip() above for the reasoning.
    final response = await dioFactory?.post(
      VipEndPoints.sendVip,
      data: body,
      headers: {VipIdempotencyKey.header: buyVipParameter.idempotencyKey},
    );
    return response?.data['message'].toString()??'';
  }

  @override
  Future<BaseResponse<List<VipBagItemModel>>> getBoughtVip() async {

    final response = await dioFactory?.get(VipEndPoints.getUserVip);
    return BaseResponse.fromJson(
      response?.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => VipBagItemModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<List<VipThemeSetting>>> getVipThemeSettings() async {
    final response = await dioFactory?.get(VipEndPoints.vipThemeSettings);
    return BaseResponse.fromJson(
      response?.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => VipThemeSetting.fromJson(element))
          .toList(),
    );
  }
}

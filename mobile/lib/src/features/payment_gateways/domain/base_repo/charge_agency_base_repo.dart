import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/data/model/charge_agency_info_model.dart';
import 'package:general/src/features/payment_gateways/data/model/details_charge_agency_model.dart';
import 'package:general/src/features/payment_gateways/data/model/shipping_agents_full_data.dart';
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/components/agency_kit/charge_to_param.dart';

/// The shipping-agency side of the wallet top-up (who sells coins, their payment methods, withdrawal and charge requests).
abstract class ChargeAgencyBaseRepository {
  ResultFuture<String> chargeCoinForUsers(ChargeToParam param);

  ResultFuture<BaseResponse<List<DetailsChargeAgencyModel>>> fetchChargeAgencyDetails(
      FetchChargeAgencyDetailsParam param);

  ResultFuture<BaseResponse<ChargeAgencyInfoModel>> fetchChargeAgency(int? id);

  ResultFuture<BaseResponse<ChargeAgencyInfoModel>> updateChargeAgency(
      UpdateChargeAgencyParam param);

  ResultFuture<BaseResponse<List<ShippingAgentsFullDataModel>>> fetchShippingAgentsFullDataModel(
      FetchShippingAgentsFullDataModelParam? param);

}

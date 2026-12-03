import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/payment_gateways/data/model/charge_agency_info_model.dart';
import 'package:general/src/features/payment_gateways/data/model/details_charge_agency_model.dart';
import 'package:general/src/features/payment_gateways/data/model/shipping_agents_full_data.dart';
import 'package:general/src/features/payment_gateways/data/remotely_data_source/charge_agency_remote_data_source.dart';
import 'package:general/src/features/payment_gateways/domain/base_repo/charge_agency_base_repo.dart';
import 'package:general/src/features/payment_gateways/charge_agency_params.dart';
import 'package:general/src/components/agency_kit/charge_to_param.dart';

class ChargeAgencyRepositoryImp extends ChargeAgencyBaseRepository {
  final BaseChargeAgencyRemoteDataSource baseAgencyRemotelyDataSource;

  ChargeAgencyRepositoryImp({required this.baseAgencyRemotelyDataSource});

  @override
  ResultFuture<String> chargeCoinForUsers(ChargeToParam param) {
    return execute<String>(
        () => baseAgencyRemotelyDataSource.chargeCoinForUsers(param));
  }

  @override
  ResultFuture<BaseResponse<List<DetailsChargeAgencyModel>>>
      fetchChargeAgencyDetails(FetchChargeAgencyDetailsParam param) {
    return execute<BaseResponse<List<DetailsChargeAgencyModel>>>(
        () => baseAgencyRemotelyDataSource.fetchChargeAgenciesDetails(param));
  }

  @override
  ResultFuture<BaseResponse<ChargeAgencyInfoModel>> fetchChargeAgency(int? id) {
    return execute<BaseResponse<ChargeAgencyInfoModel>>(
        () => baseAgencyRemotelyDataSource.fetchChargeAgencyInfo(id));
  }

  @override
  ResultFuture<BaseResponse<ChargeAgencyInfoModel>> updateChargeAgency(
      UpdateChargeAgencyParam param) {
    return execute<BaseResponse<ChargeAgencyInfoModel>>(
        () => baseAgencyRemotelyDataSource.updateChargeAgency(param));
  }

  @override
  ResultFuture<BaseResponse<List<ShippingAgentsFullDataModel>>>
      fetchShippingAgentsFullDataModel(
          FetchShippingAgentsFullDataModelParam? param) {
    return execute<BaseResponse<List<ShippingAgentsFullDataModel>>>(() =>
        baseAgencyRemotelyDataSource.fetchShippingAgentsFullDataModel(param));
  }

}

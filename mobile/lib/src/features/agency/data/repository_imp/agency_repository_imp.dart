import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/features/agency/data/model/charge_rates_model.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/data/model/agency_ranking_model.dart';
import 'package:general/src/features/agency/data/model/agency_badge_model.dart';
import 'package:general/src/features/agency/data/model/agency_more_info_model.dart';
import 'package:general/src/features/agency/data/model/agency_wallet_log_model.dart';
import 'package:general/src/features/agency/data/model/form_model.dart';
import 'package:general/src/features/agency/data/model/agency_target_model.dart';
import 'package:general/src/features/agency/data/model/wallet_log_model.dart';
import 'package:general/src/features/agency/data/model/information_agency_model.dart';
import 'package:general/src/features/agency/data/model/old_agency_model.dart';
import 'package:general/src/features/agency/data/model/search_user_agency_model.dart';

import '../../../../core/index.dart';
import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/components/agency_kit/charge_to_param.dart';
import 'package:general/src/components/ranking_kit/top_parameter.dart';
import 'package:general/src/features/agency/agency_parameters.dart';

class AgencyRepositoryImp extends AgencyBaseRepository {
  final BaseAgencyRemoteDataSource baseAgencyRemotelyDataSource;

  AgencyRepositoryImp({required this.baseAgencyRemotelyDataSource});

  @override
  ResultFuture<BaseResponse<List<AgencyRankingModel>>> fetchAgencyRanking(
      {required TopParameter params}) {
    return execute<BaseResponse<List<AgencyRankingModel>>>(
        () => baseAgencyRemotelyDataSource.fetchAgencyRanking(params: params));
  }

  @override
  ResultFuture<List<AgencyBadgeModel>> getAgencyBadges() {
    return execute<List<AgencyBadgeModel>>(
        () => baseAgencyRemotelyDataSource.getAgencyBadges());
  }

  @override
  ResultFuture<BaseResponse<AgencyHostReportModel>> agencyHostReport(
      AgencyHistoryParam agencyHistoryParam) {
    return execute<BaseResponse<AgencyHostReportModel>>(() =>
        baseAgencyRemotelyDataSource.fetchAgencyHostReport(agencyHistoryParam));
  }

  @override
  ResultFuture<BaseResponse<List<AgencyTargetModel>>> allTargets() {
    return execute<BaseResponse<List<AgencyTargetModel>>>(
        () => baseAgencyRemotelyDataSource.fetchAllTargets());
  }

  @override
  ResultFuture<BaseResponse<List<WalletLogModel>>> walletLog(
      PageParam param) {
    return execute<BaseResponse<List<WalletLogModel>>>(
        () => baseAgencyRemotelyDataSource.fetchWalletLog(param));
  }

  @override
  ResultFuture<BaseResponse<List<AgencyWalletLogModel>>> agencyWalletLog(
      PageParam param) {
    return execute<BaseResponse<List<AgencyWalletLogModel>>>(
        () => baseAgencyRemotelyDataSource.fetchAgencyWalletLog(param));
  }

  @override
  ResultFuture<BaseResponse<AgencySearchModel>> agencySearch(
      {required String id, String? page}) async {
    return execute<BaseResponse<AgencySearchModel>>(
        () => baseAgencyRemotelyDataSource.agencySearch(
              id: id,
              page: page,
            ));
  }

  @override
  ResultFuture<BaseResponse<List<AgencyHistoryModel>>> fetchAgencyHistory(
      AgencyHistoryParam agencyHistoryParam) async {
    return execute<BaseResponse<List<AgencyHistoryModel>>>(() =>
        baseAgencyRemotelyDataSource.fetchAgencyHistory(agencyHistoryParam));
  }

  @override
  ResultFuture<BaseResponse<List<AgencyMemberModel>>> agencyMember(
      String type) {
    return execute<BaseResponse<List<AgencyMemberModel>>>(
        () => baseAgencyRemotelyDataSource.fetchAgencyMembers(type));
  }

  @override
  ResultFuture<BaseResponse<List<ShowAgencyRequestModel>>> agencyRequests(
      String type) {
    return execute<BaseResponse<List<ShowAgencyRequestModel>>>(
        () => baseAgencyRemotelyDataSource.fetchAgencyRequests(type));
  }

  @override
  ResultFuture<BaseResponse<String>> agencyRequestsAction(
      AgencyRequestsActionParam agencyRequestsActionParam) {
    return execute<BaseResponse<String>>(() => baseAgencyRemotelyDataSource
        .agencyRequestsAction(agencyRequestsActionParam));
  }

  @override
  ResultFuture<BaseResponse<InformationAgencyModel>> informationAgency(
      AgencyHistoryParam param) {
    return execute<BaseResponse<InformationAgencyModel>>(
        () => baseAgencyRemotelyDataSource.fetchInformationAgency(param));
  }

  @override
  ResultFuture<BaseResponse<String>> kickOutAgency(String userId) {
    return execute<BaseResponse<String>>(
        () => baseAgencyRemotelyDataSource.kickOutAgency(userId));
  }

  @override
  ResultFuture<BaseResponse<String>> leaveAgency() {
    return execute<BaseResponse<String>>(
        () => baseAgencyRemotelyDataSource.leaveAgency());
  }

  @override
  ResultFuture<BaseResponse<String>> makeUserAdmin(
      AgencyRequestsActionParam param) {
    return execute<BaseResponse<String>>(
        () => baseAgencyRemotelyDataSource.makeUserAdmin(param));
  }

  @override
  ResultFuture<BaseResponse<ShowAgencyModel>> showAgency(int? id) {
    return execute<BaseResponse<ShowAgencyModel>>(
        () => baseAgencyRemotelyDataSource.showAgency(id));
  }

  @override
  ResultFuture<BaseResponse<String>> joinToAgency(
      JoinAgencyParam joinAgencyParam) {
    return execute<BaseResponse<String>>(
        () => baseAgencyRemotelyDataSource.joinToAgency(joinAgencyParam));
  }

  @override
  ResultFuture<BaseResponse<ChargeModel>> chargeTo(ChargeToParam param) {
    return execute<BaseResponse<ChargeModel>>(
        () => baseAgencyRemotelyDataSource.chargeToUsers(param));
  }

  @override
  ResultFuture<BaseResponse<ChargeModel>> chargeDollarsForUsers(
      ChargeToParam param) {
    return execute<BaseResponse<ChargeModel>>(
        () => baseAgencyRemotelyDataSource.chargeDollarsForUsers(param));
  }

  @override
  ResultFuture<BaseResponse<ChargeRatesModel>> getChargeRates() {
    return execute<BaseResponse<ChargeRatesModel>>(
        () => baseAgencyRemotelyDataSource.getChargeRates());
  }

  @override
  ResultFuture<BaseResponse<List<UserGoogleCoinsHistoryModel>>>
      fetchGoogleCoinsHistory() {
    return execute<BaseResponse<List<UserGoogleCoinsHistoryModel>>>(
      () => baseAgencyRemotelyDataSource.fetchGoogleCoinsHistory(),
    );
  }

  @override
  ResultFuture<BaseResponse<List<UerChargeCoinsHistoryModel>>>
      fetchChargeCoinsHistory() {
    return execute<BaseResponse<List<UerChargeCoinsHistoryModel>>>(
      () => baseAgencyRemotelyDataSource.fetchChargeCoinsHistory(),
    );
  }

  @override
  ResultFuture<BaseResponse<InformationAgencyModel>> updateAgencyData(
      UpdateAgencyParam params) {
    return execute<BaseResponse<InformationAgencyModel>>(
        () => baseAgencyRemotelyDataSource.updateAgencyData(params));
  }

  @override
  ResultFuture<BaseResponse<MainResponseModel>> searchUserAgency(
      SearchUserAgencyParam param) {
    return execute<BaseResponse<MainResponseModel>>(
        () => baseAgencyRemotelyDataSource.searchUserAgency(param));
  }

  @override
  ResultFuture<BaseResponse<OverallStatsModel>> fetchMoreInfoAgency(
      AgencyHistoryParam params) {
    return execute<BaseResponse<OverallStatsModel>>(
        () => baseAgencyRemotelyDataSource.fetchMoreInfoAgency(params));
  }

  @override
  ResultFuture<BaseResponse<List<UserStarModel>>> fetchAgencyHeros(
      AgencyHistoryParam param) {
    return execute<BaseResponse<List<UserStarModel>>>(
        () => baseAgencyRemotelyDataSource.fetchAgencyHeros(param));
  }

  @override
  ResultFuture<BaseResponse<List<UserStarModel>>> fetchAgencyStars(
      AgencyHistoryParam param) {
    return execute<BaseResponse<List<UserStarModel>>>(
        () => baseAgencyRemotelyDataSource.fetchAgencyStars(param));
  }

  @override
  ResultFuture<BaseResponse<List<UserStarModel>>> fetchAgencyAdmins(
      AgencyHistoryParam param) {
    return execute<BaseResponse<List<UserStarModel>>>(
        () => baseAgencyRemotelyDataSource.fetchAgencyAdmins(param));
  }

  @override
  ResultFuture<BaseResponse<HostSAgencyDataModel>> hostSAgencyData(
      AgencyHistoryParam params) {
    return execute<BaseResponse<HostSAgencyDataModel>>(
        () => baseAgencyRemotelyDataSource.hostSAgencyData(params));
  }

  @override
  ResultFuture<BaseResponse<List<OldAgencyModel>>> getOldAgenciesIWereIn() {
    return execute<BaseResponse<List<OldAgencyModel>>>(
        () => baseAgencyRemotelyDataSource.getOldAgenciesIWereIn());
  }

  @override
  ResultFuture<BaseResponse<List<FormModel>>> fetchFormList(
      {required String type}) {
    return execute<BaseResponse<List<FormModel>>>(
        () => baseAgencyRemotelyDataSource.fetchFormList(type: type));
  }
}

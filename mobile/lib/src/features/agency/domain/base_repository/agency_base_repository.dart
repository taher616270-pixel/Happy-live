import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/features/agency/data/model/charge_rates_model.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/features/agency/agency.dart';
import 'package:general/src/features/agency/data/model/agency_ranking_model.dart';
import 'package:general/src/features/agency/data/model/agency_badge_model.dart';
import 'package:general/src/features/agency/data/model/agency_more_info_model.dart';
import 'package:general/src/features/agency/data/model/form_model.dart';
import 'package:general/src/features/agency/data/model/agency_wallet_log_model.dart';
import 'package:general/src/features/agency/data/model/information_agency_model.dart';
import 'package:general/src/features/agency/data/model/old_agency_model.dart';
import 'package:general/src/features/agency/data/model/search_user_agency_model.dart';

import '../../../../core/base/base_repository.dart';
import '../../../../core/base/parameters.dart';
import '../../data/model/agency_target_model.dart';
import '../../data/model/wallet_log_model.dart';
import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/components/agency_kit/charge_to_param.dart';
import 'package:general/src/components/ranking_kit/top_parameter.dart';
import 'package:general/src/features/agency/agency_parameters.dart';

abstract class AgencyBaseRepository {
  ResultFuture<BaseResponse<List<AgencyRankingModel>>> fetchAgencyRanking(
      {required TopParameter params});

  ResultFuture<List<AgencyBadgeModel>> getAgencyBadges();

  ResultFuture<BaseResponse<AgencyHostReportModel>> agencyHostReport(
      AgencyHistoryParam agencyHistoryParam);

  ResultFuture<BaseResponse<List<AgencyTargetModel>>> allTargets();

  ResultFuture<BaseResponse<List<WalletLogModel>>> walletLog(
      PageParam param);

  /// The agency's OWN wallet ledger — separate from [walletLog]. Agency is
  /// resolved from the token server-side, never passed as a param.
  ResultFuture<BaseResponse<List<AgencyWalletLogModel>>> agencyWalletLog(
      PageParam param);

  ResultFuture<BaseResponse<AgencySearchModel>> agencySearch(
      {required String id, String? page});
  

  ResultFuture<BaseResponse<List<AgencyHistoryModel>>> fetchAgencyHistory(
      AgencyHistoryParam agencyHistoryParam);

  ResultFuture<BaseResponse<List<AgencyMemberModel>>> agencyMember(String type);

  ResultFuture<BaseResponse<List<ShowAgencyRequestModel>>> agencyRequests(
      String type);

  ResultFuture<BaseResponse<String>> agencyRequestsAction(
      AgencyRequestsActionParam agencyRequestsActionParam);

  ResultFuture<BaseResponse<InformationAgencyModel>> informationAgency(
      AgencyHistoryParam param);

  ResultFuture<BaseResponse<String>> kickOutAgency(String userId);

  ResultFuture<BaseResponse<String>> leaveAgency();

  ResultFuture<BaseResponse<String>> makeUserAdmin(AgencyRequestsActionParam param);

  ResultFuture<BaseResponse<ShowAgencyModel>> showAgency(int? id);

  ResultFuture<BaseResponse<String>> joinToAgency(
      JoinAgencyParam joinAgencyParam);

  ResultFuture<BaseResponse<ChargeModel>> chargeTo(ChargeToParam param);

  ResultFuture<BaseResponse<ChargeModel>> chargeDollarsForUsers(
      ChargeToParam param);

  ResultFuture<BaseResponse<ChargeRatesModel>> getChargeRates();

  ResultFuture<BaseResponse<List<UserGoogleCoinsHistoryModel>>> fetchGoogleCoinsHistory();
  ResultFuture<BaseResponse<List<UerChargeCoinsHistoryModel>>>
  fetchChargeCoinsHistory();

  ResultFuture<BaseResponse<InformationAgencyModel>> updateAgencyData(UpdateAgencyParam params);

  ResultFuture<BaseResponse<MainResponseModel>> searchUserAgency(SearchUserAgencyParam param);
  ResultFuture<BaseResponse<OverallStatsModel>> fetchMoreInfoAgency(
      AgencyHistoryParam params);

  ResultFuture<BaseResponse<List<UserStarModel>>> fetchAgencyStars(
      AgencyHistoryParam param);

  ResultFuture<BaseResponse<List<UserStarModel>>> fetchAgencyHeros(
      AgencyHistoryParam param);

  ResultFuture<BaseResponse<List<UserStarModel>>> fetchAgencyAdmins(AgencyHistoryParam param);
  ResultFuture<BaseResponse<HostSAgencyDataModel>> hostSAgencyData(AgencyHistoryParam params);
  ResultFuture<BaseResponse<List<OldAgencyModel>>> getOldAgenciesIWereIn();

  ResultFuture<BaseResponse<List<FormModel>>> fetchFormList({required String type});
}
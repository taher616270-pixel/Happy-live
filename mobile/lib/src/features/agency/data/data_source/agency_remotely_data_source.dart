import 'package:general/src/components/idempotency_key/idempotency_key.dart';
import 'package:general/src/components/paged_log/page_param.dart';
import 'package:general/src/features/agency/agency_params.dart';
import 'package:general/src/features/agency/agency_end_points.dart';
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

abstract class BaseAgencyRemoteDataSource {
  Future<BaseResponse<List<AgencyRankingModel>>> fetchAgencyRanking(
      {required TopParameter params});

  Future<List<AgencyBadgeModel>> getAgencyBadges();

  Future<BaseResponse<AgencyHostReportModel>> fetchAgencyHostReport(
      AgencyHistoryParam params);

  Future<BaseResponse<List<AgencyTargetModel>>> fetchAllTargets();

  Future<BaseResponse<List<WalletLogModel>>> fetchWalletLog(
      PageParam param);

  /// The agency's OWN wallet ledger — separate from [fetchWalletLog] (the
  /// host's personal wallet).
  Future<BaseResponse<List<AgencyWalletLogModel>>> fetchAgencyWalletLog(
      PageParam param);

  Future<BaseResponse<AgencySearchModel>> agencySearch(
      {required String id, String? page});

  Future<BaseResponse<List<AgencyHistoryModel>>> fetchAgencyHistory(
      AgencyHistoryParam params);

  Future<BaseResponse<List<AgencyMemberModel>>> fetchAgencyMembers(String type);

  Future<BaseResponse<List<ShowAgencyRequestModel>>> fetchAgencyRequests(
      String type);

  Future<BaseResponse<String>> agencyRequestsAction(
      AgencyRequestsActionParam params);

  Future<BaseResponse<InformationAgencyModel>> fetchInformationAgency(
      AgencyHistoryParam params);

  Future<BaseResponse<String>> kickOutAgency(String userId);

  Future<BaseResponse<String>> leaveAgency();

  Future<BaseResponse<String>> makeUserAdmin(AgencyRequestsActionParam param);

  Future<BaseResponse<ShowAgencyModel>> showAgency(int? id);

  Future<BaseResponse<String>> joinToAgency(JoinAgencyParam params);

  Future<BaseResponse<ChargeModel>> chargeToUsers(ChargeToParam params);

  Future<BaseResponse<ChargeModel>> chargeDollarsForUsers(ChargeToParam params);

  /// Unified send flow: rates + enabled targets + minimums + withdraw window + live balance.
  Future<BaseResponse<ChargeRatesModel>> getChargeRates();

  Future<BaseResponse<List<UserGoogleCoinsHistoryModel>>>
      fetchGoogleCoinsHistory();

  Future<BaseResponse<List<UerChargeCoinsHistoryModel>>>
      fetchChargeCoinsHistory();

  Future<BaseResponse<InformationAgencyModel>> updateAgencyData(
      UpdateAgencyParam params);

  Future<BaseResponse<MainResponseModel>> searchUserAgency(
      SearchUserAgencyParam param);

  Future<BaseResponse<OverallStatsModel>> fetchMoreInfoAgency(
      AgencyHistoryParam params);

  Future<BaseResponse<HostSAgencyDataModel>> hostSAgencyData(
      AgencyHistoryParam params);

  Future<BaseResponse<List<UserStarModel>>> fetchAgencyStars(
      AgencyHistoryParam param);

  Future<BaseResponse<List<UserStarModel>>> fetchAgencyHeros(
      AgencyHistoryParam param);

  Future<BaseResponse<List<UserStarModel>>> fetchAgencyAdmins(
      AgencyHistoryParam param);

  Future<BaseResponse<List<OldAgencyModel>>> getOldAgenciesIWereIn();

  Future<BaseResponse<List<FormModel>>> fetchFormList({required String type});
}

class AgencyRemotelyDataSource extends BaseAgencyRemoteDataSource {
  final DioFactory _dio;

  AgencyRemotelyDataSource(this._dio);

  @override
  Future<BaseResponse<List<AgencyRankingModel>>> fetchAgencyRanking(
      {required TopParameter params}) async {
    final response = await _dio.post(AgencyEndPoints.getTopUrl, data: {
      'class': params.sendOrReceiver,
      'type': params.date,
      'is_home': params.isHome,
    });
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List)
          .map((element) => AgencyRankingModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<List<AgencyBadgeModel>> getAgencyBadges() async {
    final response = await _dio.get(AgencyEndPoints.agencyBadges);

    return (response.data['data'] as List<dynamic>)
        .map((element) => AgencyBadgeModel.fromJson(element))
        .toList();
  }

  @override
  Future<BaseResponse<AgencyHostReportModel>> fetchAgencyHostReport(
      AgencyHistoryParam params) async {
    final response = await _dio.post(
      AgencyEndPoints.agencyHostReport,
      data: {"month": params.month, "year": params.year, 'page': params.page},
    );
    return BaseResponse.fromJson(response.data,
        fromJsonT: (json) => AgencyHostReportModel.fromJson(json));
  }

  @override
  Future<BaseResponse<List<AgencyTargetModel>>> fetchAllTargets() async {
    final response = await _dio.get(AgencyEndPoints.allTargets);
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => AgencyTargetModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<List<WalletLogModel>>> fetchWalletLog(
      PageParam param) async {
    final response =
        await _dio.get(AgencyEndPoints.walletLog(param.page.toString()));
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => WalletLogModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<List<AgencyWalletLogModel>>> fetchAgencyWalletLog(
      PageParam param) async {
    final response =
        await _dio.get(AgencyEndPoints.agencyWalletLog(param.page.toString()));
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => AgencyWalletLogModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<AgencySearchModel>> agencySearch(
      {required String id, String? page}) async {
    final response = await _dio.post(
      AgencyEndPoints.agencySearch(id: id, page: page),
    );

    return BaseResponse.fromJson(response.data,
        fromJsonT: (json) => AgencySearchModel.fromJson(json));
  }

  @override
  Future<BaseResponse<List<AgencyHistoryModel>>> fetchAgencyHistory(
      AgencyHistoryParam params) async {
    final response = await _dio.post(
      AgencyEndPoints.agencyHistory,
      data: {"month": params.month, "year": params.year, 'page': params.page},
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => AgencyHistoryModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<List<AgencyMemberModel>>> fetchAgencyMembers(
      String type) async {
    final response = await _dio.post(AgencyEndPoints.showAgencyMembers, data: {
      'page': type,
    });
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => AgencyMemberModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<List<ShowAgencyRequestModel>>> fetchAgencyRequests(
      String type) async {
    final response = await _dio.get(
      AgencyEndPoints.agencyMember(type),
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => ShowAgencyRequestModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<String>> agencyRequestsAction(
      AgencyRequestsActionParam params) async {
    final response = await _dio.post(AgencyEndPoints.agencyRequestsAction,
        data: {'user_id': params.id, "accept": params.action});
    return BaseResponse.fromJson(response.data);
  }

  @override
  Future<BaseResponse<InformationAgencyModel>> fetchInformationAgency(
      AgencyHistoryParam params) async {
    final response = await _dio.get(
      AgencyEndPoints.showAgencyInformation(
          params.month, params.year, params.agencyId),
    );
    return BaseResponse.fromJson(response.data,
        fromJsonT: (json) => InformationAgencyModel.fromJson(json));
  }

  @override
  Future<BaseResponse<String>> kickOutAgency(String userId) async {
    final response =
        await _dio.post(AgencyEndPoints.kickOutAgency, data: {"user_id": userId});
    return BaseResponse.fromJson(response.data);
  }

  @override
  Future<BaseResponse<String>> leaveAgency() async {
    final response = await _dio.post(
      AgencyEndPoints.leaveAgency,
    );
    return response.data['message'];
  }

  @override
  Future<BaseResponse<String>> makeUserAdmin(
      AgencyRequestsActionParam param) async {
    final response = await _dio.post(AgencyEndPoints.makeUserAdmin,
        data: {"user_id": param.id, 'type': param.answer});
    return BaseResponse.fromJson(response.data);
  }

  @override
  Future<BaseResponse<ShowAgencyModel>> showAgency(int? id) async {
    final response = await _dio.get(
      AgencyEndPoints.showAgency(id),
    );
    return BaseResponse.fromJson(response.data,
        fromJsonT: (json) => ShowAgencyModel.fromJson(json));
  }

  @override
  Future<BaseResponse<String>> joinToAgency(JoinAgencyParam params) async {
    final response = await _dio.post(AgencyEndPoints.joinToAgencies,
        data: {'agency_id': params.agencyId, 'whatsapp': params.whatsAppNum});
    return BaseResponse.fromJson(response.data);
  }

  @override
  Future<BaseResponse<ChargeModel>> chargeToUsers(ChargeToParam params) async {
    final response = await _dio.post(
      AgencyEndPoints.chargeTo,
      data: {
        'to_id': params.userId,
        'usd': params.amount,
        'type': params.userType,
      },
      headers: {IdempotencyKey.header: params.idempotencyKey},
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => ChargeModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<ChargeModel>> chargeDollarsForUsers(
      ChargeToParam params) async {
    final response = await _dio.post(
      AgencyEndPoints.chargeDollarsForUser,
      data: {
        'id': params.userId,
        'amount': params.amount,
        'type': params.userType,
      },
      headers: {IdempotencyKey.header: params.idempotencyKey},
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => ChargeModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<List<UserGoogleCoinsHistoryModel>>>
      fetchGoogleCoinsHistory() async {
    final response = await _dio.get(
      AgencyEndPoints.googleCoinsHistory,
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => UserGoogleCoinsHistoryModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<List<UerChargeCoinsHistoryModel>>>
      fetchChargeCoinsHistory() async {
    final response = await _dio.post(
      AgencyEndPoints.chargedCoinsHistory,
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => UerChargeCoinsHistoryModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<InformationAgencyModel>> updateAgencyData(
      UpdateAgencyParam params) async {
    // Prepare the multipart request data
    Map<String, dynamic> body = {
      'name': params.name ?? '',
      'contents': params.bio ?? '',
    };

    // Use FormData to handle the file upload
    FormData formData = FormData.fromMap(body);

    // Add the file if it exists
    if (params.image != null) {
      formData.files.add(
        MapEntry(
          'img',
          // Bytes, not fromFile: on the web the picked photo is a blob /
          // in-memory XFile with no path, and MultipartFile.fromFile throws
          // there, so saving agency data failed with a generic error.
          MultipartFile.fromBytes(
            await params.image!.readAsBytes(),
            filename: params.image!.name.isNotEmpty
                ? params.image!.name
                : 'agency.jpg',
          ),
        ),
      );
    }
    final response = await _dio.post(
      AgencyEndPoints.updateAgencyData(params.agencyId ?? ''),
      data: formData,
      options: Options(headers: {
        'Content-Type': 'multipart/form-data',
        // Explicitly set multipart content type
      }, method: 'POST'),
    );

    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => InformationAgencyModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<MainResponseModel>> searchUserAgency(
      SearchUserAgencyParam param) async {
    final response = await _dio.post(AgencyEndPoints.searchUserAgency, data: {
      'type': param.type,
      'id': param.id,
    });

    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => MainResponseModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<List<UserStarModel>>> fetchAgencyHeros(
      AgencyHistoryParam param) async {
    final response = await _dio.get(
      AgencyEndPoints.fetchAgencyHeros(
          param.month, param.year, param.agencyId, param.page ?? ''),
      // data: {"month": param.month, "year": param.year, 'page': param.page},
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => UserStarModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<List<UserStarModel>>> fetchAgencyStars(
      AgencyHistoryParam param) async {
    final response = await _dio.get(
      AgencyEndPoints.fetchAgencyStars(
          param.month, param.year, param.agencyId, param.page ?? ''),

      // data: {"month": param.month, "year": param.year, 'page': param.page},
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => UserStarModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<List<UserStarModel>>> fetchAgencyAdmins(
      AgencyHistoryParam param) async {
    final response = await _dio.get(
      AgencyEndPoints.fetchAgencyAdmins(
          param.month, param.year, param.agencyId, param.page ?? ''),
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => UserStarModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<OverallStatsModel>> fetchMoreInfoAgency(
      AgencyHistoryParam params) async {
    final response = await _dio.get(
      AgencyEndPoints.fetchAgencyMoreInformation(params.month, params.year,
          params.agencyId, params.page ?? 1.toString()),
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => OverallStatsModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<HostSAgencyDataModel>> hostSAgencyData(
      AgencyHistoryParam params) async {
    final response = await _dio.get(
      AgencyEndPoints.hostsAgencyData(params.month, params.year, params.agencyId),
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => HostSAgencyDataModel.fromJson(json),
    );
  }

  @override
  Future<BaseResponse<List<OldAgencyModel>>> getOldAgenciesIWereIn() async {
    final response = await _dio.get(
      AgencyEndPoints.getOldAgenciesIWereIn,
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => OldAgencyModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<List<FormModel>>> fetchFormList({
    required String type,
  }) async {
    final response = await _dio.get(
      AgencyEndPoints.formList(type),
    );
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => (json as List<dynamic>)
          .map((element) => FormModel.fromJson(element))
          .toList(),
    );
  }

  @override
  Future<BaseResponse<ChargeRatesModel>> getChargeRates() async {
    final response = await _dio.get(AgencyEndPoints.chargeRates);
    return BaseResponse.fromJson(
      response.data,
      fromJsonT: (json) => ChargeRatesModel.fromJson(json),
    );
  }
}

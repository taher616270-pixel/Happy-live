import 'package:general/src/core/index.dart';

/// Endpoints owned by the agency feature (moved out of the base constants).
abstract final class AgencyEndPoints {

  /// Agency
  static String showAgencyInformation(String month, String year, String id) =>
      "${EndPoints.baseURL}/agencies/details/$id?month=$month&year=$year";
  static String hostsAgencyData(String month, String year, String id) =>
      "${EndPoints.baseURL}/agencies/history/$id?month=$month&year=$year";
  static const String kickOutAgency = "${EndPoints.baseURL}/agencies/kick-of-agency";
  static const String leaveAgency = "${EndPoints.baseURL}/agencies/request-leave-agency";
  static const String makeUserAdmin = "${EndPoints.baseURL}/agencies/make-user-as-operator";
  static String showAgency(int? id) {
    return id == null || id == 0
        ? "${EndPoints.baseURL}/agencies/show"
        : "${EndPoints.baseURL}/agencies/show?id=$id";
  }
  static const String joinToAgencies = "${EndPoints.baseURL}/agencies/join_request";
  static const String chargeTo = "${EndPoints.baseURL}/agencies/charge_to";
  /// Single call backing the unified send flow (self / user / agency): current
  /// coin rates, which targets are enabled, minimum amounts, the withdraw
  /// window flag and the sender's live USD balance. See [chargeTo].
  static const String chargeRates = "${EndPoints.baseURL}/agencies/charge-rates";
  static const String showAgencyMembers = "${EndPoints.baseURL}/agencies/showAllusers";
  static const String agencyHostReport = "${EndPoints.baseURL}/agencies/host-reports";
  static const String allTargets = "${EndPoints.baseURL}/agencies/all-targets";
  static const String getOldAgenciesIWereIn = "${EndPoints.baseURL}/agencies/old-agencies";
  static String agencySearch({required String id, String? page}) =>
      "${EndPoints.baseURL}/agencies/filter?keyword=$id&page=${page ?? '1'}";
  static const String agencyHistory = "${EndPoints.baseURL}/agencies/history-data-agency";
  static String agencyMember(String type) =>
      "${EndPoints.baseURL}/agencies/show-agency-request?type=$type";
  static const String agencyRequestsAction =
      "${EndPoints.baseURL}/agencies/actions_request";
  static const String googleCoinsHistory = "${EndPoints.baseURL}/trxs";
  static const String chargedCoinsHistory = "${EndPoints.baseURL}/user-charge-coins";
  static String get chargeDollarsForUser =>
      "${EndPoints.baseURL}/agencies/charge_dollar_for_owner";
  static String updateAgencyData(String agencyId) {
    return "${EndPoints.baseURL}/agencies/$agencyId";
  }
  ///common
  static const String agencyBadges = "${EndPoints.baseURL}/agency-badges";
  static const String searchUserAgency = "${EndPoints.baseURL}/search-user-agency";
  static String fetchAgencyMoreInformation(
          String month, String year, String id, String page) =>
      "${EndPoints.baseURL}/agencies/target-details/$id?month=$month&year=$year&page=$page";
  static String fetchAgencyHeros(
          String month, String year, String id, String page) =>
      "${EndPoints.baseURL}/agencies/heroes/$id?month=$month&year=$year&page=$page";
  static String fetchAgencyAdmins(
          String month, String year, String id, String page) =>
      "${EndPoints.baseURL}/agencies/admins/$id?month=$month&year=$year&page=$page";
  static String fetchAgencyStars(
          String month, String year, String id, String page) =>
      "${EndPoints.baseURL}/agencies/stars/$id?month=$month&year=$year&page=$page";
  static String walletLog(String page) =>
      "${EndPoints.baseURL}/agencies/wallet-log?page=$page";
  /// Agency's OWN wallet ledger — separate from [walletLog] (the host's
  /// personal wallet). Agency is resolved server-side from the token; never
  /// pass an agency id here.
  static String agencyWalletLog(String page) =>
      "${EndPoints.baseURL}/agencies/agency-wallet-log?page=$page";
  static String formList(String type) => "${EndPoints.baseURL}/form-list?type=$type";
  // Explore
  static const String getTopUrl = "${EndPoints.baseURL}/ranking";
}

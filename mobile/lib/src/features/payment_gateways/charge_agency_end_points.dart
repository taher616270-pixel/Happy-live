import 'package:general/src/core/index.dart';

/// Endpoints owned by the charge_agency feature (moved out of the base constants).
abstract final class ChargeAgencyEndPoints {
  ///charge Agency
  static const String shippingAgentsGetways = "${EndPoints.baseURL}/payment-gateway";
  static const String shippingAgentsCountries = "${EndPoints.baseURL}/charge-country";
  static const String searchTarget = "${EndPoints.baseURL}/search-user-agency";
  static const String chargeCoinForUser = "${EndPoints.baseURL}/agencies/charge-agency";
  static String getChargeAgencyDetails(String type, String page) =>
      "${EndPoints.baseURL}/agencies/charge-agent-history?type=$type&page=$page";
  static String getChargeAgency(int? id) {
    return id == null || id == 0
        ? "${EndPoints.baseURL}/agencies/get-info"
        : "${EndPoints.baseURL}/agencies/get-info/$id";
  }
  static const String agencyPaymentMethods = "${EndPoints.baseURL}/agencies/payment-methods";
  static const String agencyPaymentMethodsReorder = "${EndPoints.baseURL}/agencies/payment-methods/reorder";
  static String agencyPaymentMethod(int id) => "${EndPoints.baseURL}/agencies/payment-methods/$id";
  static const String updateChargeAgency = "${EndPoints.baseURL}/agencies/update-info";
  /// The wallet of the agency: top-up by an approved transfer, withdraw, the typed ID, the figures, the movements (agencies/topup/*, withdraw/*, resolve, stats, activity).
  static const String agencyWallet = "${EndPoints.baseURL}/agencies";
  static const String getShippingAgentsFullData =
      "${EndPoints.baseURL}/agencies/search-agent";
}

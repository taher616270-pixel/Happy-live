import 'package:general/src/core/index.dart';

/// Endpoints owned by the wallet feature (moved out of the base constants).
abstract final class WalletEndPoints {
  static const String getConfigKey = "${EndPoints.baseURL}/config/keys-values";
  static String get myStore => "${EndPoints.baseURL}/my-store";
  static String coinsLog(String page) => "${EndPoints.baseURL}/coins-log?page=$page";
  static String get userDiamonds => "${EndPoints.baseURL}/wallets/user-diamonds";
  static String userDiamondsLog(int page) => "${EndPoints.baseURL}/wallets/user-diamonds/log?page=$page";
  static String get userDiamondsConvert => "${EndPoints.baseURL}/wallets/user-diamonds/convert";
}

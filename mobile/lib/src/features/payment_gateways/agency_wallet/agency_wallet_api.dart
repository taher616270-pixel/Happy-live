import 'package:general/src/features/payment_gateways/agency_wallet/agency_wallet_models.dart';

/// What the screens ask of the wallet of the charging agency (the screens take this, a test hands them a fake).
abstract interface class AgencyWalletGateway {
  Future<List<TopupMethod>> topupMethods();
  Future<List<TopupProduct>> topupProducts(int methodId);
  Future<TopupRequest> sendTopup({required int coinId, required String receipt, required String idempotencyKey});
  Future<List<TopupRequest>> topupRequests();
  Future<WithdrawOverview> withdrawOverview();
  Future<List<WithdrawMethod>> withdrawMethods();
  Future<WithdrawQuote> quote({required String coins, required int methodId});
  Future<WithdrawRequest> sendWithdraw({required String coins, required int methodId, required Map<int, String> fields, required String expectedNet, required String idempotencyKey});
  Future<List<WithdrawRequest>> withdrawRequests();
  Future<List<ResolveMatch>> resolve(String typed);
  Future<AgencyStats> stats(StatsPeriod period);
  Future<ActivityPage> activity({String type, String status, String? cursor});

  /// Coins of the agency to a person (the agent himself included: [kind] self is a person) or to another charging agency ([ref] what the resolve answered).
  /// Every transfer of this wallet spends the agency's coins and nothing else (owner 2026-11-21).
  Future<void> transferCoins({required ResolveKind kind, required String ref, required String amount, required String idempotencyKey});
}

/// Puts a picked receipt where the server reads it from (the signed upload) and answers the object name the top-up request carries.
abstract interface class ReceiptUploader {
  Future<String> upload({required List<int> bytes, required String fileName, required String mime, void Function(double progress)? onProgress});
}

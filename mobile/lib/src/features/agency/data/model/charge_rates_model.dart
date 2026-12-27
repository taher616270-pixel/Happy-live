import 'package:general/src/features/agency/domain/entity/charge_rates_entity.dart';

import 'package:general/src/core/utils/methods.dart';

class ChargeRatesModel extends ChargeRatesEntity {
  const ChargeRatesModel({
    super.rates,
    super.enabled,
    super.minimums,
    super.withdrawWindowOpen,
    super.balanceUsd,
  });

  static num? _num(dynamic value) =>
      value == null ? null : num.tryParse(value.toString());

  factory ChargeRatesModel.fromJson(Map<String, dynamic> json) {
    final Map<String, dynamic>? ratesJson =
        json['rates'] is Map ? Map<String, dynamic>.from(json['rates']) : null;
    final Map<String, dynamic>? enabledJson = json['enabled'] is Map
        ? Map<String, dynamic>.from(json['enabled'])
        : null;
    final Map<String, dynamic>? minimumsJson = json['minimums'] is Map
        ? Map<String, dynamic>.from(json['minimums'])
        : null;

    return ChargeRatesModel(
      rates: ChargeRateAmounts(
        self: _num(ratesJson?['self']),
        user: _num(ratesJson?['user']),
        agency: _num(ratesJson?['agency']),
      ),
      enabled: ChargeEnabledFlags(
        self: parseValue<bool>(enabledJson?['self'], true),
        user: parseValue<bool>(enabledJson?['user'], true),
        agency: parseValue<bool>(enabledJson?['agency'], true),
      ),
      minimums: ChargeRateAmounts(
        self: _num(minimumsJson?['self']),
        user: _num(minimumsJson?['user']),
        agency: _num(minimumsJson?['agency']),
      ),
      withdrawWindowOpen: parseValue<bool>(json['withdraw_window_open'], true),
      balanceUsd: _num(json['balance_usd'])?.toDouble(),
    );
  }
}

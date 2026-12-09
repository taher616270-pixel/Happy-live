import 'package:equatable/equatable.dart';

abstract class ChargeRatesEvent extends Equatable {
  const ChargeRatesEvent();

  @override
  List<Object?> get props => [];
}

/// Fetches the unified send-flow rates. Fired when the send options open, and
/// again right before the confirmation dialog so the panel's latest price is
/// always what the user confirms against.
class GetChargeRatesEvent extends ChargeRatesEvent {
  const GetChargeRatesEvent();
}

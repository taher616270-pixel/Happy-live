import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/domain/entity/charge_rates_entity.dart';

class ChargeRatesState extends Equatable {
  final ChargeRatesEntity? data;
  final RequestState reqState;
  final String? message;

  const ChargeRatesState({
    this.data,
    this.reqState = RequestState.idle,
    this.message,
  });

  ChargeRatesState copyWith({
    ChargeRatesEntity? data,
    RequestState? reqState,
    String? message,
  }) {
    return ChargeRatesState(
      data: data ?? this.data,
      reqState: reqState ?? this.reqState,
      message: message ?? this.message,
    );
  }

  @override
  List<Object?> get props => [data, reqState, message];
}

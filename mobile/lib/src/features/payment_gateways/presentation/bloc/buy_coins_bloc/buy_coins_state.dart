import 'package:general/src/core/index.dart';

class BuyCoinsState extends Equatable {
  final String? data;
  final RequestState reqState;
  final RequestState reqStateRedirect;
  final String error;
  final String errorRedirect;

  const BuyCoinsState({
    this.data,
    this.reqState = RequestState.idle,
    this.reqStateRedirect = RequestState.idle,
    this.error = "",
    this.errorRedirect = "",
  });

  BuyCoinsState copyWith({
    String? data,
    RequestState? reqState,
    RequestState? reqStateRedirect,
    String? error,
    String? errorRedirect,
  }) {
    return BuyCoinsState(
        data: data ?? this.data,
        reqState: reqState ?? this.reqState,
        reqStateRedirect: reqStateRedirect ?? this.reqStateRedirect,
        error: error ?? this.error,
        errorRedirect: errorRedirect ?? this.errorRedirect);
  }

  @override
  List<Object?> get props => [
        data,
        reqState,
    reqStateRedirect,
        error,
    errorRedirect,
      ];
}

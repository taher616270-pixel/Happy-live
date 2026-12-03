part of 'gift_send_bloc.dart';

sealed class GiftSendState extends Equatable {
  const GiftSendState();

  @override
  List<Object?> get props => [];
}

class GiftSendInitial extends GiftSendState {
  const GiftSendInitial();
}

class GiftSendInProgress extends GiftSendState {
  const GiftSendInProgress();
}

class GiftSendSuccess extends GiftSendState {
  final String message;

  /// The gift was taken out of the sender's bag, not paid for in coins.
  final bool wasBag;
  const GiftSendSuccess(this.message, {this.wasBag = false});

  @override
  List<Object?> get props => [message, wasBag];
}

class GiftSendFailure extends GiftSendState {
  final String error;

  /// Set when the send never got an answer (offline, a timeout): sends the SAME batch again under the SAME `Idempotency-Key`, so the
  /// server charges it once however many tries reach it. Null for a refusal of the server, which is final.
  final void Function()? retry;
  const GiftSendFailure(this.error, {this.retry});

  @override
  List<Object?> get props => [error, retry != null];
}

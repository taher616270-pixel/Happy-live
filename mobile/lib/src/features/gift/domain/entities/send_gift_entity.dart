import 'package:equatable/equatable.dart';

class SendGiftEntity extends Equatable {
  final bool success;
  final String message;
  final SendGiftDataEntity? data;

  const SendGiftEntity({
    required this.success,
    required this.message,
    this.data,
  });

  @override
  List<Object?> get props => [success, message, data];
}

class SendGiftDataEntity extends Equatable {
  final List<int> ids;

  /// Id of the in-place `showGifts` frame the backend is publishing for this
  /// send. The sender waits for that frame instead of drawing the gift itself,
  /// and this is what it waits ON. Null against a backend that predates it.
  final String? frameId;

  /// The place's running gift total after this send, straight from the place row.
  /// Only the sender's watchdog fallback uses it, so a gift drawn because the
  /// frame never arrived still shows the place's real total.
  final String? placeTotal;

  const SendGiftDataEntity({
    required this.ids,
    this.frameId,
    this.placeTotal,
  });

  @override
  List<Object?> get props => [ids, frameId, placeTotal];
}
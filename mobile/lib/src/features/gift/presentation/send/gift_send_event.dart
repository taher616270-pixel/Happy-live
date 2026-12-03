part of 'gift_send_bloc.dart';

abstract class GiftSendEvent extends Equatable {
  const GiftSendEvent();

  @override
  List<Object?> get props => [];
}

/// Send [request] to the place [transport] describes.
class SendGiftRequested extends GiftSendEvent {
  final GiftSendRequest request;
  final GiftTransport transport;

  const SendGiftRequested({
    required this.request,
    required this.transport,
  });

  @override
  List<Object?> get props => [request, transport];
}

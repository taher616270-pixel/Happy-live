import 'package:equatable/equatable.dart';

abstract class GiftSupportersEvent extends Equatable {
  const GiftSupportersEvent();

  @override
  List<Object> get props => [];
}

class GetGiftSupporters extends GiftSupportersEvent {
  final String userId;
  const GetGiftSupporters({required this.userId});

  @override
  List<Object> get props => [userId];
}

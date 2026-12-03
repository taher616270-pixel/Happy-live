import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/data/model/gift_supporters_model.dart';

class GiftSupportersState extends Equatable {
  final GiftSupportersModel? supporters;
  final RequestState requestState;
  final String message;
  final String? loadedUserId;

  const GiftSupportersState({
    this.supporters,
    this.message = '',
    this.requestState = RequestState.idle,
    this.loadedUserId,
  });

  GiftSupportersState copyWith({
    GiftSupportersModel? supporters,
    String? message,
    RequestState? requestState,
    String? loadedUserId,
  }) {
    return GiftSupportersState(
      supporters: supporters ?? this.supporters,
      requestState: requestState ?? this.requestState,
      message: message ?? this.message,
      loadedUserId: loadedUserId ?? this.loadedUserId,
    );
  }

  @override
  List<Object?> get props => [supporters, requestState, loadedUserId];
}

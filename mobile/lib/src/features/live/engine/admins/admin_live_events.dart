part of 'admin_live_bloc.dart';

abstract class AdminLiveEvents extends Equatable {
  @override
  List<Object?> get props => [];
}

class GetAdminsEvent extends AdminLiveEvents {
  final String ownerId;
  final String roomId;
  final bool isLoading;

  GetAdminsEvent(
      {required this.ownerId, required this.roomId, this.isLoading = true});
  @override
  List<Object?> get props => [ownerId, roomId, isLoading];
}

class RemoveAdminsLocallyEvent extends AdminLiveEvents {
  final String userId;

  RemoveAdminsLocallyEvent({required this.userId});
  @override
  List<Object?> get props => [userId];
}

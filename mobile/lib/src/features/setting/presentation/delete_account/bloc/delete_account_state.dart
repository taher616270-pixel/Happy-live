part of 'delete_account_bloc.dart';

class DeleteAccountState extends Equatable {
  final bool isActive;
  final String message;
  final RequestState requestState;

  /// Reasons offered by the panel. Empty is a valid state — a deployment that
  /// has not configured any simply gets no picker.
  final List<DeleteAccountReasonEntity> reasons;
  final RequestState reasonsState;
  final int? selectedReasonId;

  const DeleteAccountState({
    this.requestState = RequestState.idle,
    this.message = '',
    this.isActive = false,
    this.reasons = const [],
    this.reasonsState = RequestState.idle,
    this.selectedReasonId,
  });

  DeleteAccountState copyWith({
    bool? isActive,
    String? message,
    RequestState? requestState,
    List<DeleteAccountReasonEntity>? reasons,
    RequestState? reasonsState,
    int? selectedReasonId,
  }) {
    return DeleteAccountState(
      isActive: isActive ?? this.isActive,
      message: message ?? this.message,
      requestState: requestState ?? this.requestState,
      reasons: reasons ?? this.reasons,
      reasonsState: reasonsState ?? this.reasonsState,
      selectedReasonId: selectedReasonId ?? this.selectedReasonId,
    );
  }

  @override
  List<Object?> get props =>
      [isActive, message, requestState, reasons, reasonsState, selectedReasonId];
}

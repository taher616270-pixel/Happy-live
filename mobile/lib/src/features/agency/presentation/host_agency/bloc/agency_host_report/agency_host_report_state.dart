part of "agency_host_report_bloc.dart";

class AgencyHostReportState extends Equatable {
  final RequestState requestState;
  final AgencyHostReportEntity? data;
  final String? error;
  final String? month;
  final String? year;

  /// The id of the agency the caller belonged to when [data] was fetched
  /// (from [MyDataModel.getInstance().myAgencyModel]). Lets callers detect a
  /// stale report — e.g. the user left/joined an agency after this data
  /// loaded — since this bloc is a long-lived singleton and never expires
  /// its cache on its own.
  final int? loadedAgencyId;

  const AgencyHostReportState({
    this.requestState = RequestState.idle,
    this.data,
    this.error,
    this.month,
    this.year,
    this.loadedAgencyId,
  });

  AgencyHostReportState copyWith({
    RequestState? requestState,
    AgencyHostReportEntity? data,
    String? error,
    String? month,
    String? year,
    int? loadedAgencyId,
  }) {
    return AgencyHostReportState(
      requestState: requestState ?? this.requestState,
      data: data ?? this.data,
      error: error ?? this.error,
      month: month ?? this.month,
      year: year ?? this.year,
      loadedAgencyId: loadedAgencyId ?? this.loadedAgencyId,
    );
  }

  @override
  List<Object?> get props => [
    requestState,
    data,
    error,
    month,
    year,
    loadedAgencyId,
  ];
}

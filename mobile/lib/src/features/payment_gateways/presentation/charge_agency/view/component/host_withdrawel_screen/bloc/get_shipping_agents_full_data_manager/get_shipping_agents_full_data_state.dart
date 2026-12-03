part of'get_shipping_agents_full_data_bloc.dart';


class GetShippingAgentsFullDataModelState extends Equatable {
  final RequestState status;
  final List<ShippingAgentsFullDataEntity> data;
  final String? error;
  final int currentPage;
  final int lastPage;
  final bool isPaginating;

  bool get hasMore => currentPage < lastPage;

  const GetShippingAgentsFullDataModelState({
    this.status = RequestState.idle,
    this.data = const [],
    this.error,
    this.currentPage = 1,
    this.lastPage = 1,
    this.isPaginating = false,
  });

  GetShippingAgentsFullDataModelState copyWith({
    RequestState? status,
    List<ShippingAgentsFullDataEntity>? data,
    String? error,
    int? currentPage,
    int? lastPage,
    bool? isPaginating,
  }) {
    return GetShippingAgentsFullDataModelState(
      status: status ?? this.status,
      data: data ?? this.data,
      error: error ?? this.error,
      currentPage: currentPage ?? this.currentPage,
      lastPage: lastPage ?? this.lastPage,
      isPaginating: isPaginating ?? this.isPaginating,
    );
  }

  @override
  List<Object?> get props => [
    status, data, error,
    currentPage, lastPage, isPaginating,
  ];
}

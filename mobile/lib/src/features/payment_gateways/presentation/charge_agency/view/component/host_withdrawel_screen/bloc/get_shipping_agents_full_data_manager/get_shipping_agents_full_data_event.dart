part of 'get_shipping_agents_full_data_bloc.dart';

abstract class GetShippingAgentsFullDataModelEvent extends Equatable {
  const GetShippingAgentsFullDataModelEvent();

  @override
  List<Object?> get props => [];
}

class GetAgentsFullData extends GetShippingAgentsFullDataModelEvent {
  final FetchShippingAgentsFullDataModelParam? param;
  final bool? isFirstLoading;

  const GetAgentsFullData({this.param, this.isFirstLoading=false});

  @override
  List<Object?> get props => [param, isFirstLoading];
}

class LoadMoreAgentsFullData extends GetShippingAgentsFullDataModelEvent {
  const LoadMoreAgentsFullData();
}

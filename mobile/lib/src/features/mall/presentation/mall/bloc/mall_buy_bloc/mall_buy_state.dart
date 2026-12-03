part of'mall_buy_bloc.dart';

abstract class MallBuyState extends Equatable {
  const MallBuyState();

  @override
  List<Object> get props => [];
}

class BuyInitial extends MallBuyState {}

class BuyLoadingState extends MallBuyState {}

class BuySuccessState extends MallBuyState {
  final String massage;
  const BuySuccessState({required this.massage});
}

class BuyErrorState extends MallBuyState {
  final String massage;

  /// What the refused purchase was confirmed at.
  final int? price;

  /// The item was taken, or is no longer for sale (404): the list of this kind's tab is
  /// out of date and the store reloads it.
  final int? reloadWareType;
  const BuyErrorState(
      {required this.massage, this.price, this.reloadWareType});
}

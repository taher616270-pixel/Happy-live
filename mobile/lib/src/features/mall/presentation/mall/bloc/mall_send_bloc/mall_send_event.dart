part of 'mall_send_bloc.dart';

abstract class MallSendEvent extends Equatable {
  const MallSendEvent();

  @override
  List<Object> get props => [];
}

class SendItemEvent extends MallSendEvent {
  BuildContext context;
  final SendMallParam param;

  /// The price the user confirmed; a refusal is judged against it.
  final int? price;

  SendItemEvent({required this.param, required this.context, this.price});
}

part of 'system_chat_bloc.dart';
abstract class SystemChatEvents extends Equatable {
  const SystemChatEvents();

  @override
  List<Object?> get props => [];
}



class GetSystemChatEvent extends SystemChatEvents {
  final bool isLoading;

  /// Completed when this fetch has been answered, whether it brought the list or failed.
  final Completer<void>? done;
  const GetSystemChatEvent({this.isLoading = true, this.done});

  @override
  List<Object?> get props => [isLoading];
}

class LoadMoreSystemChatEvent extends SystemChatEvents {}




import 'package:general/src/features/messages/message_params.dart';
import 'package:dartz/dartz.dart';
import 'package:general/src/core/base/base_response.dart';
import 'package:general/src/core/network/network_exceptions.dart';
import 'package:general/src/core/services/dependency_injection_service.dart';
import 'package:general/src/features/messages/domain/usecases/send_message_all_uc.dart';

/// The place a shared item (a reel or whatever a feature shares) is sent into chats from: the `share.send` action.
const String shareSendPlace = 'share.send';

/// The chat's side of `share.send`: a shared item goes to the sender's conversations as a direct message, and the
/// conversation list reloads so the new message shows. The share screens of the other features only call
/// `Places.call('share.send', args)` with
///   audience  `all` (every conversation) | `only` (just userIds) | `allExcept` (every one but userIds),
///   message   the share wire body,
///   userIds   `List<int>`,
///   mediaUrl  the cover the card shows (optional),
/// and read `ok` and `message` (the server's confirmation, or the reason it did not go through) from the answer.
class ChatShareTarget {
  ChatShareTarget({
    Future<Either<NetworkExceptions, BaseResponse<String>>> Function(
      SendMessageAllPram pram)? send,
    void Function()? refreshChats,
  })  : _send = send,
        _refreshChats = refreshChats;

  final Future<Either<NetworkExceptions, BaseResponse<String>>> Function(
      SendMessageAllPram pram)? _send;
  final void Function()? _refreshChats;

  static SendMessageAllPram paramsFor(Map<String, Object?> args) {
    final ids = ((args['userIds'] as List?) ?? const <Object?>[]).join(',');
    final message = '${args['message'] ?? ''}';
    final url = args['mediaUrl'] as String?;
    switch (args['audience']) {
      case 'only':
        return SendMessageAllPram(
            type: 'one', users: ids, exceptUsers: '', url: url, message: message);
      case 'allExcept':
        return SendMessageAllPram(
            type: 'not', users: '', exceptUsers: ids, url: url, message: message);
      default:
        return SendMessageAllPram(
            type: 'all', users: '', exceptUsers: '', url: url, message: message);
    }
  }

  Future<Map<String, Object?>> call(Map<String, Object?> args) async {
    final pram = paramsFor(args);
    final result =
        _send != null ? await _send(pram) : await di<SendMessageAllUseCase>()(pram);
    final failure = result.fold<NetworkExceptions?>((l) => l, (_) => null);
    if (failure != null) {
      return {'ok': false, 'message': NetworkExceptions.getErrorMessage(failure)};
    }
    if (_refreshChats != null) {
      _refreshChats();
    }
    return {'ok': true, 'message': result.fold((_) => '', (r) => r.message)};
  }
}

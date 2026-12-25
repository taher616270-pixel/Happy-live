import 'package:general/src/components/utd_stream/special_message.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/special_message/data/special_message_remote.dart';
import 'package:general/src/features/room/special_message/presentation/special_message_controller.dart';
import 'package:general/src/features/room/special_message/presentation/special_message_layer.dart';
import 'package:general/src/features/room/special_message/presentation/special_message_wire.dart';

/// The special message's answer to the message box: the switch is the
/// controller's, the price is the server's, a send is the paid request.
class SpecialMessageImpl implements SpecialMessage {
  const SpecialMessageImpl(this._remote);

  /// Asked at each call: the data layer is built when it is first used.
  final SpecialMessageRemote Function() _remote;

  @override
  ValueListenable<bool> get isEnabled => SpecialMessageController().isEnabled;

  @override
  void enable() => SpecialMessageController().isEnabled.value = true;

  @override
  void disable() => SpecialMessageController().isEnabled.value = false;

  @override
  Widget get rejectionListener => const SpecialMessageRejectionListener();

  @override
  Future<String> fetchPrice() async {
    try {
      return await _remote().fetchPrice();
    } catch (error) {
      Methods.printLog(
        'special message price failed: ${NetworkExceptions.getErrorMessage(NetworkExceptions.getDioException(error))}',
      );
      return '';
    }
  }

  @override
  void send({required String roomId, required String message}) async {
    try {
      await _remote().send(roomId, message);
    } catch (error) {
      // A refused send used to fail silently: tell the sender why.
      SpecialMessageController().rejections.add(
            NetworkExceptions.getErrorMessage(
                NetworkExceptions.getDioException(error)),
          );
    }
  }

  @override
  void received(Map<String, dynamic> payload) =>
      showSpecialMessageFrame(payload);
}

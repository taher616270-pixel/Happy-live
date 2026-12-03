import 'package:general/src/core/index.dart';
import 'package:general/src/features/gift/presentation/send/gift_send_bloc.dart';

/// Tells the sender why a send failed. A send that never got an answer carries "Try again" on the message: a tap on it sends the same batch
/// again under the same key.
void showGiftSendFailure(BuildContext context, GiftSendFailure state) {
  final retry = state.retry;
  if (retry == null) {
    AppToast.error(context, state.error);
    return;
  }
  final again = StringManager.tryAgain.tr();
  final text = state.error.trim().isEmpty ? again : '${state.error}\n$again';
  AppToast.show(context, text, tone: AppToastTone.danger, dismissible: true, onTap: retry);
}

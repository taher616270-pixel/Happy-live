import 'dart:async';

import 'package:general/src/features/room/api.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/room/special_message/presentation/special_message_controller.dart';

/// Zero-size listener the room and the live stream both host: a refused special
/// message (not enough coins, a failed request) tells the sender why.
class SpecialMessageRejectionListener extends StatefulWidget {
  const SpecialMessageRejectionListener({super.key});

  @override
  State<SpecialMessageRejectionListener> createState() =>
      _SpecialMessageRejectionListenerState();
}

class _SpecialMessageRejectionListenerState
    extends State<SpecialMessageRejectionListener> {
  StreamSubscription<String>? _subscription;

  @override
  void initState() {
    super.initState();
    _subscription =
        SpecialMessageController().rejections.stream.listen((message) {
      if (!mounted) return;
      Places.call('wallet.spend_failure', {'context': context, 'price': InRoomMessageInput.specialMessagePrice, 'message': message, 'fixedPalette': true});
    });
  }

  @override
  void dispose() {
    _subscription?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => const SizedBox.shrink();
}

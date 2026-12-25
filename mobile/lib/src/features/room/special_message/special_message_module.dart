import 'package:general/src/core/base/feature_module.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/core/realtime/realtime_event_handlers.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/components/utd_stream/special_message.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/special_message/data/special_message_remote.dart';
import 'package:general/src/features/room/special_message/presentation/special_message_controller.dart';
import 'package:general/src/features/room/special_message/presentation/special_message_layer.dart';
import 'package:general/src/features/room/special_message/presentation/special_message_port.dart';
import 'package:general/src/features/room/special_message/presentation/special_message_widget.dart';
import 'package:general/src/features/room/special_message/presentation/special_message_wire.dart';

/// The flying message every connected user sees, in the shell's banner layer.
/// It draws nothing while there is none.
final StripRenderer specialMessageBannerSlot = StripRenderer(
  id: 'special_message',
  order: 30,
  feature: 'special_message',
  builder: (_, __, ___) => const _SpecialMessageBanner(),
);

class _SpecialMessageBanner extends StatelessWidget {
  const _SpecialMessageBanner();

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<bool>(
      valueListenable: SpecialMessageController().isShowing,
      builder: (context, isShow, _) {
        return isShow
            ? Padding(
                padding: EdgeInsets.only(top: AppSpace.xxxl.h, right: AppSpace.xxxl.w),
                child: SpecialMessageBanner(
                  sender: SpecialMessageController().senderData,
                ),
              )
            : const SizedBox();
      },
    );
  }
}

/// The refusal listener in the audio room's foreground.
final InternalSlot<List<Widget> Function(BuildContext, TickerProvider)>
    specialMessageRoomLayer =
    InternalSlot<List<Widget> Function(BuildContext, TickerProvider)>(
  id: 'special_message',
  order: 30,
  feature: 'special_message',
  builder: (context, vsync) => const [SpecialMessageRejectionListener()],
);

/// The special message: a part of the room (the broadcast has its
/// own). The switch in the message box, the paid send and the flying message,
/// which comes on the app-wide channel and flies over every screen,
/// except the message of a password or hidden room, which comes on that room's
/// own frame and stays inside it.
class SpecialMessageModule implements FeatureModule {
  @override
  void registerDependencies(GetIt di) {
    di.registerLazySingleton(() => SpecialMessageRemote(ApiClient(di())));
    SpecialMessages.provide(SpecialMessageImpl(() => di<SpecialMessageRemote>()));
    stripRenderers.register(specialMessageBannerSlot);
    realtimeEventHandlers.register(specialMessageRealtimeEvent);
    roomWireRoutes.register(specialMessageWireRoute);
    roomForegroundSlot.register(specialMessageRoomLayer);
  }

  @override
  Route<dynamic>? generateRoute(RouteSettings settings) => null;
}

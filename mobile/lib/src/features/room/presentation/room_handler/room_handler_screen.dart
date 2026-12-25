import 'package:general/src/components/id_look/id_view.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/features/room/room_params.dart';
import 'package:general/src/features/room/room_prefix_link_handler.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/room.dart';

class RoomHandlerScreen extends StatefulWidget {
  final String roomId;
  const RoomHandlerScreen({super.key, required this.roomId});

  @override
  State<RoomHandlerScreen> createState() => _RoomHandlerScreenState();
}

class _RoomHandlerScreenState extends State<RoomHandlerScreen> {
  /// This screen takes the answer of its own enter-room once. The room it opens asks the same bloc for a success again while this screen is still on
  /// its way out (a link entry is `isLocked`: the room screen re-emits the room it was given), and a second answer popped the room that had just
  /// opened and pushed it again: the first room screen was closed (it leaves the room on the server) after the second one had joined.
  bool _answered = false;

  @override
  void initState() {
    super.initState();

    final roomStateManager = di<RoomStateManager>();
    final targetRoomId = int.tryParse(widget.roomId);

    // Check if user is already in the same room (using RoomStateManager)
    if (roomStateManager.isInRoom &&
        roomStateManager.currentRoomId == targetRoomId) {
      // Audio room minimized — restore via UTD package
      final utdCtrl = RoomData.instance.utdController;
      if (utdCtrl != null && utdCtrl.minimize.isMinimizing) {
        WidgetsBinding.instance.addPostFrameCallback((_) {
          Navigator.pop(context);
          utdCtrl.minimize.restoreWithNavigator();
        });
        return;
      }
      // Video room minimized — restore via state manager
      if (roomStateManager.isMinimized) {
        WidgetsBinding.instance.addPostFrameCallback((_) {
          Navigator.pop(context);
        });
        return;
      }
      // Already in room full screen - just pop
      WidgetsBinding.instance.addPostFrameCallback((_) {
        Navigator.pop(context);
      });
      return;
    }

    // If in a different room, need to exit first (handled by RoomStateManager)
    if (roomStateManager.isInRoom &&
        roomStateManager.currentRoomId != targetRoomId) {
      WidgetsBinding.instance.addPostFrameCallback((_) async {
        // Exit the current room, then enter the target through the fetch-based
        // EnterRoomEvent flow below. That flow loads the room record (incl.
        // streamType), so the BlocListener routes live vs audio correctly —
        // building an empty RoomEntity here always resolved isLive=false and
        // sent live rooms to the audio screen.
        final navContext = SafeNavigator.context;
        if (navContext == null) return;
        await di<RoomStateManager>().exitRoomBounded(navContext);
        if (!mounted) return;
        di<RoomHandlerBloc>().add(
          EnterRoomEvent(
            context,
            isVip: 0,
            roomId: widget.roomId,
            roomPassword: "",
          ),
        );
      });
      return;
    }

    // Not in any room - proceed with entering
    di<RoomHandlerBloc>().add(
      EnterRoomEvent(
        context,
        isVip: 0,
        roomId: widget.roomId,
        roomPassword: "",
      ),
    );
  }

  @override
  void dispose() {
    RoomPrefixLinkHandler.entryScreenGone(widget.roomId);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return BlocListener<RoomHandlerBloc, RoomHandlerStates>(
      bloc: di<RoomHandlerBloc>(),
      listener: (context, state) {
        if (_answered) return;
        if (state is EnterRoomSuccesMessageState) {
          _answered = true;
          Navigator.pop(context);
          RoomData.instance.room = state.room;

          final navContext = SafeNavigator.context;
          if (navContext == null) return;
          // Through the manager, never straight to the navigator: this screen
          // READS isInRoom/currentRoomId above to decide what to do, and used
          // to push without ever setting them. See RoomStateManager.
          di<RoomStateManager>().pushRoomScreen(
            context: navContext,
            roomId: state.room.id ?? 0,
            isLive: state.room.streamType == "live",
            parameter: RoomParameter(
              roomId: state.room.id.toString(),
              ownerId: state.room.ownerId.toString(),
              myDataModel: MyDataModel.getInstance(),
              isLocked: true,
              fromDynamicLink: true,
              isHost: MyDataModel.getInstance().id == state.room.ownerId,
              isGame: false,
              specialIdImage: MyDataModel.getInstance().id == state.room.ownerId
                  ? IdViews.of(MyDataModel.getInstance().extras).image
                  : state.room.ownerSpecialId,
              imageColorEntity:
                  MyDataModel.getInstance().id == state.room.ownerId
                      ? MyDataModel.getInstance().imageColorEntity
                      : state.room.ownerImageColor,
            ),
          );
        } else if (state is EnterRoomErrorMessageState) {
          _answered = true;
          Navigator.pop(context);
          final navContext = SafeNavigator.context;
          if (state.needsPassword && navContext != null) {
            di<RoomStateManager>().askRoomPassword(navContext, roomId: widget.roomId, isLive: false);
            return;
          }
          AppToast.error(context, state.errorMessage);
        }
      },
      child: AppScaffold(
        showAppBar: false,
        backgroundColor: ColorManager.scaffoldBg,
        body: Center(
          child: SizedBox(
            height: 320.h,
            child: const AppLoading(color: PinnedColors.gold, size: 35),
          ),
        ),
      ),
    );
  }
}

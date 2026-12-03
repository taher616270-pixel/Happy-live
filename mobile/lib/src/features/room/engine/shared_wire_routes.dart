import 'package:general/src/features/room/room_scene.dart' show FrameSource;
import 'package:general/src/components/utd_stream/room_user_fields.dart';
import 'package:general/src/features/room/room_strings.dart';
import 'package:general/src/features/room/room_state_manager.dart';
import 'package:general/src/features/room/engine/room_chat_tabs.dart';
import 'package:general/src/features/room/engine/room_wire_keys.dart';
import 'package:general/src/features/room/engine/room_wire_routes.dart';
import 'package:general/src/components/utd_stream/user_entry_effect.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/auth_service.dart';

/// The realtime messages every room has, audio or live, handled the same way in
/// both: a room-level change that sends the viewer out, the chat filter row, a
/// user's entrance. They live here so the live stream
/// has them without the audio room; the audio room adds its own on top.
final List<RoomWireRoute> sharedRoomWireRoutes = [
  RoomWireRoute(
    id: 'room_core.state',
    feature: 'voice_rooms',
    types: const {'chatTabsEnabled', 'banRoom', 'deletedRoom'},
    // the backend's frames that close the room, and the owner's own switch of the chat filter row
    sources: const {'chatTabsEnabled': FrameSource.owner, 'banRoom': FrameSource.server, 'deletedRoom': FrameSource.server},
    create: (wire) => _SharedStateHandler(roomId: wire.roomId),
  ),
  RoomWireRoute(
    id: 'room_core.user',
    feature: 'voice_rooms',
    types: const {
      'userEntro',
      'unableToEnterRoom',
      'banDevice',
      'kickVisitorOut',
      'banAdmin',
    },
    // each of these kicks a person out of the room or the app: the backend's alone. `unableToEnterRoom` also takes the owner's or a server-named admin's
    // (this backend never sends it, so a device of the owner that does must keep working); `userEntro` is checked in its handler (the server's, or the
    // entering person's own).
    sources: const {
      'banDevice': FrameSource.server,
      'kickVisitorOut': FrameSource.server,
      'banAdmin': FrameSource.server,
      'unableToEnterRoom': FrameSource.moderator,
    },
    create: (wire) => _SharedUserHandler(userModelId: wire.userModelId),
  ),
];

/// Registers the shared routes. The audio room and the live stream each call it
/// when they start; registering again replaces the same ids.
void registerSharedRoomWireRoutes() {
  sharedRoomWireRoutes.forEach(roomWireRoutes.register);
}

class _SharedStateHandler implements RoomWireRouteHandler {
  _SharedStateHandler({required this.roomId});

  final String roomId;

  @override
  void updateTickerProvider(TickerProvider tickerProvider) {}

  @override
  void handle(CategorizedMessage msg, BuildContext? context) {
    final result = msg.payload;

    switch (msg.messageType) {
      // Owner shows/hides the chat filter row for everyone in the room.
      case "chatTabsEnabled":
        RoomChatTabs.enabled.value = result[messageContent]['value'] == true;
        break;

      case "banRoom":
        _handleBanRoom(result, context);
        break;

      case "deletedRoom":
        _handleDeletedRoom(result, context);
        break;
    }
  }

  Future<void> _handleBanRoom(
    Map<String, dynamic> result,
    BuildContext? context,
  ) async {
    if (result[messageContent]['roomId'].toString() == roomId &&
        context != null) {
      await di<RoomStateManager>().exitRoomBounded(context);
      WidgetsBinding.instance.addPostFrameCallback((_) {
        Navigator.popUntil(
            context, (route) => route.settings.name == Routes.layout);
      });
    }
  }


  Future<void> _handleDeletedRoom(
    Map<String, dynamic> result,
    BuildContext? context,
  ) async {
    if (context == null) return;
    // the deleted room is THIS room: a frame for another room does not close this one
    if (result[messageContent]?['roomId']?.toString() != roomId) return;
    await di<RoomStateManager>().exitRoomBounded(
      context,
      callback: () {
        Navigator.popUntil(
            context, (route) => route.settings.name == Routes.layout);
        AppToast.error(context, RoomStrings.roomDeleted.tr());
      },
    );
  }
}

class _SharedUserHandler implements RoomWireRouteHandler {
  _SharedUserHandler({required this.userModelId});

  final String userModelId;

  @override
  void updateTickerProvider(TickerProvider tickerProvider) {}

  @override
  void handle(CategorizedMessage msg, BuildContext? context) {
    final result = msg.payload;

    // an entrance is the server's, or the entering person's own (the id the room proved is the id the frame names): nobody enters for someone else
    if (msg.messageType == 'userEntro' &&
        !msg.fromServer &&
        msg.senderIdentity != (result[messageContent]?['userId']?.toString() ?? '')) {
      return;
    }

    switch (msg.messageType) {
      case 'userEntro':
        // Skip own entry - the entering user already triggers the animation
        // locally in onEnterRoomSuccess, so processing the broadcast would
        // duplicate the entry comment/animation.
        final entroSenderId =
            result[messageContent]?["userId"]?.toString() ?? '';
        if (entroSenderId.isEmpty || entroSenderId == userModelId) break;
        if (MyDataModel.getInstance().roomEffects?.showEntring ?? true) {
          UserEntryEffect.play(result);
        }
        break;

      case "unableToEnterRoom":
        _handleUnableToEnterRoom(result);
        break;

      case "banDevice":
        _handleBanDevice(result);
        break;

      case "kickVisitorOut":
        _handleKickVisitorOut(result, context);
        break;

      case "banAdmin":
        _handleBanAdmin(result, context);
        break;
    }
  }

  Future<void> _handleUnableToEnterRoom(Map<String, dynamic> result) async {
    if (result[messageContent]["user_id"].toString() ==
        MyDataModel.getInstance().id.toString()) {
      final navContext = SafeNavigator.context;
      if (navContext == null) return;
      await di<RoomStateManager>().exitRoomBounded(
        navContext,
        callback: () {
          SafeNavigator.pop();
        },
      );
    }
  }

  Future<void> _handleBanDevice(Map<String, dynamic> result) async {
    if (result[messageContent]["userId"].toString() ==
        MyDataModel.getInstance().id.toString()) {
      final navContext = SafeNavigator.context;
      if (navContext == null) return;
      await di<RoomStateManager>().exitRoomBounded(navContext);
      // Route through AuthService.clearToken() (single auth-teardown path) so the
      // persistent HTTP cache is purged on this forced logout, instead of
      // deleting TOKEN_KEY directly (which bypassed DioFactory.clearHttpCache()).
      AuthService().clearToken();
      WidgetsBinding.instance.addPostFrameCallback((_) {
        final content = result[messageContent];
        // The server ships the ban reason in Arabic and English only, and the
        // admin form lets either side be left blank. Arabic readers get the
        // Arabic text; every other locale gets English - the app's fallback
        // language - instead of the Arabic that four of the six locales cannot
        // read. An empty side falls back to the other, the same rule the admin
        // panel already applies to charge reasons.
        final reasonAr = content["reason_ar"]?.toString().trim() ?? "";
        final reasonEn = content["reason_en"]?.toString().trim() ?? "";
        final reason = Methods.getLang() == "ar"
            ? (reasonAr.isNotEmpty ? reasonAr : reasonEn)
            : (reasonEn.isNotEmpty ? reasonEn : reasonAr);
        final duration = RoomStrings.bannedForHours.tr(
          namedArgs: {"duration": content["duration"].toString()},
        );
        navKey.currentContext?.pushNamedAndRemoveUntil(
          Routes.welcome,
          // A ban, and it says so: intro used to render this text under a
          // hardcoded "Signed in from another device" title and then drop the
          // reason entirely, so the banned user learned neither fact.
          arguments: SessionEndNotice(
            SessionEndReason.banned,
            detail: reason.isEmpty ? duration : "$reason \n $duration",
          ),
        );
      });
    }
  }

  Future<void> _handleKickVisitorOut(
    Map<String, dynamic> result,
    BuildContext? context,
  ) async {
    if (context == null) return;
    if (MyDataModel.getInstance().id.toString() ==
        result[messageContent]['visitorId'].toString()) {
      await di<RoomStateManager>().exitRoomBounded(
        context,
        callback: () {
          Navigator.popUntil(
              context, (route) => route.settings.name == Routes.layout);
          AppToast.error(context, RoomStrings.kickedFromRoomForMinutes.tr(namedArgs: {'duration': result[messageContent]['duration'].toString()}));
        },
      );
    }
  }

  Future<void> _handleBanAdmin(
    Map<String, dynamic> result,
    BuildContext? context,
  ) async {
    if (context == null) return;
    if (MyDataModel.getInstance().id.toString() ==
        result[messageContent]['adminId'].toString()) {
      await di<RoomStateManager>().exitRoomBounded(
        context,
        callback: () {
          Navigator.popUntil(
              context, (route) => route.settings.name == Routes.layout);
          AppToast.error(context, RoomStrings.youAreRemovedFromRoomAdmins.tr());
        },
      );
    }
  }
}

import 'package:general/src/components/utd_stream/room_user_fields.dart' show RoomOwnedMyDataFields;
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/live_wire_handlers.dart' show liveFrameIsTheHosts;
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/engine/live_chat_tabs.dart';
import 'package:general/src/features/live/engine/live_wire_keys.dart';
import 'package:general/src/features/live/engine/live_wire_routes.dart';
import 'package:general/src/components/utd_stream/user_entry_effect.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/auth_service.dart';

/// The realtime messages every room has, audio or live, handled the same way in
/// both: a room-level change that sends the viewer out, the chat filter row, a
/// user's entrance. They live here so the live stream
/// has them without the audio room; the audio room adds its own on top.
final List<LiveWireRoute> sharedLiveWireRoutes = [
  LiveWireRoute(
    id: 'live.state',
    feature: 'live',
    types: const {'chatTabsEnabled', 'banRoom', 'deletedRoom'},
    create: (wire) => _SharedStateHandler(roomId: wire.roomId),
  ),
  LiveWireRoute(
    id: 'live.user',
    feature: 'live',
    types: const {
      'userEntro',
      'unableToEnterRoom',
      'banDevice',
      'kickVisitorOut',
      'banAdmin',
    },
    create: (wire) => _SharedUserHandler(userModelId: wire.userModelId),
  ),
];

/// The wire types only the server API may publish: each of them removes a person from the room (or from the app), so a frame
/// that a member published is dropped. (`chatTabsEnabled` is the owner's own client frame and stays outside.)
const Set<String> liveServerOnlyWireTypes = {
  'banRoom',
  'deletedRoom',
  'unableToEnterRoom',
  'banDevice',
  'kickVisitorOut',
  'banAdmin',
};

/// Registers the shared routes. The audio room and the live stream each call it
/// when they start; registering again replaces the same ids.
void registerSharedLiveWireRoutes() {
  sharedLiveWireRoutes.forEach(liveWireRoutes.register);
}

class _SharedStateHandler implements LiveWireRouteHandler {
  _SharedStateHandler({required this.roomId});

  final String roomId;

  @override
  void updateTickerProvider(TickerProvider tickerProvider) {}

  @override
  void handle(CategorizedMessage msg, BuildContext? context) {
    final result = msg.payload;
    // Any member may publish data: the frames that close the room are the server's alone.
    if (liveServerOnlyWireTypes.contains(msg.messageType) && !msg.fromServer) return;
    // the owner's own switch of the filter row: the host or the server, never a viewer
    if (msg.messageType == 'chatTabsEnabled' &&
        !liveFrameIsTheHosts(fromServer: msg.fromServer, senderId: msg.senderIdentity)) {
      return;
    }

    switch (msg.messageType) {
      // Owner shows/hides the chat filter row for everyone in the room.
      case "chatTabsEnabled":
        LiveChatTabs.enabled.value = result[messageContent]['value'] == true;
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
      await Places.call('room.exit', {'context': context});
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
    await Places.call('room.exit', {'context': context, 'callback': () {
        Navigator.popUntil(
            context, (route) => route.settings.name == Routes.layout);
        AppDialog.open(
          barrierDismissible: true,
          context: context,
          builder: (BuildContext context) {
            return Dialog(
              backgroundColor: ColorManager.transparent,
              elevation: 0,
              child: AnimatedOpacity(
                opacity: 1.0,
                duration: const Duration(milliseconds: 500),
                child: Container(
                  height: 50.h,
                  width: 200.w,
                  padding:
                      EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.xs.h),
                  decoration: BoxDecoration(
                    color: AppRole.danger,
                    borderRadius: BorderRadius.circular(AppRadius.sheet),
                  ),
                  child: Center(
                    child: Text(
                      LiveStrings.roomDeleted.tr(),
                      style: AppText.body(context, color: AppRole.textPrimary),
                    ),
                  ),
                ),
              ),
            );
          },
        );
      }});
  }
}

class _SharedUserHandler implements LiveWireRouteHandler {
  _SharedUserHandler({required this.userModelId});

  final String userModelId;

  @override
  void updateTickerProvider(TickerProvider tickerProvider) {}

  @override
  void handle(CategorizedMessage msg, BuildContext? context) {
    final result = msg.payload;
    // Any member may publish data: the frames that kick or log a person out are the server's alone.
    if (liveServerOnlyWireTypes.contains(msg.messageType) && !msg.fromServer) return;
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
      await Places.call('room.exit', {'context': navContext, 'callback': () {
          SafeNavigator.pop();
        }});
    }
  }

  Future<void> _handleBanDevice(Map<String, dynamic> result) async {
    if (result[messageContent]["userId"].toString() ==
        MyDataModel.getInstance().id.toString()) {
      final navContext = SafeNavigator.context;
      if (navContext == null) return;
      await Places.call('room.exit', {'context': navContext});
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
        final duration = LiveStrings.bannedForHours.tr(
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
      await Places.call('room.exit', {'context': context, 'callback': () {
          Navigator.popUntil(
              context, (route) => route.settings.name == Routes.layout);
          AppDialog.open(
            barrierDismissible: true,
            context: context,
            builder: (BuildContext context) {
              return Dialog(
                backgroundColor: ColorManager.transparent,
                elevation: 0,
                child: AnimatedOpacity(
                  opacity: 1.0,
                  duration: const Duration(milliseconds: 500),
                  child: Container(
                    height: 50.h,
                    width: 200.w,
                    padding: EdgeInsets.symmetric(
                        horizontal: 10.w, vertical: 5.h),
                    decoration: BoxDecoration(
                      color: AppRole.danger,
                      borderRadius: BorderRadius.circular(AppRadius.sheet),
                    ),
                    child: Center(
                      child: Text(
                        LiveStrings.kickedFromRoomForMinutes.tr(namedArgs: {
                          'duration':
                              result[messageContent]['duration'].toString(),
                        }),
                        style: AppText.body(context, color: AppRole.textPrimary),
                      ),
                    ),
                  ),
                ),
              );
            },
          );
        }});
    }
  }

  Future<void> _handleBanAdmin(
    Map<String, dynamic> result,
    BuildContext? context,
  ) async {
    if (context == null) return;
    if (MyDataModel.getInstance().id.toString() ==
        result[messageContent]['adminId'].toString()) {
      await Places.call('room.exit', {'context': context, 'callback': () {
          Navigator.popUntil(
              context, (route) => route.settings.name == Routes.layout);
          AppDialog.open(
            barrierDismissible: true,
            context: context,
            builder: (BuildContext context) {
              return Dialog(
                backgroundColor: ColorManager.transparent,
                elevation: 0,
                child: AnimatedOpacity(
                  opacity: 1.0,
                  duration: const Duration(milliseconds: 500),
                  child: Container(
                    height: 50.h,
                    width: 200.w,
                    padding: EdgeInsets.symmetric(
                        horizontal: 10.w, vertical: 5.h),
                    decoration: BoxDecoration(
                      color: AppRole.danger,
                      borderRadius: BorderRadius.circular(AppRadius.sheet),
                    ),
                    child: Center(
                      child: Text(
                        LiveStrings.youAreRemovedFromRoomAdmins.tr(),
                        style: AppText.body(context, color: AppRole.textPrimary),
                      ),
                    ),
                  ),
                ),
              );
            },
          );
        }});
    }
  }
}

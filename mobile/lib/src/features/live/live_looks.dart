import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/look.dart';
import 'package:general/src/components/utd_stream/user_in_room_model.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/features/live/presentation/profile/live_new_profile_body.dart';
import 'package:general/src/features/live/presentation/home/live_list_empty.dart';
import 'package:general/src/features/live/presentation/profile/live_profile_body.dart';

/// The two pages of the broadcast that can look more than one way, named as `feature.json`
/// declares them under `slots.theme_looks`.
const String kLiveControlsPoint = 'live.controls';
const String kLiveProfileCardPoint = 'live.profile_card';
const String kLiveListPoint = 'live.list';

/// How the broadcast's bottom bar and side column are drawn: the side column also carries the
/// room tools registered for it, and the chat pill and the gift button are pictures.
@immutable
class LiveControlsLook {
  const LiveControlsLook({this.sideTools = false, this.pictureIcons = false});

  final bool sideTools;
  final bool pictureIcons;

  static const LiveControlsLook classic = LiveControlsLook();
}

/// How the list of broadcasts (the body of the Live tab) is laid out: the side padding and the panel shown when
/// nobody is on air. A null field is the one the page that hosts the tab hands in (`HomeTabBodyArgs`); the card always comes from there.
@immutable
class LiveListLook {
  const LiveListLook({this.horizontalPadding, this.emptyState});

  final double? horizontalPadding;
  final WidgetBuilder? emptyState;

  static const LiveListLook classic = LiveListLook();
}

typedef LiveProfileBodyBuilder = Widget Function(
  BuildContext context, {
  required StreamModel roomData,
  required UserInRoomModel userData,
  required String userId,
  required bool isMyProfile,
});

Widget liveClassicProfileBody(BuildContext context,
        {required StreamModel roomData,
        required UserInRoomModel userData,
        required String userId,
        required bool isMyProfile}) =>
    LiveProfileBody(roomData: roomData, userData: userData, userId: userId, isMyProfile: isMyProfile);

Widget _pictureIconsProfile(BuildContext context,
        {required StreamModel roomData,
        required UserInRoomModel userData,
        required String userId,
        required bool isMyProfile}) =>
    LiveNewProfileBody(roomData: roomData, userData: userData, userId: userId, isMyProfile: isMyProfile);

/// Registers every look the broadcast draws; the default of each point stays in the screen.
void registerLiveLooks() {
  const controls = <String, LiveControlsLook>{
    'classic': LiveControlsLook.classic,
    'side_tools': LiveControlsLook(sideTools: true),
    'picture_icons': LiveControlsLook(pictureIcons: true),
  };
  controls.forEach((id, value) => lookRegistry
      .register(LookRegistration<LiveControlsLook>(point: kLiveControlsPoint, look: id, value: value)));
  const lists = <String, LiveListLook>{
    'classic': LiveListLook.classic,
    'list': LiveListLook(horizontalPadding: 10, emptyState: liveListEmptyList),
    'grid': LiveListLook(horizontalPadding: 16, emptyState: liveListEmptyGrid),
  };
  lists.forEach((id, value) =>
      lookRegistry.register(LookRegistration<LiveListLook>(point: kLiveListPoint, look: id, value: value)));
  lookRegistry.register(const LookRegistration<LiveProfileBodyBuilder>(
      point: kLiveProfileCardPoint, look: 'classic', value: liveClassicProfileBody));
  lookRegistry.register(const LookRegistration<LiveProfileBodyBuilder>(
      point: kLiveProfileCardPoint, look: 'picture_icons', value: _pictureIconsProfile));
}

/// Draws the broadcast's controls with the chosen look, again when the active theme changes.
class LiveControlsLookBuilder extends StatelessWidget {
  const LiveControlsLookBuilder({super.key, required this.builder});

  final Widget Function(BuildContext context, LiveControlsLook look) builder;

  @override
  Widget build(BuildContext context) => LookBuilder<LiveControlsLook>(
        point: kLiveControlsPoint,
        builder: (context, look) => builder(context, look ?? LiveControlsLook.classic),
      );
}

/// Draws the list of broadcasts with the chosen look, again when the active theme changes.
class LiveListLookBuilder extends StatelessWidget {
  const LiveListLookBuilder({super.key, required this.builder});

  final Widget Function(BuildContext context, LiveListLook look) builder;

  @override
  Widget build(BuildContext context) => LookBuilder<LiveListLook>(
        point: kLiveListPoint,
        builder: (context, look) => builder(context, look ?? LiveListLook.classic),
      );
}

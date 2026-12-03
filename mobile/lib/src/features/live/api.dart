library live_api;

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:utd_live_room_kit/utd_live_room_kit.dart' as live;
import 'package:utd_media_client/utd_media_client.dart'
    show TrackProcessor, VideoProcessorOptions;

/// The places other features fill while a broadcast is open, and what they get
/// told (the scene, the messages, the chat lines, the profile card rows); see
/// FEATURE.md "Places other features fill".
export 'package:general/src/features/live/engine/live_scene.dart';

/// Where things sit on the open broadcast's screen (the host's avatar and the
/// visitors bar), for an animation that flies to them.
export 'package:general/src/features/live/engine/live_targets.dart';

/// The exit panel a viewer opens and the visitors and ranking panels of the header: ports the audio room answers.
export 'package:general/src/features/live/engine/live_exit_ui.dart';
export 'package:general/src/features/live/engine/live_panels.dart';

/// The person panel and the role change of the open broadcast. The PK screen
/// opens the panel of a battling host through it.
export 'package:general/src/features/live/engine/live_user_profile.dart'
    show LiveUserProfilePort, LiveUserProfiles, LiveUserRoles;
export 'package:general/src/features/live/engine/models/stream_model.dart'
    show StreamModel;

/// The slices of the home's live lists (follow, trend, a country's) and how to draw one: see FEATURE.md "Slices of the live list".
export 'package:general/src/features/live/live_slice.dart' show LiveSlice, LiveSlices;
export 'package:general/src/features/live/presentation/home/live_stream_list.dart' show LiveStreamList;

/// What a button in the live room's bottom bar needs to know.
class LiveControlContext {
  const LiveControlContext({required this.controller, required this.isHost});

  final live.UTDRoomController controller;
  final bool isHost;
}

typedef LiveControlBuilder = Widget Function(
    BuildContext context, LiveControlContext live);

/// A button in the live room's bottom bar (the PK battle button of the `live_pk`
/// addon). The entry decides for itself whether it shows (host only, feature
/// flag) and returns an empty widget when not.
final liveControlSlot = InternalSlotPlace<LiveControlBuilder>(
  'live.control',
  parent: 'live',
);

/// The camera processor of a broadcast (the beauty filters of `live_beauty`).
/// The kit asks for a FRESH one for every capture: the media engine destroys
/// the processor on every track restart. [entitled] is the server-signed claim
/// of the stream token; false means a passthrough. Without an entry the camera
/// goes out as it is.
typedef LiveVideoProcessorFactory = TrackProcessor<VideoProcessorOptions>
    Function(bool entitled);

final liveVideoProcessorSlot = InternalSlotPlace<LiveVideoProcessorFactory>(
  'live.video_processor',
  parent: 'live',
);

/// A tool of the camera (beauty & filters): drawn in the host's pre-live composer
/// and in the "more" sheet next to flip camera, under the same rule (the local
/// camera is on). [onTap] gets a context that outlives the sheet it was tapped in.
class LiveTool {
  const LiveTool({required this.icon, required this.label, required this.onTap});

  final IconData icon;

  /// Already translated, read when the tool is drawn.
  final String Function() label;
  final void Function(BuildContext context) onTap;
}

final liveToolSlot = InternalSlotPlace<LiveTool>(
  'live.tool',
  parent: 'live',
);

/// The kit's PK configuration. Without an entry the kit has no PK at all (no
/// split screen, no score bar, no invite dialogs). The addon decides the look
/// (the share of the screen the panes take is [kPkPaneHeightFraction]).
typedef LivePkConfigBuilder = live.UTDPkConfig Function();

final livePkConfigSlot = InternalSlotPlace<LivePkConfigBuilder>(
  'live.pk_config',
  parent: 'live',
);

/// Things an addon keeps per broadcast let go when the live room tears down
/// (the camera processor is disposed, its figures are logged). Runs in the order of the entries.
final liveSessionEndSlot = InternalSlotPlace<void Function()>(
  'live.session_end',
  parent: 'live',
);

/// What a layer drawn over the live room needs to know about it.
class LiveMessageContext {
  const LiveMessageContext({
    required this.roomId,
    required this.ownerId,
    required this.isHost,
  });

  final String roomId;
  final String ownerId;
  final bool isHost;
}

typedef LiveMessageLayerBuilder = Widget Function(
    BuildContext context, LiveMessageContext room);

/// A layer over the chat of the live room (a paid message flying across the
/// stream, and whatever listener it needs to report a refused send). Drawn
/// above the foreground, below the entrance effects; an empty place draws
/// nothing.
final liveMessageLayerSlot = InternalSlotPlace<LiveMessageLayerBuilder>(
  'live.message_layer',
  parent: 'live',
);

/// What an add-on adds to the broadcast's message box (a paid-message switch).
/// [switchBuilder] is drawn above the text field; [active] says the add-on is
/// on right now (the box redraws with it); [hint] is the text shown in the
/// field while it is on; [onSend] runs for each message sent while it is on,
/// with the broadcast id; [onClose] runs when the box closes. Without an entry
/// the box has no extra row and sends plain chat lines.
class LiveComposerExtra {
  const LiveComposerExtra({
    required this.switchBuilder,
    required this.active,
    required this.hint,
    required this.onSend,
    this.onClose,
  });

  final Widget Function(BuildContext context) switchBuilder;
  final ValueListenable<bool> active;
  final ValueListenable<String> hint;
  final void Function(String streamId, String message) onSend;
  final void Function()? onClose;
}

final liveComposerSlot = InternalSlotPlace<LiveComposerExtra>(
  'live.composer',
  parent: 'live',
);

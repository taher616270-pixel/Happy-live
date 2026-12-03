import 'package:flutter/material.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/features/live/live_config.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/presentation/go_live_flow.dart';

/// Id of the action; a home header keys its own glyph for it by the same text.
const String liveStartActionId = 'start_live_broadcast';

/// Puts the host on air: leaves a room that is open or minimized (the room feature answers `room.exit`; with no room it just goes on), then starts
/// the stream and enters it. No question is asked: the audio room has its own button on its own page.
Future<void> startLiveFromHeader(BuildContext context) async {
  final answered = await Places.call('room.exit', {'context': context, 'callback': () => GoLiveFlow.startLive(context)});
  if (answered == null) await GoLiveFlow.startLive(context);
}

/// The home header's "go live" button of the broadcast page. A header draws it with its own glyph (it passes one for [liveStartActionId]); one that
/// passes none gets a camera. It is not drawn while the live feature is closed.
final HomeAction liveStartHomeAction = HomeAction(
  id: liveStartActionId,
  order: 10,
  feature: 'live',
  placement: HomeActionPlacement.pageHeader,
  iconKey: 'live.home.start_live_broadcast',
  builder: (context) {
    if (!liveEnabled.value) return const SizedBox.shrink();
    final style = HomeActionStyle.of(context);
    return MultiTapCard(
      onTap: () => startLiveFromHeader(context),
      child: style.glyph(
        liveStartActionId,
        (color, size) => Semantics(
          button: true,
          label: LiveStrings.goLive.tr(),
          excludeSemantics: true,
          child: Icon(Icons.videocam_rounded, color: color, size: size),
        ),
      ),
    );
  },
);

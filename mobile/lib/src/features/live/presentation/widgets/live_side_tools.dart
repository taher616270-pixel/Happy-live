import 'package:flutter/widgets.dart';
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/features/live/live_looks.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';

/// The room tools registered for the bar, drawn in the side column of the broadcast: only in the look of `live.controls` that
/// carries them (`side_tools`); the other looks draw nothing here.
class LiveSideTools extends StatelessWidget {
  const LiveSideTools({super.key, required this.streamId, required this.isHost});

  final String streamId;
  final bool isHost;

  @override
  Widget build(BuildContext context) => LiveControlsLookBuilder(
        builder: (context, look) => Column(
          children: [
            if (look.sideTools)
              for (final tool in liveTools.visible().where((t) => t.placement == LiveToolPlacement.bar))
                tool.builder(
                  context,
                  LiveSceneContext(
                    streamId: streamId,
                    ownerId: '${LiveRoomData.instance.roomOrNull?.ownerId ?? ''}',
                    isHost: isHost,
                    isLive: true,
                  ),
                ),
          ],
        ),
      );
}

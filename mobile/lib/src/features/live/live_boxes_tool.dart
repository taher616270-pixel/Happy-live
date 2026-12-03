import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/engine/live_scene.dart';
import 'package:general/src/features/live/live_strings.dart';

/// The live room shows the boxes of the stream: a tile in its tools sheet opens the box page of the lucky box with the stream's id (the
/// route argument `venue_id`), so the page lists the boxes thrown into this stream and throws new ones into it. The tile is drawn only
/// while the lucky box's own switch is open.
/// The route the lucky box registers for its box page; named here as a route constant (double quoted, like the other features' route classes)
/// so the guard that follows every push to a registered module can read it. The live feature does not import the lucky box.
abstract final class LiveBoxesRoutes {
  static const String hall = "/lucky-box/hall";
}
/// Owner decision 2026-12-01: the box shows inside the room, so the tile is registered by default (the flag stays only so a test can close it).
bool liveBoxesToolHidden = false;
const String liveBoxesVenueArgument = 'venue_id';
const String liveBoxesIcon = 'lib/src/features/lucky_box/assets/icons/ic_lucky_bag_small.webp';

void openLiveBoxes(BuildContext context, String streamId) {
  Navigator.pop(context);
  Navigator.pushNamed(context, LiveBoxesRoutes.hall, arguments: {liveBoxesVenueArgument: streamId});
}

final LiveStageTool liveBoxesTool = LiveStageTool(
  id: 'live_boxes',
  order: 40,
  feature: 'lucky_box',
  placement: LiveToolPlacement.sheet,
  builder: (context, room) => LiveBoxesTile(streamId: room.streamId),
);

/// The live module's one call: registers the tile unless the box is hidden.
void registerLiveBoxesToolIfShown() {
  if (!liveBoxesToolHidden) liveTools.register(liveBoxesTool);
}

class LiveBoxesTile extends StatelessWidget {
  const LiveBoxesTile({super.key, required this.streamId});

  final String streamId;

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      key: const ValueKey('live_boxes_tile'),
      onTap: () => openLiveBoxes(context, streamId),
      child: Container(
        padding: context.paddingAll(AppSpace.xs),
        margin: context.paddingOnly(top: AppSpace.xs),
        width: 90.w,
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Container(
              padding: context.paddingAll(AppSpace.sm),
              decoration: BoxDecoration(color: AppRole.onDark.withValues(alpha: 0.08), borderRadius: BorderRadius.circular(AppRadius.xl.r)),
              child: Image.asset(liveBoxesIcon, height: 35.h),
            ),
            AppSpace.xs.hBox,
            Text(
              LiveStrings.luckyBox.tr(),
              style: AppText.caption(context, color: AppRole.onDark),
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ],
        ),
      ),
    );
  }
}

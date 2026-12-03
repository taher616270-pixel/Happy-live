import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/engine/models/stream_model.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/live/presentation/live_room_data.dart';
import 'package:general/src/core/base/place_actions.dart';

/// TikTok-style "متابعة" pill — next to the broadcast card in the live header
/// and next to the host card in the stream details sheet.
///
/// Visible ONLY while the local user does NOT follow the host (state ships in
/// enter_room's `is_following_owner`) and is not the host. Tapping reuses the
/// EXISTING follow action (the `social.follow` place, answered by the social
/// feature) and animates the pill out. Without that feature nothing is drawn. Colored with the server-driven [AppRole.accent].
class LiveFollowHostButton extends StatelessWidget {
  /// Compact variant rendered INSIDE the broadcast card (smaller pill at the
  /// card's end edge — owner 2026-06-12). The details sheet keeps the default.
  final bool dense;

  const LiveFollowHostButton({super.key, this.dense = false});

  void _follow() {
    final ownerId = LiveRoomData.instance.roomOrNull?.ownerId;
    if (ownerId == null) return;
    PlaceActions.fire('social.follow', {
      'op': 'follow',
      'userId': '$ownerId',
      'relationType': 'profile',
    });
    // Optimistic hide + the one-per-session "followedLive" chat announcement —
    // on a network error the server state simply re-shows the pill on next entry.
    LiveRoomData.instance.noteHostFollowed(ownerId);
  }

  @override
  Widget build(BuildContext context) {
    if (!PlaceActions.available('social.follow')) return const SizedBox.shrink();
    return ValueListenableBuilder<bool>(
      valueListenable: LiveRoomData.instance.followsHost,
      builder: (context, follows, _) {
        final ownerId = LiveRoomData.instance.roomOrNull?.ownerId;
        final show = !follows &&
            ownerId != null &&
            MyDataModel.getInstance().id != ownerId;
        return AnimatedSize(
          duration: const Duration(milliseconds: 250),
          curve: Curves.easeOut,
          child: show
              ? Padding(
                  padding: dense
                      ? EdgeInsetsDirectional.only(end: AppSpace.sm.w)
                      : EdgeInsetsDirectional.only(start: AppSpace.sm.w),
                  child: AppButton(
                    label: LiveStrings.follow,
                    onPressed: _follow,
                    size: AppButtonSize.xs,
                    expand: false,
                  ),
                )
              : const SizedBox.shrink(),
        );
      },
    );
  }
}

/// Whether the viewer already follows the host, as the stream's answer carried it under `is_following_owner` (true when the
/// answer says nothing: the pill stays hidden until the state is known).
bool seededFollowState(StreamModel stream) {
  final value = stream.extras?['is_following_owner'];
  return value is bool ? value : true;
}

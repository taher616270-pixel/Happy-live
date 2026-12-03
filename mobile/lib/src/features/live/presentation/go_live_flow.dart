import 'package:general/src/components/id_look/id_view.dart';
import 'package:general/src/components/id_look/id_look_of_user.dart';
import 'package:general/src/features/live/live_config.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/features/live/data/live_room_api.dart';
import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/features/live/live_strings.dart';
import 'package:general/src/features/live/engine/live_engine_session.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/body_theme_background.dart';
import 'package:general/src/components/utd_stream/start_live_port.dart';

/// TikTok-style go-live entry.
///
/// The header camera icon (the room feature's) opens a SMALL chooser dialog (audio room / live
/// broadcast) instead of the old "start a show" page. Picking the broadcast
/// goes straight to the camera (the live room screen in host preview): no
/// create-room form - the stream is opened here with a default title the host
/// can edit on the pre-live screen.
class GoLiveFlow {
  /// Starts the user's live from a home screen that has no header button (the
  /// "no lives now" empty state); provided to the base as [StartLivePort].
  static Future<void> startFromHome(BuildContext context) =>
      startLive(context);

  /// The audio/live chooser the home header button opens (the header leaves a
  /// minimized room first); provided to the base through
  /// [StartLivePort.provideChooser].
  static Future<void> showChooser(BuildContext context) =>
      showStartDialog(context);

  GoLiveFlow._();

  static bool _creating = false;

  /// The small audio/live chooser.
  ///
  /// Shown as a POPOVER anchored to the tapped camera icon ([context] is the
  /// icon's build context): it scales/fades out of the icon itself instead of
  /// sliding a bottom sheet up from the far edge of the screen.
  static Future<void> showStartDialog(
    BuildContext context,
  ) {
    // Anchor geometry (global coordinates of the camera icon).
    final screen = MediaQuery.of(context).size;
    Offset anchor = Offset(16.w, kToolbarHeight + 24.h);
    Size anchorSize = Size.zero;
    final box = context.findRenderObject() as RenderBox?;
    if (box != null && box.hasSize) {
      anchor = box.localToGlobal(Offset.zero);
      anchorSize = box.size;
    }

    final popoverWidth = 250.w;
    final left = (anchor.dx + anchorSize.width / 2 - popoverWidth / 2)
        .clamp(AppSpace.lg.w, screen.width - popoverWidth - AppSpace.lg.w);
    final top = anchor.dy + anchorSize.height + 8.h;
    // Transform origin: the icon's center, expressed in the popover's space —
    // so the card visibly grows out of the icon.
    final originX =
        ((anchor.dx + anchorSize.width / 2 - left) / popoverWidth) * 2 - 1;

    return showGeneralDialog<void>(
      context: context,
      barrierDismissible: true,
      barrierLabel: '',
      barrierColor: AppRole.shadow(0.26),
      transitionDuration: const Duration(milliseconds: 200),
      transitionBuilder: (ctx, animation, _, child) {
        final curved =
            CurvedAnimation(parent: animation, curve: Curves.easeOutBack);
        return FadeTransition(
          opacity: animation,
          child: ScaleTransition(
            scale: curved,
            alignment: Alignment(originX, -1),
            child: child,
          ),
        );
      },
      pageBuilder: (dialogCtx, _, __) => Stack(
        children: [
          Positioned(
            left: left,
            top: top,
            width: popoverWidth,
            child: Material(
              color: Colors.transparent,
              child: Container(
                decoration: BoxDecoration(
                  borderRadius: BorderRadius.circular(AppRadius.lg.r),
                  // the dark look has no shadow to show the card: a 1dp edge does
                  border: Border.all(color: AppRole.border),
                  boxShadow: [
                    BoxShadow(
                      color: AppRole.shadow(0.35),
                      blurRadius: 18,
                      offset: const Offset(0, 6),
                    ),
                  ],
                ),
                // Same body theme background as the home (admin
                // color/gradient/image) instead of a hardcoded surface; the
                // choices sit on top of it. Clipped to the popup's rounded
                // corners so the theme respects the card shape.
                child: ClipRRect(
                  borderRadius: BorderRadius.circular(AppRadius.lg.r),
                  child: Stack(
                    children: [
                      const Positioned.fill(
              // Follows the app's own colours.
              //
              // It was pinned to the room gold under the rule that a ROOM is
              // theme-independent. This is not a room — it is the sheet that
              // asks which one to open, and it opens over the home page. The
              // owner saw gold on a theme with no gold in it and said so.
              child: BodyThemeBackground()),
                      Padding(
                        padding: EdgeInsets.all(AppSpace.md.w),
                        child: Row(
                          children: [
                            if (PlaceActions.isOn('room.audio'))
                              Expanded(
                                child: _ChoiceCard(
                                  icon: Icons.mic_rounded,
                                  // Owns an audio room -> "My Room"; else
                                  // "Audio Room".
                                  label: Places.flag('room.audio', 'hasOwned')
                                      ? LiveStrings.myRoom.tr()
                                      : LiveStrings.audioRoom.tr(),
                                  onTap: () {
                                    Navigator.pop(dialogCtx);
                                    Places.read<Future<void> Function(BuildContext)>('room.audio', 'enterOwned')?.call(context);
                                  },
                                ),
                              ),
                            if (PlaceActions.isOn('room.audio') &&
                                liveEnabled.value)
                              AppSpace.md.wBox,
                            if (liveEnabled.value)
                              Expanded(
                                child: _ChoiceCard(
                                  icon: Icons.videocam_rounded,
                                  // Always reads "Go Live" regardless of
                                  // ownership; tapping enters/creates the live.
                                  label: LiveStrings.goLive.tr(),
                                  onTap: () {
                                    Navigator.pop(dialogCtx);
                                    startLive(context);
                                  },
                                ),
                              ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  /// Starts the host's stream (`POST live/streams`: one per host, so a stream already open comes back as it is) and enters it.
  /// The title is the host's name; he edits it on the pre-live screen.
  static Future<void> startLive(BuildContext context) async {
    if (_creating) return;
    _creating = true;
    final me = MyDataModel.getInstance();
    final defaultTitle = (me.name?.trim().isNotEmpty ?? false)
        ? LiveStrings.defaultLiveTitleWithName
            .tr(namedArgs: {'name': me.name ?? ''})
        : LiveStrings.live.tr();
    try {
      final result = await di<LiveRoomApi>().start(title: defaultTitle);
      result.fold(
        (failure) {
          if (context.mounted) {
            AppToast.error(context, NetworkExceptions.getErrorMessage(failure));
          }
        },
        (success) {
          final stream = success.data;
          if (stream == null || !context.mounted) return;
          // The screen opens before enter-room answers: the stream we just started is its first room.
          LiveEngineSession.instance.room = stream;
          _enterLive(context, id: stream.streamId, name: stream.title, cover: stream.cover);
        },
      );
    } finally {
      _creating = false;
    }
  }

  static void _enterLive(
    BuildContext context, {
    required int? id,
    String? name,
    String? cover,
    String? background,
    String? mode,
    String? giftPrice,
  }) {
    final me = MyDataModel.getInstance();
    Places.call('room.enter', {'context': context, 'room': <String, Object?>{'ownerId': me.id, 'id': id, 'name': name, 'cover': cover, 'roomBackground': background, 'mode': mode, 'uidOwnerRoom': me.uidText, 'giftPrice': giftPrice, 'ownerSpecialId': IdViews.of(me.extras).image, 'ownerImageColor': me.imageColorEntity, 'streamType': "live", 'isLive': true}, 'isLive': true});
  }
}

class _ChoiceCard extends StatelessWidget {
  final IconData icon;
  final String label;
  final VoidCallback onTap;

  const _ChoiceCard({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(AppRadius.lg.r),
      child: Container(
        padding: EdgeInsets.symmetric(vertical: AppSpace.xl.h),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(AppRadius.lg.r),
          // Both choices weigh the same, so both are the filled accent (the admin primary, with a darker shade for depth).
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: [
              ColorManager.primary,
              Color.lerp(ColorManager.primary, AppRole.coverBlack, 0.30) ?? ColorManager.primary,
            ],
          ),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            // The card is filled with the admin primary, so its content uses
            // the panel's on-primary text color (same pairing as AppButton.solid).
            Icon(
              icon,
              color: AppRole.onAccent,
              size: 32.sp,
            ),
            AppSpace.sm.hBox,
            TextWidget(
              label,
              style: context.bodyMedium.w600.colorExt(AppRole.onAccent),
            ),
          ],
        ),
      ),
    );
  }
}

import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/multi_tap_card.dart';
import 'package:general/src/core/base/animated_asset_renderers.dart';
import 'package:general/src/features/animated_media/animated_kind.dart';
import 'package:general/src/core/entities/user_entity.dart';
import 'package:general/src/features/room/special_message/presentation/special_message_controller.dart';
import 'package:general/src/features/room/room.dart';
import 'dart:ui' as ui;

class SpecialMessageBanner extends StatefulWidget {
  final UserEntity? sender;

  const SpecialMessageBanner({
    super.key,
    this.sender,
  });

  @override
  State<SpecialMessageBanner> createState() => _SpecialMessageBannerState();
}

class _SpecialMessageBannerState extends State<SpecialMessageBanner>
    with TickerProviderStateMixin {
  /// The frame of the picture and the close button: the banner's artwork is the same in both looks.
  static const Color _ink = ColorManager.white;

  AnimationController? flightController;
  Animation<Offset>? offsetAnimation;

  @override
  void initState() {
    super.initState();

    flightController = AnimationController(
      duration: const Duration(milliseconds: 500),
      vsync: this,
    );

    offsetAnimation = Tween<Offset>(
      begin: const Offset(1.0, 0.0),
      end: const Offset(0.0, 0.0),
    ).animate(CurvedAnimation(
      parent: flightController!,
      curve: Curves.easeOut,
    ));

    // Run slide-in
    flightController?.forward();
  }

  void _close() {
    if (mounted) {
      flightController?.reverse().then((_) {
        SpecialMessageController().close();
      });
    }
  }

  @override
  void dispose() {
    flightController?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Directionality(
      textDirection: ui.TextDirection.ltr,
      child: SlideTransition(
        position: offsetAnimation!,
        child: MultiTapCard(
          onTap: () async {
            final navContext = SafeNavigator.context;
            if (navContext == null) return;
            // a room that may not be announced came without its card: there is nowhere to go
            if (SpecialMessageController().roomData == null) return;
            if (Places.flag('room.stage', 'inRoom') &&
                SpecialMessageController().roomData?['id'] ==
                    RoomData.instance.room.id) {
              // Already in the same room: restore it if minimized, otherwise
              // leave it alone. Same hand-rolled copy as the lucky banner and
              // the shared-room card had.
              Places.call('room.reopen', {'context': navContext});
              return;
            }

            final bannerRoom =
                SpecialMessageController().roomData ?? const <String, Object?>{};
            // Payload carries room_type ('audio' | 'live') in roomType;
            // streamType is kept as a secondary signal for older payloads.
            final isLive = ((bannerRoom['roomType'] as String?) ?? '').contains('live') ||
                bannerRoom['streamType'] == "live";

            await Places.read<Future<void> Function(BuildContext, String?, bool, VoidCallback)>('room.stage', 'confirmDestination')?.call(
              navContext,
              (bannerRoom['name'] as String?)?.toString(),
              isLive,
              () {
                if (Places.flag('room.stage', 'inRoom') &&
                    !Places.flag('room.stage', 'minimized')) {
                  SafeNavigator.context?.popRoute();
                }

                final tapContext = SafeNavigator.context;
                if (tapContext == null) return;
                Places.call('room.enter', {'context': tapContext, 'room': bannerRoom, 'isLive': isLive});
              },
            );
          },
          child: SizedBox(
            height: 45.h,
            child: Stack(
              children: [
                AnimatedAsset(
                  kind: AnimatedKind.svga,
                  request: AnimatedAssetRequest(
                    // The packaged SVGA is served by the server (materialized
                    // at boot from deploy/voice-rooms-binaries): the push
                    // route is text-only, so it cannot ship as an app asset.
                    url: '${EndPoints.domainURL}/images/special_message.svga',
                    fit: BoxFit.cover,
                    width: ScreenUtil().screenWidth,
                    pauseWhenHidden: true,
                  ),
                ),
                Row(
                  children: [
                    // User Image
                    Padding(
                      padding: const EdgeInsets.only(right: AppSpace.sm),
                      child: Container(
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          border: Border.all(
                            color: _ink,
                            width: 1,
                          ),
                        ),
                        child: UserImage(
                          shape: AvatarShape.person,
                          overlaySize: 0,
                          imageSize: 30,
                          borderRadius: BorderRadius.circular(AppRadius.full),
                          displayName:
                              SpecialMessageController().senderData?.name ?? '',
                          image: SpecialMessageController()
                                  .senderData
                                  ?.profile
                                  ?.image ??
                              "",
                        ),
                      ),
                    ),

                    Expanded(
                      child: SpecialMessageText(
                        senderName:
                            SpecialMessageController().senderData?.name ?? '',
                        message: SpecialMessageController().message,
                      ),
                    ),

                    // Close Button
                    IconButton.outlined(
                      onPressed: _close,
                      style: IconButton.styleFrom(
                          padding: context.paddingZero(),
                          minimumSize: Size(27.5.w, 27.5.h),
                          side: const BorderSide(color: _ink)),
                      icon: const Icon(Icons.close,
                          color: _ink, size: 20),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Direction of a banner message from its own content: the first strong
/// character decides (an Arabic message is RTL, an English one LTR, digits and
/// emoji in front do not count). The banner chrome stays LTR, the text does not.
ui.TextDirection specialMessageDirection(String text) {
  for (final rune in text.runes) {
    final isRtlLetter = (rune >= 0x0590 && rune <= 0x08FF) ||
        (rune >= 0xFB1D && rune <= 0xFDFF) ||
        (rune >= 0xFE70 && rune <= 0xFEFF) ||
        (rune >= 0x10800 && rune <= 0x10FFF) ||
        (rune >= 0x1E800 && rune <= 0x1EFFF);
    if (isRtlLetter && _letter.hasMatch(String.fromCharCode(rune))) {
      return ui.TextDirection.rtl;
    }
    if (_letter.hasMatch(String.fromCharCode(rune))) {
      return ui.TextDirection.ltr;
    }
  }
  return ui.TextDirection.ltr;
}

final RegExp _letter = RegExp(r'\p{L}', unicode: true);

/// The sender name and the scrolling message of the special message.
///
/// The name is wrapped in Unicode first-strong isolates so an Arabic name next
/// to an English message (or the reverse) neither reorders the ": " nor leaks
/// its direction into the message.
class SpecialMessageText extends StatelessWidget {
  const SpecialMessageText({
    required this.senderName,
    required this.message,
    super.key,
  });

  final String senderName;
  final String message;

  @override
  Widget build(BuildContext context) {
    final style = context.bodyMedium
        .size(15)
        .w600
        .colorExt(PinnedColors.textPrimary)
        .copyWith(decoration: TextDecoration.none);
    return Row(
      children: [
        Text(
          '${entranceIsolatedName(senderName)}: ',
          key: const Key('special_message_name'),
          style: style.size(14),
        ),
        Expanded(
          child: TextScroll(
            message,
            key: const Key('special_message_text'),
            textDirection: specialMessageDirection(message),
            mode: TextScrollMode.endless,
            velocity: const Velocity(pixelsPerSecond: Offset(70, 0)),
            delayBefore: const Duration(milliseconds: 500),
            pauseBetween: const Duration(seconds: 1),
            style: style,
          ),
        ),
      ],
    );
  }
}

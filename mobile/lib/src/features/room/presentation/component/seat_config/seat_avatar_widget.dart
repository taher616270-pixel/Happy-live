import 'package:general/src/features/room/room_assets.dart';
import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';

import 'package:general/src/features/room/engine/participant_avatar.dart';
import 'dart:math' as math;

import 'package:avatar_glow/avatar_glow.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/animated_media/widgets/cache_alpha_widget.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_role_mark.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_room_spec.dart';
import 'package:general/src/features/room/app_room_spec.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/animated_media/asset_kind.dart';
import 'package:general/src/features/animated_media/widgets/cache_pag_widget.dart';
import 'package:general/src/features/animated_media/widgets/cache_svga_widget.dart';

class SeatAvatarWidget extends StatelessWidget {
  final String userId;
  final Map<String, String> attributes;

  /// The FULL seat slot size, in device-real px, supplied by the audio-room kit
  /// — the same value the empty/locked builders receive. The avatar diameter and
  /// every sub-element are derived from it via [SeatMetrics], so the occupied,
  /// empty and locked seats share one size source and stay identical in every
  /// mode and on every device.
  final double size;

  /// `null` ⇒ [seatRoomSpec], the live variant's room look.
  final AppRoomSpec? roomSpec;

  const SeatAvatarWidget({
    super.key,
    required this.userId,
    this.attributes = const {},
    required this.size,
    this.roomSpec,
  });

  @override
  Widget build(BuildContext context) {
    final int id = int.tryParse(userId) ?? 0;

    final look = roomSpec == null ? roomSeatLookNow() : null;
    if (look != null) return look.occupied(context, userId: userId, attributes: attributes);

    // All data comes from backend metadata (attributes) — no local cache.
    final String resolvedImage = participantAvatar(attributes, userId);
    final frameLook = participantFrameLook(attributes, userId);
    final String? frame = frameLook?.url;
    final String? frameType = frameLook?.type;
    final String displayName = attributes['name'] ?? "";
    final String colorName = UTDAttributeKeys.readNameColor(attributes) ?? '';

    final spec = roomSpec ?? seatRoomSpec();
    final stacked = spec.seatNameThenCharisma;
    // The box the seat is really laid out in. The kit hands [size], but an art
    // mode may squeeze the slot (cinema draws it at 65%) or stretch it
    // (couples is 15% taller). The seat is sized from the box's short side
    // when that is smaller than [size], so the face, frame and name keep their
    // proportions instead of being clipped to the box, and every label and
    // badge is placed from the face's real edges in that box.
    Widget layout() => LayoutBuilder(
      builder: (context, constraints) {
        final boxW = constraints.hasBoundedWidth ? constraints.maxWidth : size;
        final boxH =
            constraints.hasBoundedHeight ? constraints.maxHeight : size;
        final slot = math.min(size, math.min(boxW, boxH));
        final m = SeatMetrics.forRoomSeat(slot, scale: spec.seatScale);
        final double avatarSize = m.avatar;

        // The initials circle is ALWAYS rendered as the base layer, with the
        // photo painted over it once loaded. An occupied seat whose occupant
        // arrived with empty metadata (reconnect race) or whose avatar URL
        // hangs used to render nothing at all — an invisible
        // seat.
        final Widget avatarImage = Stack(
          alignment: Alignment.center,
          children: [
            InitialsAvatar(name: displayName, size: avatarSize),
            if (resolvedImage.isNotEmpty)
              ImageViewWidget(
                url: resolvedImage,
                boxFit: BoxFit.cover,
                width: avatarSize,
                height: avatarSize,
                shape: BoxShape.circle,
                // Transparent while loading so the initials base shows
                // through instead of an invisible/shimmer slot on the dark
                // room background.
                isStopLoadingAndError: false,
                // Avatar context: a failing URL falls back to initials, not
                // the logo.
                displayName: displayName,
              ),
          ],
        );

        final faceTop = (boxH - avatarSize) / 2;
        final faceSide = (boxW - avatarSize) / 2;
        final bool framed = frame != null;
        final labelTop = faceTop + avatarSize + m.nameGapFor(party: spec.seatRoles, framed: framed);

        final nameStyle = context.bodyMedium
            .copyWith(
              fontSize: m.nameFont + spec.seatNameFontStep,
              height: SeatMetrics.nameLineHeight,
              // Readable on light seat art too (the couples sofa).
              shadows: [
                Shadow(color: ColorManager.black.withValues(alpha: 0.9), blurRadius: 1),
                Shadow(color: ColorManager.black.withValues(alpha: 0.7), blurRadius: 4),
              ],
            )
            .w600
            .colorExt(
              // كان ناقص: int.parse الخام بيرمي FormatException على
              // لون فاسد من اللوحة ويكسر رسم المقعد. safeHexColor هو
              // المسار الموحّد وبيرجّع null بدل ما يرمي.
              Methods.safeHexColor(colorName) ?? ColorManager.onDark,
            );
        // The party seat's mark beside the name, in the same line: the owner's house, an admin's person. The name is cut to what the mark leaves, the mark never.
        final role = spec.seatRoles ? seatRoleOf(userId) : null;
        final markSize = math.min(SeatMetrics.partyLineHeight - 2, math.max(12.0, m.nameFont + spec.seatNameFontStep + 2));
        final markGap = markSize * 0.22;
        final double lineWidth = math.min(m.nameMaxWidth, boxW);
        final Widget namePill = SeatNamePill(
          name: displayName,
          style: nameStyle,
          maxWidth: role == null ? lineWidth : lineWidth - markSize - markGap,
          textDirection: Directionality.of(context),
          centered: role == null,
          ellipsis: spec.seatRoles,
        );
        final Widget nameRow = role == null
            ? namePill
            : Row(
                mainAxisSize: MainAxisSize.min,
                children: [
                  SeatRoleMark(role: role, size: markSize),
                  SizedBox(width: markGap),
                  Flexible(child: namePill),
                ],
              );
        // the party line is 16 dp for every seat, with or without a mark, so the capsule under it is at the same height on every seat of a row
        final Widget name = spec.seatRoles ? SizedBox(key: const ValueKey('seatNameLine'), height: SeatMetrics.partyLineHeight, child: Center(child: nameRow)) : nameRow;

        // A seat that draws no name (the cinema's one row) still says who sits on it to a screen reader: no tooltip, only the label.
        final seat = SizedBox(
          width: boxW,
          height: boxH,
          child: Stack(
            clipBehavior: Clip.none,
            alignment: Alignment.center,
            children: [
              // ================== Avatar Image with Glow ==================
              Center(
                child: _SpeakingGlow(
                  userId: userId,
                  attributes: attributes,
                  avatarSize: avatarSize,
                  child: avatarImage,
                ),
              ),

              // ================== Frame ==================
              if (frame != null)
                SeatFrameBox(
                  boxWidth: boxW,
                  boxHeight: boxH,
                  frame: m.frame,
                  child: buildFrameWidget(
                    frame: frame,
                    frameType: frameType,
                    id: id,
                    width: m.frame,
                    height: m.frame,
                  ),
                ),

              // ================== Name + Charisma ==================
              if (stacked)
                // Avatar → name → charisma, top to bottom, hanging under the avatar.
                Positioned(
                  top: labelTop,
                  left: 0,
                  right: 0,
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (displayName.isNotEmpty && spec.showSeatNames) ...[name, const SizedBox(height: SeatMetrics.nameBadgeGap)],
                      _SeatBadges(userId: userId, avatarSize: avatarSize, stacked: true, party: spec.seatRoles),
                    ],
                  ),
                )
              else ...[
                // Charisma sits on the face's lower edge; the name hangs under the
                // face, so the two can never cover each other.
                Positioned(
                  bottom: faceTop,
                  left: 0,
                  right: 0,
                  child: Center(
                    child: _SeatBadges(userId: userId, avatarSize: avatarSize, stacked: false, party: spec.seatRoles),
                  ),
                ),
                if (displayName.isNotEmpty && spec.showSeatNames)
                  Positioned(top: labelTop, left: 0, right: 0, child: name),
              ],

              // ================== Mic State (on the avatar's edge) ==================
              // Never on the name: bottom-right of the face in the stacked look,
              // top-right in the base look, where the charisma badge holds the
              // face's lower edge.
              if (userId.isNotEmpty)
                _MicState(
                  imageSize: avatarSize,
                  userId: userId,
                  vInset: faceTop,
                  hInset: faceSide,
                  atTop: !stacked,
                  party: spec.seatRoles,
                ),

              // ================== Layers addons put over the avatar (a shown emoji) ==================
              for (final layer in roomSeatOverlaySlot.visible())
                layer.builder(
                  context,
                  RoomSeatContext(userId: userId, avatarSize: avatarSize, stacked: stacked),
                ),
            ],
          ),
        );
        return !spec.showSeatNames && displayName.isNotEmpty ? Semantics(label: displayName, container: true, child: seat) : seat;
      },
    );
    // The mark beside the name follows the room's roles (an admin made or removed while the person sits).
    return spec.seatRoles
        ? ValueListenableBuilder<int>(valueListenable: RoomData.instance.roleVersion, builder: (_, __, ___) => layout())
        : layout();
  }

  /// The animation ringing a seated user's avatar, by frame type.
  @visibleForTesting
  static Widget buildFrameWidget({
    required String frame,
    required String? frameType,
    required int id,
    required double width,
    required double height,
  }) {
    if (frameType == "svga") {
      return CacheSvgaWidget(
        key: ValueKey("frame_$id"),
        url: frame,
        width: width,
        height: height,
        boxFit: BoxFit.fill,
        pauseWhenHidden: true,
      );
    } else if (assetKindOf(frameType, url: frame) == AssetKind.pag) {
      return CachePagWidget(
        key: ValueKey("frame_$id"),
        url: frame,
        width: width,
        height: height,
      );
    } else if (frameType == "alpha") {
      return CacheAlphaWidget(
        url: frame,
        width: width,
        height: height,
        isLoop: true,
        pauseWhenHidden: true,
      );
    } else {
      return ImageViewWidget(
        key: ValueKey("frame_$id"),
        url: frame,
        skipLoadingPlaceholder: true,
        width: width,
        height: height,
        shape: BoxShape.circle,
        boxFit: BoxFit.fill,
      );
    }
  }
}

/// The seat's name on a dark translucent pill. The frame art hangs past the
/// photo (the ribbon of VIP1 reaches 0.24 of the photo below it) and the grid
/// leaves no room to push the name clear of it, so the pill keeps the name
/// readable over the ribbon. It hugs the text and never exceeds
/// [maxWidth]; a longer name scrolls inside it.
class SeatNamePill extends StatelessWidget {
  /// Black at 45%: dark enough for white text over the gold ribbon, light
  /// enough to keep the room background visible.
  static final Color fill = ColorManager.black.withValues(alpha: 0.45);

  final String name;
  final TextStyle style;
  final double maxWidth;
  final TextDirection textDirection;

  /// `false` when the pill is one item of a row (beside the role mark): it then takes what its text needs, not the row's width.
  final bool centered;

  /// A name longer than the pill ends in an ellipsis (the party seat) instead of scrolling inside it (the other looks).
  final bool ellipsis;

  const SeatNamePill({
    super.key,
    required this.name,
    required this.style,
    required this.maxWidth,
    required this.textDirection,
    this.centered = true,
    this.ellipsis = false,
  });

  @override
  Widget build(BuildContext context) {
    final fontSize = style.fontSize ?? 10;
    final padH = fontSize * 0.5;
    // The name is read in its own direction (a Latin name in an Arabic app runs left to right, an Arabic one right to left), so the dots of a cut name
    // stand at the end of the name; a name with no letter of its own (digits) follows the screen.
    final direction = Bidi.hasAnyRtl(name) || Bidi.hasAnyLtr(name) ? (Bidi.detectRtlDirectionality(name) ? TextDirection.rtl : TextDirection.ltr) : textDirection;
    final painter = TextPainter(
      text: TextSpan(text: name, style: style),
      textDirection: direction,
      maxLines: 1,
    )..layout();
    final textWidth = math.min(painter.width.ceilToDouble() + 1, maxWidth - 2 * padH);
    final overflowsPill = painter.width.ceilToDouble() + 1 > maxWidth - 2 * padH;
    painter.dispose();
    final overflows = overflowsPill;
    final pill = DecoratedBox(
      decoration: ShapeDecoration(color: fill, shape: const StadiumBorder()),
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: padH),
        child: SizedBox(
          width: textWidth,
          child: ellipsis && overflows
              ? Text(name, key: const ValueKey('seatNameEllipsis'), textDirection: direction, maxLines: 1, overflow: TextOverflow.ellipsis, softWrap: false, textAlign: TextAlign.center, style: style)
              : TextScroll(
                  name,
                  velocity: const Velocity(pixelsPerSecond: Offset(50, 0)),
                  pauseBetween: const Duration(milliseconds: 1000),
                  textAlign: TextAlign.center,
                  style: style,
                ),
        ),
      ),
    );
    return centered ? Center(child: pill) : pill;
  }
}

/// Places the frame art centred on the seat at its full [frame] size. The frame
/// is wider than the seat box (the photo is 0.62-0.7 of the slot, the frame
/// 1.73x the photo), and a plain child of the seat's Stack gets the box as its
/// maximum, which silently shrank the frame back to the box and left the photo
/// peeking out of the ring. A Positioned with a size is tight, so the
/// frame keeps its size and overflows the box symmetrically.
class SeatFrameBox extends StatelessWidget {
  final double boxWidth;
  final double boxHeight;
  final double frame;
  final Widget child;

  const SeatFrameBox({
    super.key,
    required this.boxWidth,
    required this.boxHeight,
    required this.frame,
    required this.child,
  });

  @override
  Widget build(BuildContext context) {
    return Positioned(
      left: (boxWidth - frame) / 2,
      top: (boxHeight - frame) / 2,
      width: frame,
      height: frame,
      child: child,
    );
  }
}

// ================== Speaking Glow ==================
class _SpeakingGlow extends StatelessWidget {
  final String userId;
  final Map<String, String> attributes;
  final double avatarSize;
  final Widget child;

  const _SpeakingGlow({
    required this.userId,
    required this.attributes,
    required this.avatarSize,
    required this.child,
  });

  @override
  Widget build(BuildContext context) {
    if (userId.isEmpty) return child;
    if (AgoraConfig.isConfigured) {
      return SeatSpeakingGlow(
        userId: userId,
        attributes: attributes,
        avatarSize: avatarSize,
        speakers: AgoraRoomController.instance.activeSpeakers,
        muted: AgoraRoomController.instance.mutedParticipants,
        child: child,
      );
    }
    final controller = RoomData.instance.utdController;
    if (controller == null) {
      return child;
    }
    return SeatSpeakingGlow(
      userId: userId,
      attributes: attributes,
      avatarSize: avatarSize,
      speakers: controller.activeSpeakers,
      muted: controller.mutedParticipants,
      child: child,
    );
  }
}

/// What a seat shows while its occupant speaks: the green ring around the avatar.
class SeatSpeakingGlow extends StatelessWidget {
  final String userId;
  final Map<String, String> attributes;
  final double avatarSize;
  final ValueListenable<Set<String>> speakers;
  final ValueListenable<Set<String>> muted;
  final Widget child;

  const SeatSpeakingGlow({
    super.key,
    required this.userId,
    required this.attributes,
    required this.avatarSize,
    required this.speakers,
    required this.muted,
    required this.child,
  });

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<Set<String>>(
      valueListenable: speakers,
      builder: (context, speaking, _) => ValueListenableBuilder<Set<String>>(
        valueListenable: muted,
        builder: (context, mutedNow, _) {
          final isSpeaking = speaking.contains(userId) && !mutedNow.contains(userId);
          return AvatarGlow(
            animate: isSpeaking,
            glowColor: Colors.greenAccent,
            glowRadiusFactor: 0.3,
            duration: const Duration(milliseconds: 1000),
            child: child,
          );
        },
      ),
    );
  }
}

// ================== Mic STATE ==================
class _MicState extends StatelessWidget {
  final double imageSize;
  final String userId;

  /// Distance from the box's top/bottom and right edges to the face.
  final double vInset;
  final double hInset;

  /// `true` pins the badge to the avatar's top-right corner, `false` to its
  /// bottom-right.
  final bool atTop;

  /// The party seat draws the mute as a red disc with a white crossed mic (the Stream kit's), not the white disc.
  final bool party;

  const _MicState({
    required this.imageSize,
    required this.userId,
    required this.vInset,
    required this.hInset,
    required this.atTop,
    this.party = false,
  });

  @override
  Widget build(BuildContext context) {
    final mutedListenable = AgoraConfig.isConfigured
        ? AgoraRoomController.instance.mutedParticipants
        : RoomData.instance.utdController?.mutedParticipants;
    if (mutedListenable == null) return const SizedBox();

    final m = SeatMetrics.forAvatar(imageSize);
    final disc = party ? m.partyMicCircle : m.micCircle;
    return ValueListenableBuilder<Set<String>>(
      valueListenable: mutedListenable,
      builder: (context, muted, _) {
        final isMuted = muted.contains(userId);
        if (!isMuted) return const SizedBox();

        return Positioned(
          top: atTop ? vInset : null,
          bottom: atTop ? null : vInset,
          right: hInset,
          child: Container(
            width: disc,
            height: disc,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: party ? SeatRoleColors.muteDisc : ColorManager.onDark,
              shape: BoxShape.circle,
              border: party ? Border.all(color: ColorManager.black.withValues(alpha: 0.6), width: 1.5) : null,
              boxShadow: [
                BoxShadow(
                  color: ColorManager.black.withValues(alpha: 0.2),
                  blurRadius: 2,
                  offset: const Offset(0, 1),
                ),
              ],
            ),
            child: Image.asset(
              RoomAssets.muteUser,
              color: party ? ColorManager.onDark : ColorManager.redIcons,
              width: disc * 0.6,
              height: disc * 0.6,
              fit: BoxFit.contain,
            ),
          ),
        );
      },
    );
  }
}

/// The badges addons put on a seat (the charisma tier): drawn in the order of the slot, none while nobody registered one.
class _SeatBadges extends StatelessWidget {
  const _SeatBadges({required this.userId, required this.avatarSize, required this.stacked, this.party = false});

  final String userId;
  final double avatarSize;
  final bool stacked;
  final bool party;

  @override
  Widget build(BuildContext context) {
    final badges = roomSeatBadgeSlot.visible();
    if (badges.isEmpty) return const SizedBox.shrink();
    final seat = RoomSeatContext(userId: userId, avatarSize: avatarSize, stacked: stacked, party: party);
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [for (final b in badges) b.builder(context, seat)],
    );
  }
}

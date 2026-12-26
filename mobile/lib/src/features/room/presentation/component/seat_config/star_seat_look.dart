import 'package:general/src/features/room/engine/agora_config.dart';
import 'package:general/src/features/room/engine/agora_room_controller.dart';
import 'dart:io';
import 'dart:math' as math;

import 'package:general/src/components/person_look/avatar_overlay_metrics.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/engine/participant_avatar.dart';
import 'package:general/src/features/room/api.dart';
import 'package:general/src/features/room/presentation/component/seat_config/empty_seat_widget.dart' show EmptySeatStrings;
import 'package:general/src/features/room/presentation/component/seat_config/seat_avatar_widget.dart';
import 'package:general/src/features/room/presentation/component/seat_config/seat_role_mark.dart';
import 'package:general/src/features/room/mic_image_store.dart';
import 'package:general/src/features/room/room.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The fixed colours of the Star modes' seats (Star 20, 30, 40 share them). They are the mode's own: they do not follow the app's colours or the theme, and
/// the look is the same in the light and the dark app.
abstract final class StarSeatColors {
  const StarSeatColors._();

  /// The ring of a speaking person: the gold of the seat's ring.
  static Color get speakingRing => Methods.safeHexColor('#F5CE4A') ?? ColorManager.primary;

  /// The badge of a microphone that is open / muted.
  static Color get micOpen => Methods.safeHexColor('#35C96B') ?? ColorManager.primary;
  static Color get micMuted => Methods.safeHexColor('#F2921A') ?? ColorManager.redIcons;

  /// The name and the number under a seat, and its shadow (the room's background is a picture that changes).
  static Color get text => ColorManager.onDark;
  static Color get textShadow => ColorManager.black.withValues(alpha: 0.7);
}

/// The measures of a Star mode's seat, in dp on a screen 360 wide, as its cell: the grid gives the seat a cell [cellWidth] x [cellHeight] and the seat scales
/// to the cell it is in (a wider screen makes the cell, and the seat, grow with it).
class StarSeatGeometry {
  const StarSeatGeometry({
    required this.cellWidth,
    required this.cellHeight,
    required this.face,
    required this.faceToLine,
    double? faceWithFrame,
    this.compactCapsule = false,
    this.lineHeight = 16,
    this.lineToCapsule = 2,
    this.capsuleHeight = 16,
  }) : faceWithFrame = faceWithFrame ?? face;

  final double cellWidth;
  final double cellHeight;

  /// The diameter of the face (the circle with the gold ring).
  final double face;

  /// The diameter of the photo while the person wears a store frame: the frame is the photo times [AvatarOverlayMetrics.ratio], and in a dense mode (Star 40)
  /// the photo is smaller so that frame stays clear of the seat beside it.
  final double faceWithFrame;

  /// The charisma capsule is the dense one (Star 40).
  final bool compactCapsule;

  /// The gap between the face and the line of the name (or the number).
  final double faceToLine;
  final double lineHeight;
  final double lineToCapsule;
  final double capsuleHeight;

  /// The width of the charisma level's picture under the name: a little wider than the face, and never the whole cell (the picture of the next seat is beside it).
  double get levelWidth => math.min(cellWidth - 3, face * 1.3);

  /// Star 20: a cell of 72 x 90, a face of 43.
  static const StarSeatGeometry star20 = StarSeatGeometry(cellWidth: 72, cellHeight: 90, face: 43, faceWithFrame: 30, faceToLine: 6);

  /// Star 30: a cell of 60 x 82, a face of 40 (the row is 4 dp taller than its content, so a frame stays clear of the capsule above).
  static const StarSeatGeometry star30 = StarSeatGeometry(cellWidth: 60, cellHeight: 82, face: 40, faceWithFrame: 26, faceToLine: 4);

  /// Star 40: a cell of 45 x 81, a face of 34 and 30 while a frame hangs on it (the frame is 52 dp: 2 dp clear of the seat beside it), a dense capsule.
  static const StarSeatGeometry star40 =
      StarSeatGeometry(cellWidth: 45, cellHeight: 81, face: 34, faceWithFrame: 30, faceToLine: 4, compactCapsule: true);
}

/// The words of the Star seats (translation keys; the caller does `.tr()`).
abstract final class StarSeatStrings {
  const StarSeatStrings._();

  static const String number = 'No.{number}';
}

/// What a Star mode's seat shows, whole: the empty chair («No.N», «Host» on the first), the locked one, and the occupied seat (the face with the gold ring, the
/// store's frame over it, the name with the owner's or the admin's mark, the microphone's state, the rings of someone speaking). The charisma capsule comes under
/// every seat from the charisma feature, as on the party seat. Nothing here leaves the cell: the frame and the rings are cut at its edge.
class StarSeatLook extends RoomSeatLook {
  const StarSeatLook(this.geometry);

  final StarSeatGeometry geometry;

  @override
  Widget empty(BuildContext context, {required int index}) {
    final host = index == 0;
    return _StarSeatCell(
      geometry: geometry,
      face: _SeatFace(side: MicSide.open, keyName: host ? 'starSeatHostFace' : 'starSeatEmptyFace'),
      line: _LabelLine(text: host ? EmptySeatStrings.host.tr() : StarSeatStrings.number.tr(namedArgs: {'number': '${index + 1}'}), textKey: host ? 'starSeatHostLabel' : 'starSeatNumber'),
      userId: '',
    );
  }

  @override
  Widget locked(BuildContext context, {required int index}) {
    return _StarSeatCell(
      geometry: geometry,
      face: const _SeatFace(side: MicSide.close, keyName: 'starSeatLockedFace'),
      line: _LabelLine(text: StarSeatStrings.number.tr(namedArgs: {'number': '${index + 1}'}), textKey: 'starSeatNumber'),
      userId: '',
    );
  }

  @override
  Widget occupied(BuildContext context, {required String userId, required Map<String, String> attributes}) {
    final name = attributes['name'] ?? '';
    final photo = participantAvatar(attributes, userId);
    final frameLook = participantFrameLook(attributes, userId);
    final frame = frameLook?.url;
    final frameType = frameLook?.type;
    return ValueListenableBuilder<int>(
      // the owner's or the admin's mark beside the name follows the room's roles
      valueListenable: RoomData.instance.roleVersion,
      builder: (context, _, __) => _StarSeatCell(
        geometry: geometry,
        userId: userId,
        face: _OccupiedFace(userId: userId, name: name, photo: photo),
        frame: frame == null ? null : (frame, frameType, int.tryParse(userId) ?? 0),
        line: _NameLine(name: name, role: seatRoleOf(userId)),
        micState: true,
      ),
    );
  }
}

/// The cell: the face on top, the line under it, the capsule under the line; scaled to the cell it is laid out in, and cut at its edge.
class _StarSeatCell extends StatelessWidget {
  const _StarSeatCell({required this.geometry, required this.face, required this.line, required this.userId, this.frame, this.micState = false});

  final StarSeatGeometry geometry;
  final Widget face;
  final Widget line;
  final String userId;
  final (String, String?, int)? frame;
  final bool micState;

  @override
  Widget build(BuildContext context) {
    final g = geometry;
    return LayoutBuilder(
      builder: (context, box) {
        final w = box.hasBoundedWidth ? box.maxWidth : g.cellWidth;
        final h = box.hasBoundedHeight ? box.maxHeight : g.cellHeight;
        final k = math.min(w / g.cellWidth, h / g.cellHeight);
        // the photo's diameter: the mode's own, smaller while a frame hangs on it in a dense mode; its frame is the app-wide share of it
        final face = (frame == null ? g.face : g.faceWithFrame) * k;
        final faceLeft = (w - face) / 2;
        final faceTop = (g.face * k - face) / 2;
        final frameSize = AvatarOverlayMetrics.overlayFor(face);
        // the line starts under the photo, or, while a frame hangs on it, clear of the frame's lower edge
        final plainLineTop = g.face * k + g.faceToLine * k;
        final lineTop = frame == null ? plainLineTop : math.max(plainLineTop, faceTop + (face + frameSize) / 2 + SeatMetrics.frameNameGap * k);
        final capsuleTop = lineTop + (g.lineHeight + math.max(g.lineToCapsule, SeatMetrics.nameBadgeGap)) * k;
        // The layers, bottom to top: the photo, its frame, the mic and the mark, and last the name line and the charisma capsule, so they are above every frame
        // (the frame of the seat below reaches up into this row). The cell is cut at its sides (a frame never covers the name of the seat beside it) and is open
        // above and below, where the frame enters the next row.
        return SizedBox(
          key: const ValueKey('starSeatCell'),
          width: w,
          height: h,
          child: ClipRect(
            clipper: _ColumnClipper(w),
            child: Stack(
              clipBehavior: Clip.none,
              children: [
                Positioned(left: faceLeft, top: faceTop, width: face, height: face, child: this.face),
                if (frame != null)
                  Positioned(
                    left: (w - frameSize) / 2,
                    top: faceTop + (face - frameSize) / 2,
                    width: frameSize,
                    height: frameSize,
                    child: IgnorePointer(
                      key: const ValueKey('starSeatFrame'),
                      child: _FrameGlow(
                        userId: userId,
                        child: SeatAvatarWidget.buildFrameWidget(frame: frame!.$1, frameType: frame!.$2, id: frame!.$3, width: frameSize, height: frameSize),
                      ),
                    ),
                  ),
                if (micState)
                  PositionedDirectional(
                    end: w / 2 - face / 2 * 0.707 - _StarMicBadge.sizeFor(face) / 2,
                    top: faceTop + face / 2 + face / 2 * 0.707 - _StarMicBadge.sizeFor(face) / 2,
                    child: _StarMicBadge(userId: userId, face: face),
                  ),
                Positioned(left: 0, right: 0, top: lineTop, height: g.lineHeight, child: Center(child: line)),
                Positioned(
                  key: const ValueKey('starSeatCapsule'),
                  left: 0,
                  right: 0,
                  top: capsuleTop,
                  height: g.capsuleHeight,
                  child: Center(child: _Capsule(userId: userId, face: face, levelWidth: g.levelWidth * k, compact: g.compactCapsule)),
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}

/// Cuts a seat at its column's sides and leaves it open above and below.
class _ColumnClipper extends CustomClipper<Rect> {
  const _ColumnClipper(this.width);

  final double width;

  @override
  Rect getClip(Size size) => Rect.fromLTRB(0, -size.height, width, size.height * 2);

  @override
  bool shouldReclip(_ColumnClipper old) => old.width != width;
}

/// The face of an empty or a locked seat of a Star mode: the seat the room wears (the one bought in the store), else the default seat of the rooms settings, else the
/// seat every room draws (the Star modes have no seat pictures of their own). The first seat is the same chair and says «Host».
class _SeatFace extends StatelessWidget {
  const _SeatFace({required this.side, required this.keyName});

  final MicSide side;
  final String keyName;

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<int>(
      valueListenable: MicImageStore.roomSeatRevision,
      builder: (context, _, __) {
        final path = MicImageStore.seatPathFor(side);
        return ClipRRect(
          key: ValueKey(keyName),
          borderRadius: BorderRadius.circular(AppRadius.full),
          child: path != null
              ? Image.file(File(path), fit: BoxFit.cover)
              : Image.asset(side == MicSide.open ? RoomAssets.seat : RoomAssets.lockSeat, fit: BoxFit.cover),
        );
      },
    );
  }
}

class _OccupiedFace extends StatelessWidget {
  const _OccupiedFace({required this.userId, required this.name, required this.photo});

  final String userId;
  final String name;
  final String photo;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, box) {
        final d = box.maxWidth.isFinite ? box.maxWidth : 43.0;
        // the initials are the base layer, the photo is painted over them once it is loaded (an occupied seat never draws nothing)
        final picture = Stack(
          alignment: Alignment.center,
          children: [
            InitialsAvatar(name: name, size: d),
            if (photo.isNotEmpty)
              ImageViewWidget(url: photo, boxFit: BoxFit.cover, width: d, height: d, shape: BoxShape.circle, isStopLoadingAndError: false, displayName: name),
          ],
        );
        return _SpeakingRings(
          key: const ValueKey('starSeatFace'),
          userId: userId,
          child: Stack(
            fit: StackFit.expand,
            children: [
              ClipRRect(borderRadius: BorderRadius.circular(d), child: picture), // ui-kit-ok the gold ring is 7% of the face (3 dp of 43)
            ],
          ),
        );
      },
    );
  }
}

TextStyle _lineStyle(BuildContext context) => context.bodyMedium
    .copyWith(fontSize: 12, height: 1.15, shadows: [Shadow(color: StarSeatColors.textShadow, blurRadius: 2, offset: const Offset(0, 1))]) // ui-kit-ok the spec's 12 sp, the kit's smallest text
    .w600
    .colorExt(StarSeatColors.text);

class _LabelLine extends StatelessWidget {
  const _LabelLine({required this.text, required this.textKey});

  final String text;
  final String textKey;

  @override
  Widget build(BuildContext context) {
    // the number is a Latin «No.N» in both languages
    return Directionality(
      textDirection: text.startsWith('No.') ? TextDirection.ltr : Directionality.of(context),
      child: Text(text, key: ValueKey(textKey), maxLines: 1, textAlign: TextAlign.center, style: _lineStyle(context)),
    );
  }
}

/// The name of who sits, cut with dots to the cell's width; the owner's house or the admin's person stands before it and is never cut.
class _NameLine extends StatelessWidget {
  const _NameLine({required this.name, required this.role});

  final String name;
  final SeatRole? role;

  @override
  Widget build(BuildContext context) {
    final text = Text(name, key: const ValueKey('starSeatName'), maxLines: 1, overflow: TextOverflow.ellipsis, softWrap: false, style: _lineStyle(context));
    if (role == null) return Padding(padding: const EdgeInsets.symmetric(horizontal: 2), child: text); // ui-kit-ok 2 dp of air: a long name fills its cell and met the name beside it
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        SeatRoleMark(role: role!, size: 14), // ui-kit-ok the spec's 14 dp mark
        const SizedBox(width: 3), // ui-kit-ok the spec's 3 dp between the mark and the name
        Flexible(child: text),
      ],
    );
  }
}

/// The badge the charisma feature lays under a seat's name, the one of every other mode: the total on the picture of its level (or beside the heart, without one)
/// while the room's charisma is open; nothing when that feature is not there.
class _Capsule extends StatelessWidget {
  const _Capsule({required this.userId, required this.face, required this.levelWidth, this.compact = false});

  final String userId;
  final double face;
  final double levelWidth;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final badges = roomSeatBadgeSlot.visible();
    if (badges.isEmpty) return const SizedBox.shrink();
    final seat = RoomSeatContext(userId: userId, avatarSize: face, stacked: true, party: true, compact: compact, levelWidth: levelWidth);
    return Column(mainAxisSize: MainAxisSize.min, children: [for (final b in badges) b.builder(context, seat)]);
  }
}

/// The microphone's state on an occupied seat, on the face's edge, at the start side underneath: green while it is open, orange with a crossed mic while muted.
class _StarMicBadge extends StatelessWidget {
  const _StarMicBadge({required this.userId, required this.face});

  final String userId;
  final double face;

  /// 15 dp on the 43 dp face of Star 20; it keeps its share of the face, and never goes under 14.
  static double sizeFor(double face) => math.max(14.0, face * 15 / 43);

  @override
  Widget build(BuildContext context) {
    final controller = RoomData.instance.utdController;
    final agoraActive =
        AgoraConfig.isConfigured && AgoraRoomController.instance.isActive;
    if ((controller == null && !agoraActive) || userId.isEmpty) {
      return const SizedBox.shrink();
    }
    final d = sizeFor(face);
    return ValueListenableBuilder<Set<String>>(
      valueListenable: agoraActive
          ? AgoraRoomController.instance.mutedParticipants
          : controller!.mutedParticipants,
      builder: (context, muted, _) {
        final isMuted = muted.contains(userId);
        return Container(
          key: ValueKey(isMuted ? 'starMicMuted' : 'starMicOpen'),
          width: d,
          height: d,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: isMuted ? StarSeatColors.micMuted : StarSeatColors.micOpen,
            shape: BoxShape.circle,
            border: Border.all(color: ColorManager.black.withValues(alpha: 0.6), width: 1.5),
          ),
          child: Icon(isMuted ? Icons.mic_off_rounded : Icons.mic_rounded, size: d * 0.6, color: ColorManager.white),
        );
      },
    );
  }
}

/// A soft gold glow around the store frame while its person speaks (the two rings come out from under the frame).
class _FrameGlow extends StatelessWidget {
  const _FrameGlow({required this.userId, required this.child});

  final String userId;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final controller = RoomData.instance.utdController;
    if (controller == null || userId.isEmpty) return child;
    return ValueListenableBuilder<Set<String>>(
      valueListenable: controller.activeSpeakers,
      builder: (context, speaking, _) => ValueListenableBuilder<Set<String>>(
        valueListenable: controller.mutedParticipants,
        builder: (context, muted, _) {
          final on = speaking.contains(userId) && !muted.contains(userId);
          if (!on) return child;
          return DecoratedBox(
            key: const ValueKey('starSeatFrameGlow'),
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              boxShadow: [BoxShadow(color: StarSeatColors.speakingRing.withValues(alpha: 0.45), blurRadius: 10)], // ui-kit-ok the glow of the spec
            ),
            child: child,
          );
        },
      ),
    );
  }
}

/// Two gold rings that leave the face's edge while its person speaks, one after the other; one still ring when the device asks for less motion.
class _SpeakingRings extends StatefulWidget {
  const _SpeakingRings({super.key, required this.userId, required this.child});

  final String userId;
  final Widget child;

  @override
  State<_SpeakingRings> createState() => _SpeakingRingsState();
}

class _SpeakingRingsState extends State<_SpeakingRings> with SingleTickerProviderStateMixin {
  late final AnimationController _clock = AnimationController(vsync: this, duration: const Duration(milliseconds: 1200));

  @override
  void dispose() {
    _clock.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final controller = RoomData.instance.utdController;
    final agoraActive =
        AgoraConfig.isConfigured && AgoraRoomController.instance.isActive;
    if ((controller == null && !agoraActive) || widget.userId.isEmpty) return widget.child;
    final still = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    return ValueListenableBuilder<Set<String>>(
      valueListenable: agoraActive
          ? AgoraRoomController.instance.activeSpeakers
          : controller!.activeSpeakers,
      builder: (context, speaking, _) => ValueListenableBuilder<Set<String>>(
        valueListenable: agoraActive
            ? AgoraRoomController.instance.mutedParticipants
            : controller!.mutedParticipants,
        builder: (context, muted, _) {
          final on = speaking.contains(widget.userId) && !muted.contains(widget.userId);
          if (on && !still && !_clock.isAnimating) _clock.repeat();
          if ((!on || still) && _clock.isAnimating) _clock.stop();
          return Stack(
            fit: StackFit.expand,
            clipBehavior: Clip.none,
            children: [
              if (on && still) _ring(1.14, 0.9, const ValueKey('starSpeakingRing')),
              if (on && !still)
                AnimatedBuilder(
                  animation: _clock,
                  builder: (_, __) => Stack(
                    fit: StackFit.expand,
                    clipBehavior: Clip.none,
                    children: [
                      _wave(_clock.value, const ValueKey('starSpeakingRing')),
                      _wave((_clock.value + 0.5) % 1, const ValueKey('starSpeakingRing2')),
                    ],
                  ),
                ),
              widget.child,
            ],
          );
        },
      ),
    );
  }

  Widget _wave(double t, Key key) => _ring(1.0 + 0.32 * t, 1 - t, key);

  Widget _ring(double scale, double opacity, Key key) => IgnorePointer(
        child: Transform.scale(
          scale: scale,
          child: Opacity(
            opacity: opacity.clamp(0.0, 1.0),
            child: DecoratedBox(
              key: key,
              decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: StarSeatColors.speakingRing, width: 2)),
            ),
          ),
        ),
      );
}

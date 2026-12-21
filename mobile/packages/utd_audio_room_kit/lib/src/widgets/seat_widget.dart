import 'package:flutter/material.dart';

import '../models/seat_layout.dart';
import '../models/seat_model.dart';
import '../models/slots.dart';
import '../theme/utd_room_scope.dart';
import '../theme/utd_room_strings.dart';
import '../theme/utd_room_theme.dart';
import 'default_avatar.dart';
import 'speaking_ring.dart';

// Individual seat — accepts custom builders for avatar, empty state, foreground
class UTDSeatWidget extends StatelessWidget {
  final SeatState seat;
  final double? size;
  final bool isSpeaking;

  /// The participant's role (host, admin, guest, audience, visitor).
  /// Read from participant metadata `role` field.
  final String? role;

  /// True when the occupant is muted via the live RTC mute state (separate
  /// from the backend [SeatState.isMuted]); the mic-off icon shows if either is
  /// set.
  final bool isMutedLive;

  /// Whether to render the occupant's display name under the avatar (the default
  /// rendering only — custom [avatarBuilder]s draw their own).
  final bool showName;

  /// Whether this is the reserved host seat (affects nothing visually by default
  /// but is available for custom builders / future styling).
  final bool isHostSeat;

  /// Color tokens. When null, falls back to the package's historical constants.
  final UTDRoomTheme? theme;

  final VoidCallback? onTap;
  final Widget Function(SeatState seat, double size)? seatBuilder;

  /// `size` is the FULL seat slot size — identical to what [emptySeatBuilder]
  /// and [lockedSeatBuilder] receive — so all three seat states can size their
  /// content from one shared value and stay visually consistent. (The builder
  /// is responsible for any inset, e.g. drawing the avatar at `size * ratio`.)
  final Widget Function(
    String userId,
    double size,
    Map<String, String> attributes,
    bool isMuted,
    int seatIndex,
    String userName,
  )? avatarBuilder;
  final Widget Function(int index, double size)? emptySeatBuilder;
  final Widget Function(int index, double size)? lockedSeatBuilder;

  /// The container / front / back slots (4.0). With none set the seat is drawn exactly as before.
  final UTDRoomSlots slots;

  const UTDSeatWidget({
    super.key,
    required this.seat,
    this.size,
    this.isSpeaking = false,
    this.role,
    this.isMutedLive = false,
    this.showName = true,
    this.isHostSeat = false,
    this.theme,
    this.onTap,
    this.seatBuilder,
    this.avatarBuilder,
    this.emptySeatBuilder,
    this.lockedSeatBuilder,
    this.slots = const UTDRoomSlots(),
  });

  // sizeOf (not MediaQuery.of): the full-MediaQuery dependency would rebuild
  // the seat on every keyboard-inset animation frame.
  double _resolvedSize(BuildContext context) =>
      size ?? MediaQuery.sizeOf(context).width / 6;

  bool get _isMuted => seat.isMuted || isMutedLive;

  UTDRoomTheme get _t => theme ?? const UTDRoomTheme();

  @override
  Widget build(BuildContext context) {
    final s = _resolvedSize(context);
    if (seatBuilder != null) {
      return GestureDetector(onTap: onTap, child: _withSlots(context, s, seatBuilder!(seat, s)));
    }

    // A round ink response on the seat circle (the tap gives a visible answer), inside its own transparent Material.
    final circle = s * UTDSeatLayout.active.avatarRatio;
    return _withSlots(
      context,
      s,
      Semantics(
        button: onTap != null,
        child: Material(
          type: MaterialType.transparency,
          child: InkResponse(
            onTap: onTap,
            radius: circle / 2 + 4,
            containedInkWell: false,
            highlightShape: BoxShape.circle,
            child: SizedBox(
              width: s,
              height: s,
              child: seat.isOccupied
                  ? _occupiedSeat(context, s)
                  : seat.isLocked
                      ? _lockedSeat(context, s)
                      : _emptySeat(context, s),
            ),
          ),
        ),
      ),
    );
  }

  /// The member this seat holds, as the slots see it.
  UTDMemberData? get _member => seat.isOccupied
      ? UTDMemberData(
          id: seat.occupantUserId!,
          name: (seat.attributes['name'] ?? '').isNotEmpty ? seat.attributes['name']! : seat.occupantUserId!,
          role: role,
          attributes: seat.attributes,
          isSpeaking: isSpeaking,
          isMuted: _isMuted,
          seatIndex: seat.index,
        )
      : null;

  /// Back layer, the seat, front layer, all inside the container. A seat with no slot gets no extra widget.
  Widget _withSlots(BuildContext context, double s, Widget seatBody) {
    if (!slots.hasSeatSlots) return seatBody;
    final data = UTDSeatSlotData(seat: seat, size: s, member: _member, isHostSeat: isHostSeat);
    final back = slots.seatBack?.call(context, data);
    final front = slots.seatFront?.call(context, data);
    Widget body = (back == null && front == null)
        ? seatBody
        : Stack(
            alignment: Alignment.center,
            clipBehavior: Clip.none,
            children: [
              if (back != null) Positioned.fill(child: IgnorePointer(child: back)),
              seatBody,
              if (front != null) Positioned.fill(child: IgnorePointer(child: front)),
            ],
          );
    final container = slots.seatContainer;
    if (container != null) body = container(context, data, body);
    return body;
  }

  /// The label under a seat: [text] in one line, centered, in the secondary ink unless [primaryInk].
  Widget _label(String text, {bool primaryInk = false, double fontSize = 11, FontWeight weight = FontWeight.w500, double top = 2}) => Padding(
        padding: EdgeInsets.only(top: top),
        child: SizedBox(
          width: double.infinity,
          child: Text(
            text,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            textAlign: TextAlign.center,
            style: TextStyle(color: primaryInk ? _t.onSurface : _t.onSurfaceMuted, fontSize: fontSize, height: 1.1, fontWeight: weight),
          ),
        ),
      );

  /// The role mark of the occupant, drawn beside the name: a house for the room owner, a person for an admin; null for anybody else. Sized for the
  /// name line (the name is 11 px), colored by the theme.
  Widget? _roleMark(UTDRoomStrings? strings) {
    switch (role) {
      case 'host':
        return _roleCircle(const ValueKey('seat-role-host'), _t.badgeHost, Icons.home_rounded, _t.badgeHostInk, 11, strings?.roleHostLabel ?? 'Room owner');
      case 'admin':
        return _roleCircle(const ValueKey('seat-role-admin'), _t.badgeAdmin, Icons.person_rounded, _t.badgeAdminInk, 10, strings?.roleAdminLabel ?? 'Admin');
    }
    return null;
  }

  /// The mark of a role: a 16 dp circle in the theme color with the glyph inside, read out by a screen reader.
  Widget _roleCircle(Key key, Color fill, IconData glyph, Color ink, double glyphSize, String label) => Semantics(
        label: label,
        child: Container(
          key: key,
          width: 16,
          height: 16,
          decoration: BoxDecoration(shape: BoxShape.circle, color: fill),
          child: Icon(glyph, color: ink, size: glyphSize),
        ),
      );

  /// The name line: the role mark, 4 dp, then the name (cut with an ellipsis when it is long, never the mark). The mark comes BEFORE the name in the
  /// reading order of either direction: on its left in a left-to-right language, on its right in a right-to-left one.
  Widget _nameWithRole(BuildContext context, String name, UTDRoomStrings? strings, double gapTop) {
    final mark = _roleMark(strings);
    if (mark == null) return _label(name, primaryInk: true, fontSize: 12, weight: FontWeight.w600, top: gapTop);
    final text = Flexible(
      child: Text(
        name,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: TextStyle(color: _t.onSurface, fontSize: 12, height: 1.1, fontWeight: FontWeight.w600),
      ),
    );
    const gap = SizedBox(width: 4);
    return Padding(
      padding: EdgeInsets.only(top: gapTop),
      child: SizedBox(
        width: double.infinity,
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          mainAxisSize: MainAxisSize.max,
          children: [mark, gap, text],
        ),
      ),
    );
  }

  /// The empty and locked seat circle: fill, a hairline outline (3:1, so the shape is visible on any background) and the glyph.
  Widget _slotCircle(double s, Color fill, IconData icon, double glyph, {Widget? badge}) {
    final d = s * UTDSeatLayout.active.avatarRatio;
    return SizedBox(
      width: d,
      height: d,
      child: Stack(
        clipBehavior: Clip.none,
        alignment: Alignment.center,
        children: [
          DecoratedBox(
            decoration: BoxDecoration(shape: BoxShape.circle, color: fill, border: Border.all(color: _t.outline, width: 1)),
            child: SizedBox(width: d, height: d, child: Icon(icon, color: _t.seatIcon, size: s * glyph)),
          ),
          if (badge != null) PositionedDirectional(top: 0, end: 0, child: badge),
        ],
      ),
    );
  }

  Widget _lockedSeat(BuildContext context, double s) {
    if (lockedSeatBuilder != null) return lockedSeatBuilder!(seat.index, s);
    return Column(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        _slotCircle(s, _t.seatLockedFill, Icons.lock_rounded, 0.28),
        _label('${seat.index + 1}'),
      ],
    );
  }

  Widget _emptySeat(BuildContext context, double s) {
    if (emptySeatBuilder != null) return emptySeatBuilder!(seat.index, s);
    final strings = UTDRoomScope.maybeOf(context)?.strings;
    final reserved = seat.isReserved;
    return Column(
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        _slotCircle(
          s,
          _t.seatEmptyFill,
          Icons.chair_rounded,
          0.30,
          badge: reserved ? _badge(s, _t.badgeHost, Icons.star_rounded, _t.badgeHostInk, 0.14) : null,
        ),
        _label(reserved ? (strings?.hostSeatLabel ?? 'Host') : '${seat.index + 1}'),
      ],
    );
  }

  /// A round badge over a seat: [fill] with a [glyph] in [ink], ringed with the page background so it reads against any photo.
  Widget _badge(double s, Color fill, IconData glyph, Color ink, double glyphRatio) => Container(
        width: s * 0.26,
        height: s * 0.26,
        decoration: BoxDecoration(shape: BoxShape.circle, color: fill, border: Border.all(color: _t.background, width: 1.5)),
        child: Icon(glyph, color: ink, size: s * glyphRatio),
      );

  Widget _occupiedSeat(BuildContext context, double s) {
    if (avatarBuilder != null) {
      // Pass the FULL slot size (same as empty/locked builders) so the app sizes
      // all three seat states from one shared ratio. The builder applies its own
      // avatar inset.
      return avatarBuilder!(
        seat.occupantUserId!,
        s,
        seat.attributes,
        _isMuted,
        seat.index,
        seat.attributes['name'] ?? '',
      );
    }

    final name = seat.attributes['name'] ?? '';
    final strings = UTDRoomScope.maybeOf(context)?.strings;
    final d = s * UTDSeatLayout.active.avatarRatio;
    // 6 dp under the avatar (the design); less on a small seat so the avatar, the gap and the name line (16 dp with a mark) still fit the slot.
    final gapTop = (s - d - 16).clamp(1.0, 6.0);
    final calm = MediaQuery.maybeDisableAnimationsOf(context) ?? false;
    // A muted occupant is never marked as speaking.
    final speaking = isSpeaking && !_isMuted;
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Stack(
          alignment: Alignment.center,
          // The speaking ring/glow paints just OUTSIDE the avatar circle (see UTDSpeakingRing): do not clip it to the avatar bounds.
          clipBehavior: Clip.none,
          children: [
            UTDSpeakingRing(
              active: speaking,
              still: calm,
              color: _t.seatRingSpeaking,
              size: d,
              child: DecoratedBox(
                decoration: BoxDecoration(shape: BoxShape.circle, border: Border.all(color: _t.outline, width: 1.5)),
                child: Padding(
                  padding: const EdgeInsets.all(2),
                  child: UTDDefaultAvatar(
                    url: seat.attributes['avatar'],
                    name: name,
                    fallbackId: seat.occupantUserId ?? '',
                    size: d - 7,
                    theme: _t,
                  ),
                ),
              ),
            ),
            if (_isMuted)
              PositionedDirectional(
                bottom: 0,
                end: 0,
                child: Semantics(
                  label: strings?.micMutedLabel ?? 'Microphone muted',
                  child: Container(
                    width: 20,
                    height: 20,
                    decoration: BoxDecoration(shape: BoxShape.circle, color: _t.danger, border: Border.all(color: _t.background, width: 2)),
                    child: Icon(Icons.mic_off_rounded, color: _t.onDanger, size: 11),
                  ),
                ),
              ),
          ],
        ),
        // The display name of the occupant (the showSeatNames config is honored here), with the role mark beside it: the room owner's house in the
        // theme's `badgeHost` color, the admin's person in `badgeAdmin`. The mute badge stays on the avatar.
        if (showName && name.isNotEmpty)
          _nameWithRole(context, name, strings, gapTop)
        else if (_roleMark(strings) != null)
          Padding(padding: EdgeInsets.only(top: gapTop), child: _roleMark(strings)),
      ],
    );
  }
}

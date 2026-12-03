import 'dart:ui' show ImageFilter;

import 'package:flutter/rendering.dart';
import 'package:flutter/widgets.dart';

import 'package:general/src/core/base/look.dart';
import 'package:general/src/features/room/room_glass_blur.dart';
import 'package:general/src/features/room/home_looks/asri/asri_stage_styles.dart';
import 'package:general/src/features/room/home_looks/mico/mico_stage_styles.dart';
import 'package:general/src/features/room/home_looks/naqi/naqi_stage_styles.dart';
import 'package:general/src/features/room/home_looks/zujaji/zujaji_stage_styles.dart';
import 'package:general/src/features/room/home_looks/nuo/nuo_stage_styles.dart';

/// The two parts of the voice room that the THEME draws (owner decision 2026-11-24: the seats are the mode's, the bars, the comments and the gift box are the theme's): the top bar (`voice_rooms.top_bar`:
/// what the room's name and the buttons beside it sit on) and the comments (`voice_rooms.comments`: the strip of tabs and the boxes of the lines). The rooms own the points and the styles; `Modules/VoiceRooms/feature.json`
/// declares the same text with the ways each can look (slot `theme_looks`), and the themes feature only picks one by name. `classic` is the default and is never registered: the room draws as it always did.
///
/// A style is a description, not a screen: the room keeps one header and one comments view, and a look only gives the colours and shapes they paint with. Every colour is a function, read where the
/// widget builds (a role or a palette of the theme chosen), never a literal of the room.
const String roomsTopBarPoint = 'voice_rooms.top_bar';
const String roomsCommentsPoint = 'voice_rooms.comments';
const String roomsBottomBarPoint = 'voice_rooms.bottom_bar';

/// The ids the server declares for the two points besides `classic`.
const String roomsStageNuo = 'nuo';
const String roomsStageAsri = 'asri';
const String roomsStageNaqi = 'naqi';
const String roomsStageZujaji = 'zujaji';
const String roomsStageMico = 'mico';
const String roomsStageSnapy = 'snapy';

/// The share of the scrim role under a glass or see-through surface that carries writing or an icon. The ink on a cover (`AppRole.onCover`) is held to 4.5:1 over the scrim at exactly this share on the whitest picture, so a surface at this share
/// reads on ANY room background, with or without the blur behind it.
const double roomTextScrim = 0.7;

/// A glass surface: a see-through fill, a 1 dp line and a blur of what is behind it (ROOMS.md 3b). The blur is heavy on weak phones: a look can leave [blur] at 0 and keep the fill and the line.
@immutable
class RoomGlass {
  const RoomGlass({required this.fill, required this.border, this.blur = 14});

  final Color Function() fill;
  final Color Function() border;
  final double blur;
}

/// [child] on a glass surface with corners of [radius]: clipped, blurred behind (while the phone keeps up: [RoomGlassBlur]), filled and lined.
class RoomGlassSurface extends StatefulWidget {
  const RoomGlassSurface({super.key, required this.glass, required this.radius, required this.child});

  final RoomGlass glass;
  final double radius;
  final Widget child;

  @override
  State<RoomGlassSurface> createState() => _RoomGlassSurfaceState();
}

class _RoomGlassSurfaceState extends State<RoomGlassSurface> {
  @override
  void initState() {
    super.initState();
    RoomGlassBlur.mount();
  }

  @override
  void dispose() {
    RoomGlassBlur.unmount();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final glass = widget.glass;
    final box = DecoratedBox(
      decoration: BoxDecoration(color: glass.fill(), borderRadius: BorderRadius.circular(widget.radius), border: Border.all(color: glass.border(), width: 1)),
      child: widget.child,
    );
    return ClipRRect(
      borderRadius: BorderRadius.circular(widget.radius),
      child: glass.blur > 0
          ? ValueListenableBuilder<bool>(
              valueListenable: RoomGlassBlur.enabled,
              child: box,
              builder: (_, on, fixed) => on ? BackdropFilter(filter: ImageFilter.blur(sigmaX: glass.blur, sigmaY: glass.blur), child: fixed) : fixed!,
            )
          : box,
    );
  }
}

/// [child] with the halo of a look on every text and icon in it; the child itself when the look has none.
Widget roomInkHalo(List<Shadow> Function()? halo, Widget child) {
  if (halo == null) return child;
  final shadows = halo();
  return DefaultTextStyle.merge(style: TextStyle(shadows: shadows), child: IconTheme.merge(data: IconThemeData(shadows: shadows), child: child));
}

/// How a look draws the top bar: the capsule the room's picture, name and ID sit in, and the circles behind the share and exit buttons.
@immutable
class RoomTopBarStyle {
  const RoomTopBarStyle({required this.capsuleFill, required this.circleFill, this.circleSize = 36, this.capsuleBorder, this.capsuleGlass, this.inkHalo, this.compact = false, this.ink, this.exitsDirectly = false});

  /// True: the visitors sit beside the exit button on the top row (where the share button was) and the share action is a tile of the tools sheet (the mico room).
  final bool compact;

  /// True: the exit button leaves the room at once, with no side panel of more rooms / minimize (the mico room).
  final bool exitsDirectly;

  /// The colour of the share and exit icons, or null for the palette's own on-dark ink (the mico room draws them white, not the palette's blue).
  final Color Function()? ink;

  /// The fill of the capsule; null draws NO capsule (the picture, the name and the ID straight on the room).
  final Color Function()? capsuleFill;

  /// The fill of the circle behind a button; null draws the buttons with NO background (the icon alone in a touch box of [circleSize], at least 44).
  final Color Function()? circleFill;
  final double circleSize;

  /// The 1 dp line round the capsule, or null for none.
  final Color Function()? capsuleBorder;

  /// The shadows the writing and the icons of the capsule and the circles are drawn with (a halo that keeps white ink readable on a light room behind a see-through surface), or null for none.
  final List<Shadow> Function()? inkHalo;

  /// A glass capsule (the fill, the line and the blur of the glass) in place of the plain one, or null.
  final RoomGlass? capsuleGlass;
}

/// How a look draws the comments: the fill of the strip of tabs and the colour of the bar under the lit one, the fill and corner of the box a line sits in, and the ink of a system line.
@immutable
class RoomCommentsStyle {
  const RoomCommentsStyle({required this.tabsFill, required this.tabUnderline, required this.lineFill, required this.lineRadius, required this.systemInk, this.nameInk, this.maxWidthFactor, this.lineBorder, this.inkHalo});

  final Color Function() tabsFill;
  final Color Function() tabUnderline;
  final Color Function() lineFill;
  final double lineRadius;
  final Color Function() systemInk;

  /// The ink of the sender's name in a line, or null to leave the name the colour the room gives it.
  final Color Function()? nameInk;

  /// The widest a line grows, as a share of the screen width (a bubble of 75%), or null for the room's own width.
  final double? maxWidthFactor;

  /// The 1 dp line round a line's box (glass), or null for none.
  final Color Function()? lineBorder;

  /// The shadows the writing of the tabs and of the lines is drawn with, or null for none (see [RoomTopBarStyle.inkHalo]).
  final List<Shadow> Function()? inkHalo;
}

/// How a look draws the bottom bar: the writing field (a capsule with a line and no fill) and the height of the bar.
@immutable
class RoomBottomBarStyle {
  const RoomBottomBarStyle({this.compact = false, this.fieldBorder, required this.fieldInk, this.fieldFill, this.barHeight = 52, this.fieldWidth = 156, this.fieldHeight = 36, this.giftFill, this.giftSize = 48, this.giftLift = 6, this.barGlass, this.barMargin = 12});

  /// True: the bar keeps the message field (as wide as is left), the microphone, the chat button, the tools button and the gift; the other buttons addons put in the bar
  /// are tiles of the tools sheet (the mico room: a field cut in half by a row of icons).
  final bool compact;

  /// The 1 dp line round the field, or null for none.
  final Color Function()? fieldBorder;

  /// The fill of the field, or null for none.
  final Color Function()? fieldFill;
  final Color Function() fieldInk;

  /// The fill of the circle the gift button sits in (a button that stands out), its size and how far it rises over the top of the bar; null leaves the gift button as it is.
  final Color Function()? giftFill;
  final double giftSize;
  final double giftLift;

  /// The whole bar as one floating glass capsule with [barMargin] round it, or null for the plain bar.
  final RoomGlass? barGlass;
  final double barMargin;
  final double barHeight;
  final double fieldWidth;
  final double fieldHeight;

  /// How far the gift plate really rises: [giftLift], but never past the top of the bar (a part of the button outside the bar is outside what the bar takes touches on).
  double get liftInside => (giftLift < (barHeight - giftSize) / 2 ? giftLift : (barHeight - giftSize) / 2).clamp(0, double.infinity).toDouble();

  /// What the bar takes of the room's height: the bar and, for a floating glass bar, the margin round it. The room puts the bar under the comments in a column, so what it takes is taken from the comments, never laid over them.
  double get occupied => barHeight + (barGlass == null ? 0 : barMargin * 2);
}

/// The style chosen now for the top bar, or null (the room draws its own). Read where the widget builds, never in an initState or a static.
RoomTopBarStyle? get roomTopBarStyle => Look.of<RoomTopBarStyle>(roomsTopBarPoint);

/// The gift button of a bottom bar look that makes it stand out: [child] on a circle of the look's fill, raised over the top of the bar; the button as it is otherwise.
class RoomGiftPlate extends StatelessWidget {
  const RoomGiftPlate({super.key, required this.style, required this.child});

  final RoomBottomBarStyle? style;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final look = style;
    final fill = look?.giftFill;
    if (look == null || fill == null) return child;
    return Transform.translate(
      offset: Offset(0, -look.liftInside),
      child: Container(
        key: const ValueKey('room_gift_plate'),
        width: look.giftSize,
        height: look.giftSize,
        decoration: BoxDecoration(color: fill(), shape: BoxShape.circle),
        // a tool bigger than the plate shrinks into it (it is not cut or overflowing); a touch anywhere on the plate goes to the tool
        child: _PlateTouch(child: Center(child: FittedBox(fit: BoxFit.scaleDown, child: child))),
      ),
    );
  }
}

/// A touch on the plate outside the tool itself (its ring) is given to the tool, so the whole plate is the button.
class _PlateTouch extends SingleChildRenderObjectWidget {
  const _PlateTouch({required Widget child}) : super(child: child);

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderPlateTouch();
}

class _RenderPlateTouch extends RenderProxyBox {
  @override
  bool hitTestChildren(BoxHitTestResult result, {required Offset position}) {
    final c = child;
    if (c == null) return false;
    return c.hitTest(result, position: position) || c.hitTest(result, position: size.center(Offset.zero));
  }
}

/// The style chosen now for the bottom bar, or null.
RoomBottomBarStyle? get roomBottomBarStyle => Look.of<RoomBottomBarStyle>(roomsBottomBarPoint);

/// The style chosen now for the comments, or null.
RoomCommentsStyle? get roomCommentsStyle => Look.of<RoomCommentsStyle>(roomsCommentsPoint);

/// The box a comment line sits in: the classic [fill] and [radius] as the room always drew them, or the look's own fill and corner when a comments look is chosen.
BoxDecoration roomCommentLineDecoration({required Color fill, required BorderRadius radius}) {
  final style = roomCommentsStyle;
  if (style == null) return BoxDecoration(color: fill, borderRadius: radius);
  return BoxDecoration(
    color: style.lineFill(),
    borderRadius: BorderRadius.circular(style.lineRadius),
    border: style.lineBorder == null ? null : Border.all(color: style.lineBorder!(), width: 1),
  );
}

/// What the room's picture, name and ID sit in: nothing for the classic top bar, a capsule of the fill the look gives otherwise.
const double _touch = 44;
const double _capsuleRadius = 24;
const double _capsuleSide = 6;
const double _capsuleLift = 4;

class RoomTopCapsule extends StatelessWidget {
  const RoomTopCapsule({super.key, required this.style, required this.child});

  final RoomTopBarStyle? style;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final look = style;
    if (look == null || (look.capsuleFill == null && look.capsuleGlass == null)) return child;
    final glass = look.capsuleGlass;
    if (glass != null) {
      return RoomGlassSurface(key: const ValueKey('room_top_capsule'), glass: glass, radius: _capsuleRadius, child: Padding(padding: const EdgeInsets.symmetric(horizontal: _capsuleSide, vertical: _capsuleLift), child: roomInkHalo(look.inkHalo, child)));
    }
    return DecoratedBox(
      key: const ValueKey('room_top_capsule'),
      decoration: BoxDecoration(
        color: look.capsuleFill?.call(),
        borderRadius: BorderRadius.circular(_capsuleRadius),
        border: look.capsuleBorder == null ? null : Border.all(color: look.capsuleBorder!(), width: 1),
      ),
      child: Padding(padding: const EdgeInsets.symmetric(horizontal: _capsuleSide, vertical: _capsuleLift), child: roomInkHalo(look.inkHalo, child)),
    );
  }
}

/// A button of the top bar: as it is for the classic bar, on a circle of the look's fill and size otherwise.
class RoomTopCircle extends StatelessWidget {
  const RoomTopCircle({super.key, required this.style, required this.child});

  final RoomTopBarStyle? style;
  final Widget child;

  @override
  Widget build(BuildContext context) {
    final look = style;
    if (look == null) return child;
    final fill = look.circleFill;
    final side = fill == null && look.circleSize < _touch ? _touch : look.circleSize;
    return Container(
      key: const ValueKey('room_top_circle'),
      width: side,
      height: side,
      alignment: Alignment.center,
      decoration: fill == null ? null : BoxDecoration(color: fill(), shape: BoxShape.circle),
      child: roomInkHalo(look.inkHalo, child),
    );
  }
}

/// Puts the rooms' own styles of the two points into the base's look registry. Idempotent: a logout re-registers the modules.
void registerRoomStageLooks() {
  lookRegistry
    ..register(const LookRegistration<RoomTopBarStyle>(point: roomsTopBarPoint, look: roomsStageNuo, value: nuoTopBarStyle))
    ..register(const LookRegistration<RoomCommentsStyle>(point: roomsCommentsPoint, look: roomsStageNuo, value: nuoCommentsStyle))
    ..register(const LookRegistration<RoomTopBarStyle>(point: roomsTopBarPoint, look: roomsStageAsri, value: asriTopBarStyle))
    ..register(const LookRegistration<RoomCommentsStyle>(point: roomsCommentsPoint, look: roomsStageAsri, value: asriCommentsStyle))
    ..register(const LookRegistration<RoomBottomBarStyle>(point: roomsBottomBarPoint, look: roomsStageAsri, value: asriBottomBarStyle))
    ..register(const LookRegistration<RoomTopBarStyle>(point: roomsTopBarPoint, look: roomsStageNaqi, value: naqiTopBarStyle))
    ..register(const LookRegistration<RoomCommentsStyle>(point: roomsCommentsPoint, look: roomsStageNaqi, value: naqiCommentsStyle))
    ..register(const LookRegistration<RoomBottomBarStyle>(point: roomsBottomBarPoint, look: roomsStageNaqi, value: naqiBottomBarStyle))
    ..register(const LookRegistration<RoomTopBarStyle>(point: roomsTopBarPoint, look: roomsStageZujaji, value: zujajiTopBarStyle))
    ..register(const LookRegistration<RoomCommentsStyle>(point: roomsCommentsPoint, look: roomsStageZujaji, value: zujajiCommentsStyle))
    ..register(const LookRegistration<RoomBottomBarStyle>(point: roomsBottomBarPoint, look: roomsStageZujaji, value: zujajiBottomBarStyle))
    ..register(const LookRegistration<RoomTopBarStyle>(point: roomsTopBarPoint, look: roomsStageMico, value: micoTopBarStyle))
    ..register(const LookRegistration<RoomCommentsStyle>(point: roomsCommentsPoint, look: roomsStageMico, value: micoCommentsStyle))
    ..register(const LookRegistration<RoomBottomBarStyle>(point: roomsBottomBarPoint, look: roomsStageMico, value: micoBottomBarStyle))
    // the Snapy room has no reference (its screens cannot be captured): by the owner's decision it is made like the Naqi room, and the Naqi styles read their colours from the palette in force, which is the Snapy one
    ..register(const LookRegistration<RoomTopBarStyle>(point: roomsTopBarPoint, look: roomsStageSnapy, value: naqiTopBarStyle))
    ..register(const LookRegistration<RoomCommentsStyle>(point: roomsCommentsPoint, look: roomsStageSnapy, value: naqiCommentsStyle))
    ..register(const LookRegistration<RoomBottomBarStyle>(point: roomsBottomBarPoint, look: roomsStageSnapy, value: naqiBottomBarStyle));
}

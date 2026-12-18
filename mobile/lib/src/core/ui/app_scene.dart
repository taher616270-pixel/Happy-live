import 'package:general/src/core/base/look.dart';
import 'package:general/src/core/index.dart';

/// Marks the widgets under it as a scene: a full-screen thing that is dark whatever the user's look is (a call screen, a broadcast screen, a reel).
/// A sheet opened over a scene ([showAppBottomSheet]) is the scene's own dark sheet ([SheetSceneSpec]) and not the page's; the feature that opens
/// the sheet knows nothing about it.
///
/// A sheet may be opened with a context that is above the scene (the root navigator's), so a scene that is a screen of its own ([screen]) also counts
/// while its route is the one on top.
class AppScene extends StatefulWidget {
  const AppScene({super.key, required this.child, this.screen = false});

  final Widget child;

  /// True for a scene that is a route of its own (a call or a broadcast screen): it counts for a sheet opened from any context while it is the top route.
  final bool screen;

  /// Whether [context] is under a scene.
  static bool under(BuildContext context) => context.getInheritedWidgetOfExactType<_SceneMark>() != null;

  /// Whether a sheet opened now from [context] is over a scene: [context] is under one, or a scene that is a screen is the top route.
  static bool over(BuildContext context) => under(context) || _screens.any((s) => s.mounted && (ModalRoute.of(s.context)?.isCurrent ?? false));

  static final Set<State<AppScene>> _screens = {};

  @override
  State<AppScene> createState() => _AppSceneState();
}

class _AppSceneState extends State<AppScene> {
  @override
  void initState() {
    super.initState();
    if (widget.screen) AppScene._screens.add(this);
  }

  @override
  void dispose() {
    AppScene._screens.remove(this);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => _SceneMark(child: widget.child);
}

class _SceneMark extends InheritedWidget {
  const _SceneMark({required super.child});

  @override
  bool updateShouldNotify(_SceneMark old) => false;
}

/// The point a theme draws the scene sheet at (`sheet.scene`): the look registers a [SheetSceneSpec] there; with none, [SheetSceneSpec.base].
const String sheetScenePoint = 'sheet.scene';

/// The tone of a scene sheet, by name: the colour comes from the panel (never a number written by the theme). [base] is the dark look's card, [deep] the cover black at 98%
/// (a sheet over a scene that must not show the scene through it), [night] the card a dark-always page paints ([AppRole.darkCard]: the cover black lifted a little, so it reads as a sheet).
enum SheetSceneTone {
  base,
  deep,
  night;

  Color get color => switch (this) {
        SheetSceneTone.base => AppRole.fixedDarkSurface,
        SheetSceneTone.deep => AppRole.coverBlack.withValues(alpha: 0.98),
        SheetSceneTone.night => AppRole.darkCard,
      };
}

/// What covers the scene behind a scene sheet, by name: [modal] is the modal default, [none] covers nothing (the scene behind is not darkened), so a theme writes no clear colour.
enum SheetSceneBarrier { modal, none }

/// How a sheet over a scene is drawn: the tokens `sheet.scene.surface`, `.radius`, `.barrier`, `.handle` and `.header`. The base is a dark sheet for every
/// theme; a theme's look gives its own values.
@immutable
class SheetSceneSpec {
  const SheetSceneSpec({
    this.surface,
    this.tone,
    this.radius = AppRadius.sheet,
    this.barrier,
    this.barrierMode = SheetSceneBarrier.modal,
    this.handle = true,
    this.header = true,
  });

  /// `sheet.scene.surface`: the sheet's fill; null is the dark look's card ([AppRole.fixedDarkSurface]), the same in both looks.
  final Color? surface;

  /// `sheet.scene.tone`: the sheet's fill by name ([SheetSceneTone]), from the panel's colours; a [surface] given with it wins.
  final SheetSceneTone? tone;

  /// `sheet.scene.radius`: the top corners, raw logical pixels (scale with `.r`).
  final double radius;

  /// `sheet.scene.barrier`: what covers the scene behind the sheet; null keeps the modal default.
  final Color? barrier;

  /// `sheet.scene.barrier` by name ([SheetSceneBarrier]); a [barrier] colour wins over it.
  final SheetSceneBarrier barrierMode;

  /// What the modal route is given: [barrier], else clear for [SheetSceneBarrier.none], else null (the modal default).
  Color? get barrierColor => barrier ?? (barrierMode == SheetSceneBarrier.none ? ColorManager.transparent : null);

  /// `sheet.scene.handle`: the drag handle is drawn.
  final bool handle;

  /// `sheet.scene.header`: the sheet draws its title bar; without it the content carries its own section title.
  final bool header;

  Color get fill => surface ?? (tone ?? SheetSceneTone.base).color;

  static const SheetSceneSpec base = SheetSceneSpec();

  /// The spec in force: the chosen look's, else [base].
  static SheetSceneSpec of() => Look.of<SheetSceneSpec>(sheetScenePoint) ?? base;
}

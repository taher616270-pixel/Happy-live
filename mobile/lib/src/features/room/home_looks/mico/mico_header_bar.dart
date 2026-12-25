import 'dart:ui' show ImageFilter;

import 'package:flutter/rendering.dart';
import 'package:general/src/core/base/slots.dart' show HomeActionPlacement, homeActions;
import 'package:general/src/core/index.dart';
import 'package:general/src/core/widgets/home_actions_row.dart';
import 'package:general/src/features/room/home_looks/shared/themed_home_page.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_band.dart';
import 'package:general/src/features/room/home_looks/mico/mico_palette.dart';
import 'package:general/src/features/room/room_assets.dart';

/// The mico home header (the broadcast page): the tab words on the leading side (the active one heavier, with a short bar under it), and on the
/// trailing side the live camera, search and the actions features registered (the ranking trophy), see [MicoHeaderActions]. Every ink is a panel role: it sits on the band
/// ([MicoBand]): white with a soft shadow (the one header that drops the 4.5:1 rule), and its weaker form for the tabs not selected.
///
/// The strip drives the parent [TabController] and reads its labels from the page ([HomeTabLabels]: the shared names, or the ones the home gives its tabs), so the tabs it shows and their order
/// cannot drift from the page's index maths: a panel that switches audio rooms or live off drops the words here with no edit.
class MicoHeaderBar extends StatelessWidget {
  const MicoHeaderBar({super.key, required this.controller});

  final TabController controller;

  @override
  Widget build(BuildContext context) {
    final ink = MicoBand.ink;
    final idle = MicoBand.fadedInk;
    return Padding(
      padding: EdgeInsetsDirectional.only(
        start: HomeLooksSpace.four.w,
        end: HomeLooksSpace.eight.w,
        top: HomeLooksSpace.four.h,
      ),
      child: Row(
        children: [
          Expanded(
            child: MicoTabStrip(
              controller: controller,
              labels: HomeTabLabels.of(context),
              ink: ink,
              idle: idle,
            ),
          ),
          // the strip's own 6 of air; the cell brings the other 6, so the strip keeps 12 from the first action
          SizedBox(width: MicoActionCell.air.w),
          // this page is the broadcasts': its opener is the live feature's go-live camera
          const MicoHeaderActions(opener: MicoLiveOpener()),
        ],
      ),
    );
  }
}

/// The trailing side of a mico page header, the same on the broadcast page ([MicoHeaderBar]) and on the Audio page: the page's own [opener] first (the live camera on the broadcast page, the room house on the Audio page), then search, then the
/// actions the features registered for the header (the ranking trophy). Each is a 48 cell, so their centres are 48 apart.
class MicoHeaderActions extends StatelessWidget {
  const MicoHeaderActions({super.key, required this.opener});

  final Widget opener;

  @override
  Widget build(BuildContext context) {
    final ink = MicoBand.ink;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        opener,
        Semantics(
          button: true,
          child: InkResponse(
            onTap: () => Navigator.pushNamed(context, Routes.searchScreen),
            child: MicoActionCell(
              key: const ValueKey('mico_search'),
              child: MicoArtwork(RoomAssets.micoSearch, ink: MicoBand.ink == MicoPalette.onBand ? null : MicoBand.ink, fallback: Icon(Icons.search, color: ink, size: 24.h, shadows: MicoBand.shadows)),
            ),
          ),
        ),
        HomeActionsRow(
          color: ink,
          size: 24.h,
          // the room's button is the Audio page's opener, not one of the header's actions
          exclude: const {'start_live'},
          glyphs: {
            'ranking':
                // The ranking feature draws its own 48 button and puts the glyph in a [size] box: the picture is let out of that box to its own 30, as the other two
                // are (inside a cell it was scaled down with the cell to about 15, the owner's "the trophy is very small").
                (color, size) => SizedBox(
                  key: const ValueKey('mico_ranking'),
                  width: size,
                  height: size,
                  child: OverflowBox(
                    maxWidth: MicoArtwork.artSize.h,
                    maxHeight: MicoArtwork.artSize.h,
                    child: MicoArtwork(RoomAssets.micoRanking, fallback: Icon(Icons.emoji_events, color: color, size: size)),
                  ),
                ),
          },
        ),
      ],
    );
  }
}

/// The opener of the broadcast page: the live feature's go-live button, read from the actions by its id (the rooms do not import the live feature), in a
/// mico cell with the mico camera as its picture. The live feature's own builder decides what a tap does and whether it is there at all (nothing while
/// the feature is closed, and then no cell either); the panel's upload for its key (`live.home.start_live_broadcast`) is drawn over the camera.
class MicoLiveOpener extends StatelessWidget {
  const MicoLiveOpener({super.key});

  /// The id the live feature registers its go-live button under (a page-header action).
  static const String actionId = 'start_live_broadcast';

  @override
  Widget build(BuildContext context) => HomeActionsRow(
        placement: HomeActionPlacement.pageHeader,
        color: MicoBand.ink,
        size: 24.h,
        exclude: {for (final action in homeActions.all) if (action.id != actionId) action.id},
        glyphs: const {actionId: micoStartLiveGlyph},
        cell: (action) => MicoActionSlot(child: action),
      );
}

/// A [MicoActionCell] for an action that may draw nothing (a feature's button before its data is in, or while it is off): the cell's 48 while the
/// action has a size, nothing at all while it has none, so an action that is not there leaves no gap. The action keeps its own size in the middle of
/// the cell, so a picture the panel uploads over it takes the action's box (the 30 of the picture) and not the whole cell.
class MicoActionSlot extends SingleChildRenderObjectWidget {
  const MicoActionSlot({super.key, required Widget super.child});

  Size get _cell => Size(MicoActionCell.size.h + 2 * MicoActionCell.air.w, MicoActionCell.touchHeight);

  @override
  RenderObject createRenderObject(BuildContext context) => RenderMicoActionSlot(_cell);

  @override
  void updateRenderObject(BuildContext context, RenderMicoActionSlot renderObject) => renderObject.cell = _cell;
}

class RenderMicoActionSlot extends RenderShiftedBox {
  RenderMicoActionSlot(this._cell) : super(null);

  Size _cell;
  set cell(Size value) {
    if (_cell == value) return;
    _cell = value;
    markNeedsLayout();
  }

  @override
  void performLayout() {
    final child = this.child;
    if (child == null) {
      size = constraints.constrain(Size.zero);
      return;
    }
    child.layout(BoxConstraints.loose(Size(MicoActionCell.size.h, _cell.height)), parentUsesSize: true);
    if (child.size.isEmpty) {
      size = constraints.constrain(Size.zero);
      return;
    }
    size = constraints.constrain(_cell);
    (child.parentData! as BoxParentData).offset = Offset((size.width - child.size.width) / 2, (size.height - child.size.height) / 2);
  }
}

/// The tab row of the mico header for another page of the same look (the broadcast page): the strip, then the page's actions and its trailing widget, on the same band, in the same ink.
Widget micoPageTabs(TabController controller, List<String> labels, {Widget Function(Color ink)? actions, Widget Function(Color ink)? trailing}) {
  final ink = MicoBand.ink;
  return Padding(
    // the bottom air keeps the row its own height when the page gives the header a taller box (the strip stays where the party page has it)
    padding: EdgeInsetsDirectional.only(start: HomeLooksSpace.four.w, end: HomeLooksSpace.eight.w, top: HomeLooksSpace.four.h, bottom: HomeLooksSpace.eight.h),
    child: Row(
      children: [
        Expanded(child: MicoTabStrip(controller: controller, labels: labels, ink: ink, idle: MicoBand.fadedInk)),
        if (actions != null) actions(ink),
        if (trailing != null) trailing(ink),
      ],
    ),
  );
}

/// The artwork of a header action: the full-colour picture the design draws (a trophy, a magnifier, a camera), untinted because it is an
/// illustration and not a glyph, [artSize] wide so it has the air around it that a 24 glyph does not need. The glyph stays under it if the file cannot load.
class MicoArtwork extends StatelessWidget {
  const MicoArtwork(this.asset, {super.key, required this.fallback, this.ink});

  final String asset;

  /// The colour the picture is drawn in when the header is a plain light wash (the white picture would not read on it); null keeps the picture as it is.
  final Color? ink;
  final Widget fallback;

  static const double artSize = 30;

  /// How a header action is drawn: the picture as it is, with no shadow under it (a shadow drawn round its box would be a square, so
  /// none is made of the picture either).
  @override
  Widget build(BuildContext context) {
    final picture = Image.asset(
      asset,
      width: artSize.h,
      height: artSize.h,
      fit: BoxFit.contain,
      errorBuilder: (_, __, ___) => fallback,
    );
    final image = ink == null ? picture : ColorFiltered(colorFilter: ColorFilter.mode(ink!, BlendMode.srcIn), child: picture);
    return Stack(
      alignment: Alignment.center,
      clipBehavior: Clip.none,
      children: [
        for (final shadow in MicoBand.shadows)
          Transform.translate(
            offset: shadow.offset,
            child: ImageFiltered(
              imageFilter: ImageFilter.blur(sigmaX: shadow.blurRadius / 2, sigmaY: shadow.blurRadius / 2, tileMode: TileMode.decal),
              child: ColorFiltered(colorFilter: ColorFilter.mode(shadow.color, BlendMode.srcIn), child: image),
            ),
          ),
        image,
      ],
    );
  }
}

/// One action of the header: a 36 wide and 44 high box with the picture in its middle, and 6 of air each side, so the centres of neighbouring actions are 48 apart
/// whatever the action, also beside the ranking feature's own 48 button (the last one stays 8 from the edge: the header's own end padding). Every action goes through this, the ones the
/// features register too (the row's `cell`).
class MicoActionCell extends StatelessWidget {
  const MicoActionCell({super.key, required this.child});

  final Widget child;

  static const double size = HomeLooksSpace.thirtySix;
  static const double gap = HomeLooksSpace.twelve;

  /// The least height of a touch target, in dp (not scaled).
  static const double touchHeight = 44;

  /// Half of [gap], each side of the square.
  static const double air = HomeLooksSpace.six;

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsetsDirectional.only(start: air.w, end: air.w),
    // the box the finger meets is 44 high (a touch target), the picture in it is the 30 of the design
    child: SizedBox(
      width: size.h,
      height: touchHeight,
      child: Center(child: FittedBox(fit: BoxFit.scaleDown, child: child)),
    ),
  );
}

/// The fade over the edges of the tab strip: one directional gradient, opaque in the middle, transparent at an edge that has more to scroll to
/// (an edge with nothing beyond it stays opaque), [fadeWidth] wide.
abstract final class MicoTabFade {
  static const double fadeWidth = 24;

  static LinearGradient gradient({
    required bool start,
    required bool end,
    required double width,
  }) => LinearGradient(
    begin: AlignmentDirectional.centerStart,
    end: AlignmentDirectional.centerEnd,
    colors: [
      start ? ColorManager.transparent : AppRole.coverBlack,
      AppRole.coverBlack,
      AppRole.coverBlack,
      end ? ColorManager.transparent : AppRole.coverBlack,
    ],
    stops: [0, fadeWidth / width, 1 - fadeWidth / width, 1],
  );
}

/// Horizontally scrollable text tabs; the active one is heavier and carries a short underline that does not span the whole word.
///
/// The strip is narrower than its words once the search and the actions are beside it (three actions cut the last word), so two things keep the last
/// word reachable: while there is more to scroll to, each edge fades out over [fadeWidth] (a mask, so the words dissolve and do not stop at a hard
/// cut), and a change of the active tab scrolls that tab into view.
class MicoTabStrip extends StatefulWidget {
  const MicoTabStrip({
    super.key,
    required this.controller,
    required this.labels,
    required this.ink,
    required this.idle,
    this.gap = HomeLooksSpace.fourteen,
    this.activeSize = 21,
    this.idleSize = MicoBand.minTextSize,
  });

  final TabController controller;
  final List<String> labels;
  final Color ink;

  /// The ink of a tab that is not selected: [ink] weakened as far as it still reads on the band ([MicoBand.fadedInk]).
  final Color idle;

  /// The air between two words, and the sizes of the active word and of the others, in dp (a home that has less room for its strip, the V-One theme's, narrows them).
  final double gap;
  final double activeSize;
  final double idleSize;

  @override
  State<MicoTabStrip> createState() => MicoTabStripState();
}

class MicoTabStripState extends State<MicoTabStrip> {
  final ScrollController _scroll = ScrollController();
  late List<GlobalKey> _keys = [for (final _ in widget.labels) GlobalKey()];
  int _shown = -1;
  bool _metricsRedraw = false;

  /// Keeps the scroll view (and its running scroll) alive when the fade comes and goes around it.
  final GlobalKey _stripKey = GlobalKey();

  @override
  void initState() {
    super.initState();
    widget.controller.addListener(_reveal);
    WidgetsBinding.instance.addPostFrameCallback((_) => _reveal());
  }

  @override
  void didUpdateWidget(covariant MicoTabStrip oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.controller != widget.controller) {
      oldWidget.controller.removeListener(_reveal);
      widget.controller.addListener(_reveal);
    }
    if (_keys.length != widget.labels.length) {
      _keys = [for (final _ in widget.labels) GlobalKey()];
    }
  }

  @override
  void dispose() {
    widget.controller.removeListener(_reveal);
    _scroll.dispose();
    super.dispose();
  }

  /// Scrolls the active tab into view when the tab changes.
  void _reveal() {
    final index = widget.controller.index;
    if (index == _shown) return;
    _shown = index;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || index >= _keys.length || !_scroll.hasClients) return;
      const duration = Duration(milliseconds: 200);
      final position = _scroll.position;
      // The first and the last tab go to their own end of the strip (nothing is cut there, and that edge does not fade); the others are centred.
      if (index == 0) {
        position.animateTo(
          position.minScrollExtent,
          duration: duration,
          curve: Curves.easeInOut,
        );
      } else if (index == _keys.length - 1) {
        position.animateTo(
          position.maxScrollExtent,
          duration: duration,
          curve: Curves.easeInOut,
        );
      } else {
        final context = _keys[index].currentContext;
        if (context != null) {
          Scrollable.ensureVisible(context, duration: duration, alignment: 0.5);
        }
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      height: 48.h,
      // The edges depend on how far the strip can scroll, which is only known after it is laid out and changes with the width and the words: draw
      // again when it does (the notification comes during layout, so the redraw waits for the frame to end).
      child: NotificationListener<ScrollMetricsNotification>(
        onNotification: (_) {
          if (!_metricsRedraw) {
            _metricsRedraw = true;
            WidgetsBinding.instance.addPostFrameCallback((_) {
              _metricsRedraw = false;
              if (mounted) setState(() {});
            });
          }
          return false;
        },
        child: LayoutBuilder(
          builder:
              (context, box) => AnimatedBuilder(
                animation: Listenable.merge([widget.controller, _scroll]),
                builder: (context, _) {
                  // Each edge fades by itself, and only while there is more to scroll to on that side: a word cut hard at the end where the
                  // strip stopped was the other way round (the last tab active, the first word cut).
                  final scrolls =
                      _scroll.hasClients &&
                      _scroll.position.maxScrollExtent > 0;
                  final fadeStart = scrolls && _scroll.position.pixels > 0.5;
                  final fadeEnd =
                      scrolls &&
                      _scroll.position.pixels <
                          _scroll.position.maxScrollExtent - 0.5;
                  final strip = KeyedSubtree(
                    key: _stripKey,
                    child: SingleChildScrollView(
                      controller: _scroll,
                      scrollDirection: Axis.horizontal,
                      padding: EdgeInsetsDirectional.only(
                        start: HomeLooksSpace.twelve.w,
                        end: HomeLooksSpace.four.w,
                      ),
                      child: Row(
                        children: [
                          for (
                            var index = 0;
                            index < widget.labels.length;
                            index++
                          ) ...[
                            if (index > 0)
                              SizedBox(width: widget.gap.w),
                            KeyedSubtree(key: _keys[index], child: _tab(index)),
                          ],
                        ],
                      ),
                    ),
                  );
                  if (!fadeStart && !fadeEnd) return strip;
                  return ShaderMask(
                    key: ValueKey(
                      'mico_fade_${fadeStart ? 'start' : ''}_${fadeEnd ? 'end' : ''}',
                    ),
                    blendMode: BlendMode.dstIn,
                    shaderCallback:
                        (bounds) => MicoTabFade.gradient(
                          start: fadeStart,
                          end: fadeEnd,
                          width: box.maxWidth,
                        ).createShader(
                          bounds,
                          textDirection: Directionality.of(context),
                        ),
                    child: strip,
                  );
                },
              ),
        ),
      ),
    );
  }

  Widget _tab(int index) {
    final isActive = widget.controller.index == index;
    return GestureDetector(
      onTap: () => widget.controller.animateTo(index),
      behavior: HitTestBehavior.opaque,
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            widget.labels[index],
            key: ValueKey('mico_tab_$index'),
            style: TextStyle(
              color: isActive ? widget.ink : widget.idle,
              fontSize: isActive ? widget.activeSize.sp : widget.idleSize.sp,
              fontWeight: isActive ? FontWeight.w800 : FontWeight.w700,
            ),
          ),
          SizedBox(height: HomeLooksSpace.five.h),
          AnimatedContainer(
            key: ValueKey('mico_bar_$index'),
            duration: const Duration(milliseconds: 200),
            height: 3.h,
            width: isActive ? 18.w : 0,
            decoration: BoxDecoration(
              color: widget.ink,
              borderRadius: BorderRadius.circular(HomeLooksRadius.two.r),
            ),
          ),
        ],
      ),
    );
  }
}

/// The glyph of the room's button (the user's own room), the Audio page's opener: the house.
Widget micoStartRoomGlyph(Color color, double size) => _micoOpenerArt(const ValueKey('mico_start_room'), RoomAssets.naddyOpenRoom, Icons.home_outlined);

/// The glyph of the live feature's go-live button, the broadcast page's opener: the mico camera.
Widget micoStartLiveGlyph(Color color, double size) => _micoOpenerArt(const ValueKey('mico_start_live'), RoomAssets.micoStartLive, Icons.videocam_rounded);

/// An opener's picture: the 30 of the design in the middle of a box as high as a finger's target. The panel's upload is laid over this box and fitted
/// in it, so an uploaded icon comes out at the same 30 as search and the trophy (put in a [MicoActionSlot], never in a whole cell).
Widget _micoOpenerArt(Key key, String asset, IconData glyph) => SizedBox(
      key: key,
      width: MicoArtwork.artSize.h,
      height: MicoActionCell.touchHeight,
      child: Center(child: MicoArtwork(asset, fallback: Icon(glyph, color: MicoBand.cameraInk, size: 24.h))),
    );

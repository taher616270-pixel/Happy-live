import 'package:flutter/rendering.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/home_looks/home_looks_names.dart';
import 'package:general/src/features/room/home_looks/mico/mico_grid.dart';

/// The wide rounded banner at the top of the popular tab: the admin's banner strip of the rooms list, as wide as the grid of cards under it:
/// the page keeps the grid's side and asks the strip for no margin of its own. It belongs to ONE tab, the first
/// sliver of its list, not to the header: the header sits above every tab, and a slot sold as "top of the rooms list" must not be painted over the
/// live and discover tabs as well.
///
/// The strip collapses to nothing when no banner is sold, and then the gap under it goes too: the gap is not decoration, it is there because the
/// decorative frame's crown paints ABOVE its card, so with a banner and the grid tight under it the crown of the first row would be clipped behind
/// the banner. With no banner there is nothing to clear.
class MicoTopBanner extends StatelessWidget {
  const MicoTopBanner({super.key, this.side = MicoGrid.side});

  /// The side of the list under the banner, so the banner's edges are the cards' edges (the mico grid and rows: [MicoGrid.side]; a look whose
  /// rows keep another side gives it).
  final double side;

  /// The gap under a banner that is there.
  static const double gapBelow = HomeLooksSpace.fourteen;

  /// The height of the strip: a fifth taller than the shared 110, which is what makes it the headline of the tab and not a ribbon above the grid
  /// (124 dp tall on a 360 dp phone, 12 px from each edge). A strip that knows [aspectRatio] draws it from the width instead.
  static const double height = 132;

  /// The design box as a ratio: [height] across the grid's width on the 390 design, so on any phone the banner keeps the proportions the design
  /// gave it (the picture covers that box, it is never stretched).
  static const double aspectRatio = (390 - 2 * MicoGrid.side) / height;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsetsDirectional.only(start: side.w, end: side.w),
      child: _GapBelowContent(
        gap: gapBelow.h,
        child: ClipRRect(
          key: const ValueKey('mico_top_banner'),
          borderRadius: BorderRadius.circular(HomeLooksRadius.eighteen.r),
          child: const PlaceView('banners.strip', args: {'place': 'rooms_list', 'height': height, 'sideMargin': 0, 'aspectRatio': aspectRatio}),
        ),
      ),
    );
  }
}

/// [child] with [gap] under it, only while the child has a height.
class _GapBelowContent extends SingleChildRenderObjectWidget {
  const _GapBelowContent({required this.gap, required super.child});

  final double gap;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderGapBelowContent(gap);

  @override
  void updateRenderObject(BuildContext context, _RenderGapBelowContent renderObject) => renderObject.gap = gap;
}

class _RenderGapBelowContent extends RenderShiftedBox {
  _RenderGapBelowContent(this._gap) : super(null);

  double _gap;
  set gap(double value) {
    if (_gap == value) return;
    _gap = value;
    markNeedsLayout();
  }

  @override
  void performLayout() {
    final child = this.child;
    if (child == null) {
      size = constraints.constrain(Size.zero);
      return;
    }
    child.layout(constraints, parentUsesSize: true);
    (child.parentData! as BoxParentData).offset = Offset.zero;
    final height = child.size.height;
    size = constraints.constrain(Size(child.size.width, height > 0 ? height + _gap : 0));
  }
}

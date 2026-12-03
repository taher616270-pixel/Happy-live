import 'dart:math' as math;

import 'package:flutter/rendering.dart';
import 'package:general/src/core/base/internal_slot.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/room/api.dart';

/// The addon buttons of the bottom bar the bar has no room for now (their slot ids), written by the bar each time it lays out; the tools
/// sheet shows them as tiles, so a button that does not fit is moved, never lost. The sheet opens from the bar, so it always reads the
/// bar's last answer.
final RoomBarOverflow roomBarOverflow = RoomBarOverflow();

class RoomBarOverflow {
  Set<String> hidden = const {};
}

/// The bar's addon buttons the bar has no room for now, as the tools sheet shows them: the ones that keep their place longest (the games)
/// first, then the others in their order.
List<InternalSlot<RoomBarButton>> roomBarMovedToSheet() {
  final moved = roomBarButtonSlot.visible().where((e) => roomBarOverflow.hidden.contains(e.id)).toList();
  return [...moved.where((e) => e.builder.keepsBarPlace), ...moved.where((e) => !e.builder.keepsBarPlace)];
}

/// A bar button the bar had no room for, as a tile of the tools sheet: the button with a mark at its top corner, so the client who looks
/// for it in the bar sees where it went.
class RoomBarMovedTile extends StatelessWidget {
  const RoomBarMovedTile({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) => Stack(
        clipBehavior: Clip.none,
        children: [
          child,
          PositionedDirectional(
            top: -AppSpace.xs.h,
            end: -AppSpace.xs.w,
            child: Container(
              key: const ValueKey('room_bar_moved_mark'),
              width: AppSpace.md.w,
              height: AppSpace.md.w,
              decoration: BoxDecoration(
                color: AppRole.dangerFill,
                shape: BoxShape.circle,
                border: Border.all(color: PinnedColors.sheet, width: 2),
              ),
            ),
          ),
        ],
      );
}

/// A button of a [RoomBarFit] that may leave the bar when there is no room: [leaveRank] says when (the highest leaves first) and [id]
/// names it in [roomBarOverflow]. A child that is not wrapped never leaves.
class RoomBarFitItem extends ParentDataWidget<RoomBarFitParentData> {
  const RoomBarFitItem({super.key, required this.id, required this.leaveRank, required super.child});

  final String id;
  final int leaveRank;

  @override
  void applyParentData(RenderObject renderObject) {
    final data = renderObject.parentData! as RoomBarFitParentData;
    if (data.id == id && data.leaveRank == leaveRank) return;
    data
      ..id = id
      ..leaveRank = leaveRank;
    renderObject.parent?.markNeedsLayout();
  }

  @override
  Type get debugTypicalAncestorWidgetClass => RoomBarFit;
}

/// A row of the bottom bar's buttons that always fits its width: while the buttons do not fit, the [RoomBarFitItem]s leave it (the highest
/// rank first) and [onHidden] is told which; the buttons that are not wrapped stay whatever the width. [gap] is put between two buttons;
/// [spread] shares what is left of the width round the buttons as [MainAxisAlignment.spaceAround] does, otherwise the row is as wide as its
/// buttons. Buttons sit in the middle of the height, in the reading order of the page.
class RoomBarFit extends MultiChildRenderObjectWidget {
  const RoomBarFit({super.key, this.gap = 0, this.spread = false, required this.onHidden, required super.children});

  final double gap;
  final bool spread;
  final ValueChanged<Set<String>> onHidden;

  @override
  RenderObject createRenderObject(BuildContext context) =>
      RenderRoomBarFit(gap: gap, spread: spread, onHidden: onHidden, textDirection: Directionality.of(context));

  @override
  void updateRenderObject(BuildContext context, RenderRoomBarFit renderObject) {
    renderObject
      ..gap = gap
      ..spread = spread
      ..onHidden = onHidden
      ..textDirection = Directionality.of(context);
  }
}

/// Where a [RoomBarFit] put a button, and whether the button left the bar.
class RoomBarFitParentData extends ContainerBoxParentData<RenderBox> {
  String? id;
  int? leaveRank;
  bool hidden = false;
}

/// The render box of [RoomBarFit].
class RenderRoomBarFit extends RenderBox
    with ContainerRenderObjectMixin<RenderBox, RoomBarFitParentData>, RenderBoxContainerDefaultsMixin<RenderBox, RoomBarFitParentData> {
  RenderRoomBarFit({required double gap, required bool spread, required this.onHidden, required TextDirection textDirection})
      : _gap = gap,
        _spread = spread,
        _textDirection = textDirection;

  ValueChanged<Set<String>> onHidden;
  /// What [onHidden] was told last; null until the first layout, so a new bar always tells (an empty answer included) and never leaves the
  /// answer of a bar that is gone (another room, another look) for the tools sheet to read.
  Set<String>? _told;

  double _gap;
  set gap(double v) {
    if (v == _gap) return;
    _gap = v;
    markNeedsLayout();
  }

  bool _spread;
  set spread(bool v) {
    if (v == _spread) return;
    _spread = v;
    markNeedsLayout();
  }

  TextDirection _textDirection;
  set textDirection(TextDirection v) {
    if (v == _textDirection) return;
    _textDirection = v;
    markNeedsLayout();
  }

  @override
  void setupParentData(RenderBox child) {
    if (child.parentData is! RoomBarFitParentData) child.parentData = RoomBarFitParentData();
  }

  List<RenderBox> get _children {
    final out = <RenderBox>[];
    var child = firstChild;
    while (child != null) {
      out.add(child);
      child = childAfter(child);
    }
    return out;
  }

  static RoomBarFitParentData _data(RenderBox child) => child.parentData! as RoomBarFitParentData;

  /// Which children leave so the others fit [maxWidth], given each child's size.
  Set<RenderBox> _leaving(List<RenderBox> children, List<Size> sizes, double maxWidth) {
    final leaving = <RenderBox>{};
    double width() {
      var sum = 0.0;
      var n = 0;
      for (var i = 0; i < children.length; i++) {
        if (leaving.contains(children[i])) continue;
        sum += sizes[i].width;
        n++;
      }
      return sum + _gap * math.max(0, n - 1);
    }

    while (width() > maxWidth) {
      RenderBox? next;
      for (final c in children) {
        final rank = _data(c).leaveRank;
        if (rank == null || leaving.contains(c)) continue;
        if (next == null || rank > _data(next).leaveRank!) next = c;
      }
      if (next == null) break;
      leaving.add(next);
    }
    return leaving;
  }

  Size _sizeFor(BoxConstraints constraints, List<Size> kept) {
    final content = kept.fold<double>(0, (s, e) => s + e.width) + _gap * math.max(0, kept.length - 1);
    final height = kept.fold<double>(0, (s, e) => math.max(s, e.height));
    final width = _spread && constraints.hasBoundedWidth ? constraints.maxWidth : content;
    return constraints.constrain(Size(width, height));
  }

  @override
  Size computeDryLayout(covariant BoxConstraints constraints) {
    final children = _children;
    final inner = BoxConstraints(maxHeight: constraints.maxHeight);
    final sizes = [for (final c in children) c.getDryLayout(inner)];
    final leaving = _leaving(children, sizes, constraints.maxWidth);
    return _sizeFor(constraints, [
      for (var i = 0; i < children.length; i++)
        if (!leaving.contains(children[i])) sizes[i],
    ]);
  }

  @override
  void performLayout() {
    final children = _children;
    final inner = BoxConstraints(maxHeight: constraints.maxHeight);
    for (final c in children) {
      c.layout(inner, parentUsesSize: true);
    }
    final leaving = _leaving(children, [for (final c in children) c.size], constraints.maxWidth);
    final kept = [for (final c in children) if (!leaving.contains(c)) c];
    size = _sizeFor(constraints, [for (final c in kept) c.size]);

    final content = kept.fold<double>(0, (s, c) => s + c.size.width) + _gap * math.max(0, kept.length - 1);
    final free = math.max(0.0, size.width - content);
    final share = _spread && kept.isNotEmpty ? free / kept.length : 0.0;
    var x = share / 2;
    for (final c in children) {
      final data = _data(c);
      data.hidden = leaving.contains(c);
      if (data.hidden) {
        data.offset = Offset.zero;
        continue;
      }
      final left = _textDirection == TextDirection.rtl ? size.width - x - c.size.width : x;
      data.offset = Offset(left, (size.height - c.size.height) / 2);
      x += c.size.width + _gap + share;
    }

    final hidden = {for (final c in leaving) _data(c).id!};
    if (_told == null || !setEquals(hidden, _told)) {
      _told = hidden;
      onHidden(hidden);
    }
  }

  @override
  double computeMinIntrinsicWidth(double height) {
    final stay = [for (final c in _children) if (_data(c).leaveRank == null) c.getMaxIntrinsicWidth(height)];
    return stay.fold<double>(0, (s, w) => s + w) + _gap * math.max(0, stay.length - 1);
  }

  @override
  double computeMaxIntrinsicWidth(double height) {
    final all = [for (final c in _children) c.getMaxIntrinsicWidth(height)];
    return all.fold<double>(0, (s, w) => s + w) + _gap * math.max(0, all.length - 1);
  }

  @override
  double computeMinIntrinsicHeight(double width) => _children.fold<double>(0, (s, c) => math.max(s, c.getMinIntrinsicHeight(double.infinity)));

  @override
  double computeMaxIntrinsicHeight(double width) => _children.fold<double>(0, (s, c) => math.max(s, c.getMaxIntrinsicHeight(double.infinity)));

  @override
  void paint(PaintingContext context, Offset offset) {
    for (final c in _children) {
      final data = _data(c);
      if (!data.hidden) context.paintChild(c, offset + data.offset);
    }
  }

  @override
  bool hitTestChildren(BoxHitTestResult result, {required Offset position}) {
    for (final c in _children.reversed) {
      final data = _data(c);
      if (data.hidden) continue;
      final hit = result.addWithPaintOffset(
        offset: data.offset,
        position: position,
        hitTest: (result, transformed) => c.hitTest(result, position: transformed),
      );
      if (hit) return true;
    }
    return false;
  }

  @override
  void visitChildrenForSemantics(RenderObjectVisitor visitor) {
    for (final c in _children) {
      if (!_data(c).hidden) visitor(c);
    }
  }
}

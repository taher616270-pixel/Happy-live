import 'package:flutter/rendering.dart';
import 'package:general/src/core/index.dart';

/// Text that folds to [maxLines] with a "more" toggle, and opens to the whole text with a "less" toggle. It folds only when the
/// text really needs more lines at the width it has (measured, not guessed by length). The text is [parts] (plain or tappable, see
/// [AppLinkedText]); the two labels come from the caller (translated). [onInk] draws the links and the toggle in the on-accent ink,
/// for text inside a message filled with the accent. [textDirection] null follows the screen.
class AppExpandableText extends StatefulWidget {
  const AppExpandableText({
    super.key,
    required this.parts,
    required this.moreLabel,
    required this.lessLabel,
    this.maxLines = 6,
    this.style,
    this.onInk = false,
    this.textDirection,
  });

  /// A plain text with no tappable part.
  AppExpandableText.plain(
    String text, {
    Key? key,
    required String moreLabel,
    required String lessLabel,
    int maxLines = 6,
    TextStyle? style,
    bool onInk = false,
    TextDirection? textDirection,
  }) : this(
         key: key,
         parts: [AppTextPart(text)],
         moreLabel: moreLabel,
         lessLabel: lessLabel,
         maxLines: maxLines,
         style: style,
         onInk: onInk,
         textDirection: textDirection,
       );

  final List<AppTextPart> parts;
  final String moreLabel;
  final String lessLabel;
  final int maxLines;

  /// Null reads the ink the surroundings give ([DefaultTextStyle]).
  final TextStyle? style;
  final bool onInk;
  final TextDirection? textDirection;

  @override
  State<AppExpandableText> createState() => _AppExpandableTextState();
}

class _AppExpandableTextState extends State<AppExpandableText> {
  bool _open = false;

  @override
  Widget build(BuildContext context) {
    final TextStyle style = widget.style ?? DefaultTextStyle.of(context).style;
    final TextDirection dir = widget.textDirection ?? Directionality.of(context);
    final Color toggleInk = widget.onInk ? AppRole.onAccent : AppRole.accentText;
    // No LayoutBuilder: a bubble sizes itself with intrinsic widths, which a LayoutBuilder cannot answer. The text is always
    // given the fold (it only cuts when it needs more lines); the toggle sits in a slot that measures at its own width.
    final body = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        AppLinkedText(
          parts: widget.parts,
          style: style,
          linkColor: widget.onInk ? AppRole.onAccent : null,
          maxLines: _open ? null : widget.maxLines,
          overflow: _open ? TextOverflow.visible : TextOverflow.ellipsis,
        ),
        _FoldSlot(
          text: widget.parts.map((p) => p.text).join(),
          style: style,
          textDirection: dir,
          maxLines: widget.maxLines,
          textScaler: MediaQuery.textScalerOf(context),
          child: Padding(
            padding: EdgeInsets.only(top: AppSpace.xs.h),
            child: GestureDetector(
              key: const ValueKey('expandable_toggle'),
              behavior: HitTestBehavior.opaque,
              onTap: () => setState(() => _open = !_open),
              child: Padding(
                padding: EdgeInsets.symmetric(vertical: AppSpace.xs.h),
                child: Text(_open ? widget.lessLabel : widget.moreLabel, style: context.bodyMedium.w700.colorExt(toggleInk)),
              ),
            ),
          ),
        ),
      ],
    );
    return Directionality(textDirection: dir, child: body);
  }
}

/// Shows [child] only when [text] needs more than [maxLines] at the width it is given; otherwise it takes no room. Its intrinsic
/// sizes are zero, so it never widens a shrink-wrapped parent.
class _FoldSlot extends SingleChildRenderObjectWidget {
  const _FoldSlot({
    required this.text,
    required this.style,
    required this.textDirection,
    required this.maxLines,
    required this.textScaler,
    required super.child,
  });

  final String text;
  final TextStyle style;
  final TextDirection textDirection;
  final int maxLines;
  final TextScaler textScaler;

  @override
  RenderObject createRenderObject(BuildContext context) => _RenderFoldSlot(text, style, textDirection, maxLines, textScaler);

  @override
  void updateRenderObject(BuildContext context, _RenderFoldSlot r) {
    r
      ..text = text
      ..style = style
      ..textDirection = textDirection
      ..maxLines = maxLines
      ..textScaler = textScaler;
  }
}

class _RenderFoldSlot extends RenderBox with RenderObjectWithChildMixin<RenderBox> {
  _RenderFoldSlot(this._text, this._style, this._textDirection, this._maxLines, this._textScaler);

  String _text;
  TextStyle _style;
  TextDirection _textDirection;
  int _maxLines;
  TextScaler _textScaler;
  bool _folds = false;

  set text(String v) {
    if (_text == v) return;
    _text = v;
    markNeedsLayout();
  }
  set style(TextStyle v) {
    if (_style == v) return;
    _style = v;
    markNeedsLayout();
  }
  set textDirection(TextDirection v) {
    if (_textDirection == v) return;
    _textDirection = v;
    markNeedsLayout();
  }
  set maxLines(int v) {
    if (_maxLines == v) return;
    _maxLines = v;
    markNeedsLayout();
  }
  set textScaler(TextScaler v) {
    if (_textScaler == v) return;
    _textScaler = v;
    markNeedsLayout();
  }

  @override
  void setupParentData(RenderBox child) {
    if (child.parentData is! BoxParentData) child.parentData = BoxParentData();
  }

  bool _overflows(double width) {
    if (!width.isFinite) return false;
    final painter = TextPainter(
      text: TextSpan(text: _text, style: _style),
      textDirection: _textDirection,
      maxLines: _maxLines,
      textScaler: _textScaler,
    )..layout(maxWidth: width);
    final cut = painter.didExceedMaxLines;
    painter.dispose();
    return cut;
  }

  @override
  double computeMinIntrinsicWidth(double height) => 0;

  @override
  double computeMaxIntrinsicWidth(double height) => 0;

  @override
  double computeMinIntrinsicHeight(double width) => _overflows(width) ? (child?.getMinIntrinsicHeight(width) ?? 0) : 0;

  @override
  double computeMaxIntrinsicHeight(double width) => _overflows(width) ? (child?.getMaxIntrinsicHeight(width) ?? 0) : 0;

  @override
  Size computeDryLayout(BoxConstraints constraints) {
    final c = child;
    if (c == null || !_overflows(constraints.maxWidth)) return constraints.constrain(Size.zero);
    return constraints.constrain(c.getDryLayout(constraints.loosen()));
  }

  @override
  void performLayout() {
    final c = child;
    if (c == null) {
      _folds = false;
      size = constraints.constrain(Size.zero);
      return;
    }
    c.layout(constraints.loosen(), parentUsesSize: true);
    _folds = _overflows(constraints.maxWidth);
    size = _folds ? constraints.constrain(c.size) : constraints.constrain(Size.zero);
  }

  @override
  void paint(PaintingContext context, Offset offset) {
    if (_folds) context.paintChild(child!, offset);
  }

  @override
  void visitChildrenForSemantics(RenderObjectVisitor visit) {
    if (_folds && child != null) visit(child!);
  }

  @override
  bool hitTestChildren(BoxHitTestResult result, {required Offset position}) =>
      _folds && child != null && child!.hitTest(result, position: position);
}

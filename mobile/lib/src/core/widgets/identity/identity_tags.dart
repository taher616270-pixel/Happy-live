import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/widgets/identity/identity_chip.dart';
import 'package:general/src/core/widgets/identity/identity_loaded.dart';
import 'package:general/src/core/widgets/identity/identity_mark_box.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';

/// The tags the user has switched on, in his order, under the identity row: wraps to [maxLines] lines; more than that scrolls down inside
/// those lines (the user reaches every tag). Nothing (no empty line) when no feature gives a tag.
class IdentityTags extends StatelessWidget {
  const IdentityTags({super.key, required this.subject, this.maxLines = 2, this.topGap = 0, this.listens = true, this.alignment = WrapAlignment.start});

  final IdentitySubject subject;
  final int maxLines;

  /// False when a parent (the IdentityBlock) already listens to the directory and hands the loaded subject: one listener, not two.
  final bool listens;

  /// Space above the tags, there only when there are tags.
  final double topGap;
  final WrapAlignment alignment;

  List<Widget> _parts(BuildContext context, IdentitySubject subject) => partsOf(context, subject);

  /// Every tag the features give this user, in order (a feature that fails is reported and skipped).
  static List<Widget> partsOf(BuildContext context, IdentitySubject subject) {
    final out = <Widget>[];
    for (final entry in identityTags.visible()) {
      try {
        out.addAll(entry.builder(context, subject) ?? const <Widget>[]);
      } catch (error, stack) {
        FlutterError.reportError(FlutterErrorDetails(
          exception: error,
          stack: stack,
          library: 'identity tags',
          context: ErrorDescription('while building the "${entry.id}" tags'),
        ));
      }
    }
    return out;
  }

  /// One tag in its box of side [size]: a tag that says its shape (an [IdentityMarkBox]) is [size] high and as wide as its shape, contained; any
  /// other tag is a picture in a [boxSide] square, contained.
  static Widget boxed(Widget tag, {required double size, required double boxSide}) {
    if (tag is IdentityMarkBox) return SizedBox(height: size, child: FittedBox(fit: BoxFit.contain, child: tag));
    return SizedBox(width: size, height: size, child: FittedBox(fit: BoxFit.contain, child: SizedBox(width: boxSide, height: boxSide, child: tag)));
  }

  /// The width [boxed] gives [tag].
  static double widthOf(Widget tag, double size) => tag is IdentityMarkBox ? size * (tag.width / tag.height) : size;

  @override
  Widget build(BuildContext context) => identityLoaded(subject: subject, listens: listens, builder: (s) => _drawFor(context, s));

  Widget _drawFor(BuildContext context, IdentitySubject subject) {
    final parts = _parts(context, subject);
    if (parts.isEmpty) return const SizedBox.shrink();
    final size = IdentityTokens.tagItem.w;
    final gap = IdentityTokens.tagGap.w;
    final wrap = Wrap(
      alignment: alignment,
      spacing: gap,
      runSpacing: gap,
      children: [
        for (final p in parts) boxed(p, size: size, boxSide: size),
      ],
    );
    return Padding(padding: EdgeInsets.only(top: topGap), child: LayoutBuilder(builder: (context, c) {
      if (!c.hasBoundedWidth) return wrap;
      // the lines the tags take: each one as wide as it is drawn, packed left to right like the wrap does
      var lines = 1;
      var used = 0.0;
      for (final p in parts) {
        final w = widthOf(p, size);
        if (used > 0 && used + gap + w > c.maxWidth + 0.01) {
          lines++;
          used = w;
        } else {
          used += (used > 0 ? gap : 0) + w;
        }
      }
      if (lines <= maxLines) return wrap;
      return SizedBox(
        height: maxLines * size + (maxLines - 1) * gap,
        child: Scrollbar(child: SingleChildScrollView(key: const ValueKey('identity_tags_scroll'), child: wrap)),
      );
    }));
  }
}

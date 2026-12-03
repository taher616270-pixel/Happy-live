import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/widgets/identity/identity_blocks.dart';
import 'package:general/src/core/widgets/identity/identity_chip.dart';
import 'package:general/src/core/widgets/identity/identity_loaded.dart';
import 'package:general/src/core/widgets/identity/identity_row.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';
import 'package:general/src/core/widgets/identity/identity_tags.dart';

/// The identity of a user on the big profile header, in four parts top to bottom, each one a line of its own and each one gone (no empty
/// gap) when nobody fills it:
/// 1. the name with the user's tags beside it; when they do not fit they wrap to a second line, and past [IdentityTokens.headerNameLines]
///    lines the part scrolls down inside that height;
/// 2. the flag, the age and the ID, in small chips;
/// 3. the marks (VIP, the levels), one line that shrinks and then scrolls sideways;
/// 4. the strip (medals), scrolling sideways.
/// What goes in each part is what the features put in the slots; this draws no feature.
class IdentityHeaderBlock extends StatelessWidget {
  const IdentityHeaderBlock({
    super.key,
    required this.subject,
    required this.name,
    required this.nameStyle,
    this.surface = IdentitySurface.photo,
    this.copyable = true,
    this.onTapStrip,
  });

  final IdentitySubject subject;
  final String name;
  final TextStyle nameStyle;
  final IdentitySurface surface;
  final bool copyable;
  final VoidCallback? onTapStrip;

  @override
  Widget build(BuildContext context) => identityLoaded(subject: subject, listens: true, builder: (s) => _draw(context, s));

  Widget _draw(BuildContext context, IdentitySubject subject) {
    final gap = IdentityTokens.runGap.h;
    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _NameAndTags(name: name, style: nameStyle, tags: IdentityTags.partsOf(context, subject)),
        // the data rows, and beside them on the other side of the avatar the lead mark, large; the rows start at the name's edge
        Row(
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            Expanded(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  IdentityRow(
                    key: const ValueKey('identity_header_chips'),
                    subject: subject,
                    surface: surface,
                    dense: true,
                    copyable: copyable,
                    marks: false,
                    listens: false,
                    topGap: gap,
                    alignment: WrapAlignment.start,
                  ),
                  IdentityRow(
                    key: const ValueKey('identity_header_marks'),
                    subject: subject,
                    surface: surface,
                    dense: true,
                    chips: false,
                    leadMarks: false,
                    markHeight: IdentityTokens.headerMark,
                    listens: false,
                    topGap: gap,
                    alignment: WrapAlignment.start,
                  ),
                  IdentityStrip(
                    key: const ValueKey('identity_header_strip'),
                    subject: subject,
                    listens: false,
                    topGap: gap,
                    onTap: onTapStrip,
                    itemSize: IdentityTokens.headerStrip,
                  ),
                ],
              ),
            ),
            IdentityLeadMark(key: const ValueKey('identity_header_lead'), subject: subject, height: IdentityTokens.headerLead, maxWidth: IdentityTokens.headerLeadMaxWidth),
          ],
        ),
      ],
    );
  }
}

/// The lead marks of a user (the marks ordered below [IdentityMarkEntry.leadBelow]) drawn large, each [height] high in its own shape, contained and
/// never wider than [maxWidth]; the gap before it is there only when there is one. A user with none takes no room.
class IdentityLeadMark extends StatelessWidget {
  const IdentityLeadMark({super.key, required this.subject, required this.height, required this.maxWidth, this.onPhoto = true});

  final IdentitySubject subject;
  final double height;
  final double maxWidth;
  final bool onPhoto;

  @override
  Widget build(BuildContext context) {
    final side = height.w;
    final style = IdentityMarkStyle(height: side, dense: false, onPhoto: onPhoto);
    final parts = <Widget>[];
    for (final entry in identityMarks.visible()) {
      if (!entry.isLead) continue;
      try {
        parts.addAll(entry.builder(context, subject, style) ?? const <Widget>[]);
      } catch (error, stack) {
        FlutterError.reportError(FlutterErrorDetails(
          exception: error,
          stack: stack,
          library: 'identity lead mark',
          context: ErrorDescription('while building the "${entry.id}" lead mark'),
        ));
      }
    }
    if (parts.isEmpty) return const SizedBox.shrink();
    return Padding(
      padding: EdgeInsetsDirectional.only(start: IdentityTokens.leadGap.w),
      child: ConstrainedBox(
        constraints: BoxConstraints(maxWidth: maxWidth.w, maxHeight: side),
        child: FittedBox(fit: BoxFit.contain, alignment: AlignmentDirectional.bottomEnd, child: Row(mainAxisSize: MainAxisSize.min, children: parts)),
      ),
    );
  }
}

/// The name, then the tags, in one wrapping run: a second line when they do not fit, and a scroll inside [IdentityTokens.headerNameLines]
/// lines and a half (the half row says there is more) when they still do not. The name never gets wider than the line (it ends with an ellipsis).
class _NameAndTags extends StatelessWidget {
  const _NameAndTags({required this.name, required this.style, required this.tags});

  final String name;
  final TextStyle style;
  final List<Widget> tags;

  @override
  Widget build(BuildContext context) {
    // the line height is set (not the font's own) so the first line's height, and with it the scroll cap, is known
    final lineStyle = style.copyWith(height: style.height ?? 1.3);
    final nameText = Text(name, key: const ValueKey('identity_header_name'), style: lineStyle, maxLines: 1, overflow: TextOverflow.ellipsis);
    if (tags.isEmpty) return nameText;
    final tag = IdentityTokens.headerTag.w;
    final gap = IdentityTokens.tagGap.w;
    // the system's text scale grows the name's line, and with it the cap below
    final nameLine = MediaQuery.textScalerOf(context).scale(lineStyle.fontSize ?? 14) * lineStyle.height!;
    final first = nameLine > tag ? nameLine : tag;
    return LayoutBuilder(builder: (context, c) {
      final run = Wrap(
        spacing: gap,
        runSpacing: gap,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          if (c.hasBoundedWidth) ConstrainedBox(constraints: BoxConstraints(maxWidth: c.maxWidth), child: nameText) else nameText,
          for (final t in tags) IdentityTags.boxed(t, size: tag, boxSide: IdentityTokens.tagItem.w),
        ],
      );
      return ConstrainedBox(
        constraints: BoxConstraints(maxHeight: first + (IdentityTokens.headerNameLines - 1) * (tag + gap) + gap + tag / 2),
        child: SingleChildScrollView(key: const ValueKey('identity_header_name_scroll'), physics: const ClampingScrollPhysics(), child: run),
      );
    });
  }
}

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/base/place_view.dart';
import 'package:general/src/core/base/places.dart';
import 'package:general/src/core/widgets/identity/identity_chip.dart';
import 'package:general/src/core/widgets/identity/identity_loaded.dart';
import 'package:general/src/core/widgets/identity/identity_mark_box.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';
import 'package:general/src/core/widgets/public_id/public_id_view.dart';

/// `[flag] [age + gender] [ID] [marks] [tail]`: the one identity line of a user, on the big profile, the small sheet and every user card.
/// The base draws the flag and the age/gender chips and the pill of every chip; the ID and the tail chip are put in by the features that own them
/// (a special ID, a rank mark) through [identityChips]. With no feature for the ID, the plain `publicId` is drawn: never the long account number.
/// An empty item is left out with no gap. The ID and `Lv.N` stay left-to-right in an Arabic row.
class IdentityRow extends StatelessWidget {
  const IdentityRow({
    super.key,
    required this.subject,
    this.surface = IdentitySurface.surface,
    this.dense = false,
    this.copyable = true,
    this.showTail = true,
    this.showId = true,
    this.marks = true,
    this.chips = true,
    this.topGap = 0,
    this.markHeight,
    this.leadMarks = true,
    this.showAge = true,
    this.markMinHeight,
    this.wrapMarks = false,
    this.markRunGap,
    this.listens = true,
    this.alignment = WrapAlignment.center,
  });

  final IdentitySubject subject;
  final IdentitySurface surface;

  /// 20 high, in a user card.
  final bool dense;

  /// False in a list row.
  final bool copyable;
  final bool showTail;

  /// False where the ID has its own line (the small sheet draws it under the name).
  final bool showId;

  /// The marks, plates and rank pictures (features fill [identityMarks]).
  final bool marks;

  /// False draws the marks alone (the profile header puts the flag, age and ID on a line of their own above them).
  final bool chips;

  /// Space above the row, there only when the row draws something.
  final double topGap;

  /// The marks' height in dp before ScreenUtil; null is the standard one of the row's size.
  final double? markHeight;

  /// False leaves the lead marks (order below [IdentityMarkEntry.leadBelow]) out: the profile header draws those large on their own.
  final bool leadMarks;

  /// False leaves the age and gender chip out (the Me tab shows limited data).
  final bool showAge;

  /// The least a mark is shrunk to before the marks scroll (or wrap, with [wrapMarks]), in dp before ScreenUtil; null is the standard of the row's size.
  final double? markMinHeight;

  /// True: marks that still do not fit at their least height wrap onto a second line instead of scrolling sideways (the Me tab).
  final bool wrapMarks;

  /// The space between two wrapped lines of marks (dp before ScreenUtil); null is half the gap.
  final double? markRunGap;

  /// False when a parent (the [IdentityBlock]) already listens to the directory for this user and hands the row the loaded subject: one listener, not two.
  final bool listens;
  final WrapAlignment alignment;

  static const String _flagPlace = 'user.flag';

  // flag, age/gender, ID, then the marks, then the tail chip: the order is the base's, a feature's order only sorts inside its own group.
  static const int _orderFlag = 10;
  static const int _orderAge = 20;
  static const int _orderId = 30;
  static const int _orderTail = 100000;

  @override
  Widget build(BuildContext context) {
    return identityLoaded(subject: subject, listens: listens, builder: (s) => _draw(context, s));
  }

  Widget _draw(BuildContext context, IdentitySubject subject) {
    final row = _drawRow(context, subject);
    return topGap == 0 || row is SizedBox ? row : Padding(padding: EdgeInsets.only(top: topGap), child: row);
  }

  Widget _drawRow(BuildContext context, IdentitySubject subject) {
    final style = IdentityTokens.style(surface: surface, dense: dense, copyable: copyable);
    final items = <(int, Widget)>[];

    void put(int order, String id, IdentityChipContent? content, {double? padH}) {
      if (content == null || content.isEmpty) return;
      items.add((
        order,
        IdentityChip(key: ValueKey('identity_$id'), content: content, surface: surface, dense: dense, copyable: copyable, padH: padH),
      ));
    }

    final taken = <String>{};
    for (final entry in (chips ? identityChips.visible() : const <IdentityChipEntry>[])) {
      if (entry.id == 'tail' && !showTail) continue;
      if (entry.id == 'id' && !showId) continue;
      IdentityChipContent? content;
      try {
        content = entry.builder(context, subject, style);
      } catch (error, stack) {
        FlutterError.reportError(FlutterErrorDetails(
          exception: error,
          stack: stack,
          library: 'identity row',
          context: ErrorDescription('while building the "${entry.id}" identity chip'),
        ));
      }
      if (content != null && !content.isEmpty) {
        taken.add(entry.id);
        put(entry.id == 'id' ? _orderId : (entry.id == 'tail' ? _orderTail : entry.order), entry.id, content);
      }
    }

    // the marks are built ONCE per build, at full height: the fit below scales them, it never asks the features again
    final markSide = ((markHeight ?? (dense ? IdentityTokens.denseMarkHeight : IdentityTokens.markHeight))).w;
    final minMarkHeight = (markMinHeight ?? (dense ? IdentityTokens.denseMarkMinHeight : IdentityTokens.markMinHeight)).w;
    final markParts = <_Mark>[];
    if (marks) {
      final markStyle = IdentityMarkStyle(height: markSide, dense: dense, onPhoto: surface == IdentitySurface.photo);
      for (final entry in identityMarks.visible()) {
        if (!leadMarks && entry.isLead) continue;
        List<Widget>? built;
        try {
          built = entry.builder(context, subject, markStyle);
        } catch (error, stack) {
          FlutterError.reportError(FlutterErrorDetails(
            exception: error,
            stack: stack,
            library: 'identity row',
            context: ErrorDescription('while building the "${entry.id}" identity mark'),
          ));
        }
        if (built == null) continue;
        for (var i = 0; i < built.length; i++) {
          final w = built[i];
          markParts.add(_Mark(
            key: ValueKey('identity_mark_${entry.id}_$i'),
            child: w,
            width: w is IdentityMarkBox ? w.width : markSide,
            height: w is IdentityMarkBox ? w.height : markSide,
          ));
        }
      }
    }
    final hasMarks = markParts.isNotEmpty;

    if (chips) {
      if (showId && !taken.contains('id') && subject.publicId.isNotEmpty) put(_orderId, 'id', _idContent(style));
      put(_orderFlag, 'flag', _flagContent(style), padH: dense ? null : IdentityTokens.flagPadH);
      if (showAge) put(_orderAge, 'age_gender', _ageGender(style));
    }

    if (items.isEmpty && !hasMarks) return const SizedBox.shrink();
    items.sort((a, b) => a.$1.compareTo(b.$1));
    final gap = IdentityTokens.gap.w;
    if (!hasMarks) {
      return Wrap(
        alignment: alignment,
        crossAxisAlignment: WrapCrossAlignment.center,
        spacing: gap,
        runSpacing: IdentityTokens.runGap.w,
        children: [for (final i in items) i.$2],
      );
    }

    // With marks the row is ONE line, never wrapped: the chips keep their size, the marks (what is left of the width) shrink to a readable
    // minimum height and then scroll sideways, the last thing in the row.
    final before = [for (final i in items) if (i.$1 < _orderTail) i.$2];
    final tail = [for (final i in items) if (i.$1 >= _orderTail) i.$2];
    final main = switch (alignment) {
      WrapAlignment.center => MainAxisAlignment.center,
      WrapAlignment.end => MainAxisAlignment.end,
      _ => MainAxisAlignment.start,
    };
    return LayoutBuilder(builder: (context, c) {
      final bounded = c.hasBoundedWidth;
      final area = _MarksArea(parts: markParts, height: markSide, minHeight: minMarkHeight, gap: gap, runGap: markRunGap?.w ?? gap / 2, wrap: wrapMarks);
      return Row(
        mainAxisSize: bounded ? MainAxisSize.max : MainAxisSize.min,
        mainAxisAlignment: main,
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [
          for (var i = 0; i < before.length; i++) ...[if (i > 0) SizedBox(width: gap), before[i]],
          if (before.isNotEmpty) SizedBox(width: gap),
          if (bounded) Flexible(child: area) else area,
          for (final t in tail) ...[SizedBox(width: gap), t],
        ],
      );
    });
  }

  IdentityChipContent _idContent(IdentityChipStyle style) {
    return IdentityChipContent(
      ltr: true,
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Flexible(
          child: PublicIdView(
            value: subject.publicId,
            extras: subject.extras,
            copyable: style.copyable,
            animate: false,
            inChip: true,
            surface: style.fill,
            plainColor: style.ink,
            mainAxisAlignment: MainAxisAlignment.start,
            textStyle: TextStyle(fontSize: IdentityTokens.textSize(style), fontWeight: FontWeight.w700, color: style.ink),
          ),
        ),
      ]),
    );
  }

  IdentityChipContent? _flagContent(IdentityChipStyle style) {
    if (subject.flagHidden) return null;
    final iso = subject.flagIso ?? '';
    final photo = subject.flagImage ?? '';
    if (iso.isEmpty && photo.isEmpty) return null;
    if (Places.entries(_flagPlace).isEmpty) return null;
    final scale = style.dense ? IdentityTokens.denseIcon / IdentityTokens.icon : 1.0;
    return IdentityChipContent(
      leading: PlaceView(_flagPlace, args: {
        'iso': iso,
        'photo': photo,
        'hidden': false,
        'height': (IdentityTokens.flagHeight * scale).w,
        'width': (IdentityTokens.flagWidth * scale).w,
        'radius': 2.0,
        'cover': true,
      }),
    );
  }

  IdentityChipContent? _ageGender(IdentityChipStyle style) {
    final gender = subject.gender;
    if (gender != 1 && gender != 2) return null;
    final age = subject.age ?? 0;
    return IdentityChipContent(
      ltr: true,
      leading: Icon(gender == 1 ? Icons.male : Icons.female, size: style.iconSize.w, color: IdentityTokens.genderMark(gender!, style)),
      label: age > 0 ? '$age' : null,
    );
  }
}

class _Mark {
  const _Mark({required this.key, required this.child, required this.width, required this.height});

  final Key key;
  final Widget child;
  final double width;
  final double height;
}

/// The marks of a row, already built at [height]: when they do not fit the width left they are scaled down (never below [minHeight], the
/// least that can be read) without being built again, and when they still do not fit they scroll sideways. A mark is an `IdentityMarkBox`
/// so its width is known.
class _MarksArea extends StatelessWidget {
  const _MarksArea({required this.parts, required this.height, required this.minHeight, required this.gap, required this.runGap, this.wrap = false});

  final List<_Mark> parts;
  final double height;
  final double minHeight;
  final double gap;
  final double runGap;
  final bool wrap;

  @override
  Widget build(BuildContext context) {
    final fixed = gap * (parts.length - 1);
    final natural = parts.fold<double>(0, (sum, m) => sum + m.width) + fixed;
    return LayoutBuilder(builder: (context, c) {
      var scale = 1.0;
      if (c.hasBoundedWidth && natural > c.maxWidth) {
        scale = ((c.maxWidth - fixed) / (natural - fixed)).clamp(minHeight / height, 1.0);
      }
      final widgets = [
        for (final m in parts)
          KeyedSubtree(
            key: m.key,
            child: scale == 1.0
                ? m.child
                : SizedBox(
                    width: m.width * scale,
                    height: m.height * scale,
                    child: FittedBox(fit: BoxFit.contain, child: SizedBox(width: m.width, height: m.height, child: m.child)),
                  ),
          ),
      ];
      final row = Row(mainAxisSize: MainAxisSize.min, children: [
        for (var i = 0; i < widgets.length; i++) ...[if (i > 0) SizedBox(width: gap), widgets[i]],
      ]);
      final shown = parts.fold<double>(0, (sum, m) => sum + m.width * scale) + fixed;
      if (wrap && c.hasBoundedWidth && shown > c.maxWidth + 0.5) {
        return Wrap(key: const ValueKey('identity_marks_wrap'), spacing: gap, runSpacing: runGap, crossAxisAlignment: WrapCrossAlignment.center, children: widgets);
      }
      if (c.hasBoundedWidth && shown > c.maxWidth + 0.5) {
        return SingleChildScrollView(key: const ValueKey('identity_marks_scroll'), scrollDirection: Axis.horizontal, physics: const ClampingScrollPhysics(), child: row);
      }
      // a mark that is not an IdentityMarkBox has a width the row cannot know: it never overflows the line, it just does not scroll
      return SingleChildScrollView(scrollDirection: Axis.horizontal, physics: const NeverScrollableScrollPhysics(), child: row);
    });
  }
}

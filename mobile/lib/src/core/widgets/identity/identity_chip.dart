import 'dart:math' as math;

import 'package:flutter/material.dart';
import 'package:flutter_screenutil/flutter_screenutil.dart';
import 'package:general/src/core/ui/app_tokens.dart';
import 'package:general/src/core/ui/color_manager.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';

/// What the chips sit on: a card / sheet / page, or the picture behind the big profile's header.
enum IdentitySurface { surface, photo }

/// The numbers of the identity chips (dp before ScreenUtil). Screens never write these.
abstract final class IdentityTokens {
  static const double chipHeight = 24;
  static const double denseHeight = 20;
  static const double border = 1;
  static const double padH = 8;
  static const double flagPadH = 7;
  static const double densePadH = 6;
  static const double innerGap = 4;
  static const double gap = 6;
  static const double runGap = 6;
  static const double icon = 14;
  static const double denseIcon = 12;
  static const double flagWidth = 18;
  static const double flagHeight = 12;
  static const double font = 12;
  static const double denseFont = 11;
  static const double lineHeight = 16 / 12;
  static const double stripItem = 32;
  static const double stripGap = 6;
  static const double stripFade = 20;
  static const double stripTopGap = 8;
  static const double tagItem = 28;
  static const double tagGap = 6;

  /// The profile header's smaller sizes: a tag beside the name, an item of the strip, and how many lines the name and its tags take before they scroll.
  static const double headerTag = 24;
  static const double headerStrip = 26;
  static const double headerMark = 20;

  /// The lead mark (a rank badge) of the profile header, drawn large on the side opposite the avatar; its width is capped at [headerLeadMaxWidth].
  static const double headerLead = 88;
  static const double headerLeadMaxWidth = 130;

  /// The space between a lead mark and the nearest chip, row or tag.
  static const double leadGap = 8;

  /// The same lead mark in the small profile sheet: smaller, beside the rows.
  static const double sheetLead = 56;
  static const double sheetLeadMaxWidth = 84;

  /// The level plates of the Me tab: 18 (the owner found 22 too large on 11-21; 16 would put the digits of the picture under 7 dp, see the card); when they do not fit a line they wrap to a second line at the same size, never cut.
  static const double meMark = 18;
  static const double meMarkMin = 18;

  /// The space between two wrapped lines of the Me tab's level plates.
  static const double meMarkRunGap = 4;
  static const int headerNameLines = 2;
  static const double markHeight = 22;
  static const double denseMarkHeight = 18;

  /// The smallest a mark is drawn before the marks scroll sideways instead.
  static const double markMinHeight = 14;
  static const double denseMarkMinHeight = 12;

  /// The chip text size: a standard chip (not dense) is never smaller than its 12 on a narrow screen (12.sp is 11.5 at 360); a dense chip keeps the scaled size.
  static double textSize(IdentityChipStyle s) => s.dense ? s.fontSize.sp : math.max(s.fontSize.sp, s.fontSize);

  static IdentityChipStyle style({IdentitySurface surface = IdentitySurface.surface, bool dense = false, bool copyable = true}) {
    final photo = surface == IdentitySurface.photo;
    return IdentityChipStyle(
      fill: photo ? AppRole.coverScrimStrong : ColorManager.fieldFill,
      border: photo ? AppRole.onDark.withValues(alpha: 0.28) : ColorManager.cardBorderColor,
      ink: photo ? AppRole.onDark : AppRole.textPrimary,
      height: dense ? denseHeight : chipHeight,
      iconSize: dense ? denseIcon : icon,
      fontSize: dense ? denseFont : font,
      padH: dense ? densePadH : padH,
      dense: dense,
      onPhoto: photo,
      copyable: copyable,
    );
  }

  /// The male / female mark: the panel's `info` / accent colours held at 4.5:1 on the chip fill; white on a photo (the meaning is in the shape).
  static Color genderMark(int gender, IdentityChipStyle style) {
    if (style.onPhoto) return style.ink;
    return ColorManager.tintedInk(style.ink, gender == 1 ? AppRole.info : AppRole.accent, share: 1, over: [style.fill]);
  }
}

/// The ONE pill every identity item (ID, flag, age and gender, a feature's own) is drawn in. A screen never paints its own
/// age or ID chip; it puts content in this.
class IdentityChip extends StatelessWidget {
  const IdentityChip({
    super.key,
    required this.content,
    this.surface = IdentitySurface.surface,
    this.dense = false,
    this.copyable = true,
    this.padH,
  });

  final IdentityChipContent content;
  final IdentitySurface surface;
  final bool dense;
  final bool copyable;

  /// The flag alone sits in a chip a point narrower on each side.
  final double? padH;

  @override
  Widget build(BuildContext context) {
    final s = IdentityTokens.style(surface: surface, dense: dense, copyable: copyable);
    final fill = content.fill ?? s.fill;
    final border = content.border ?? s.border;
    final text = TextStyle(
      fontSize: IdentityTokens.textSize(s),
      height: IdentityTokens.lineHeight,
      fontWeight: FontWeight.w600,
      color: s.ink,
      fontFeatures: const [FontFeature.tabularFigures()],
    );
    final hasText = content.child != null || (content.label != null && content.label!.isNotEmpty);
    final parts = <Widget>[
      if (content.leading != null) content.leading!,
      if (content.leading != null && hasText) SizedBox(width: IdentityTokens.innerGap.w),
      if (content.child != null) Flexible(child: content.child!),
      if (content.label != null && content.label!.isNotEmpty) Flexible(child: Text(content.label!, maxLines: 1, overflow: TextOverflow.ellipsis)),
    ];
    Widget body = Row(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.center, children: parts);
    if (content.ltr) body = Directionality(textDirection: TextDirection.ltr, child: body);
    return Container(
      height: s.height.w,
      padding: EdgeInsetsDirectional.symmetric(horizontal: (padH ?? s.padH).w),
      decoration: BoxDecoration(
        color: fill,
        borderRadius: BorderRadius.circular((s.height / 2).w),
        border: Border.all(color: border, width: IdentityTokens.border),
      ),
      child: DefaultTextStyle.merge(
        style: text,
        child: IconTheme(
          data: IconThemeData(color: s.ink, size: s.iconSize.w),
          child: body,
        ),
      ),
    );
  }
}

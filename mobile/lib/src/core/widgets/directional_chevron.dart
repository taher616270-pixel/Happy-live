import 'package:flutter/material.dart';

/// The two chevrons of the kit, each named for what it does and not for where it points:
///
/// - [BackChevron]     → the "go back" affordance (leading app-bar button): toward the start side, left in LTR and right in RTL.
/// - [ForwardChevron]  → the "drill-in / trailing" affordance (list rows): toward the end side, right in LTR and left in RTL.
///
/// [Icons.arrow_back_ios] and [Icons.arrow_forward_ios] are `matchTextDirection` glyphs: [Icon] mirrors them by itself under an RTL
/// [Directionality]. So the glyph is NOT chosen by the reading direction here; choosing it as well mirrored it twice, and in Arabic the
/// chevron of every menu row pointed right, at the text. The same goes for every arrow and chevron of Material: pass one glyph and let
/// the [Icon] flip it.
class BackChevron extends StatelessWidget {
  const BackChevron({super.key, this.size, this.color});

  final double? size;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    return Icon(Icons.arrow_back_ios, size: size, color: color);
  }
}

class ForwardChevron extends StatelessWidget {
  const ForwardChevron({super.key, this.size, this.color});

  final double? size;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    return Icon(Icons.arrow_forward_ios, size: size, color: color);
  }
}

import 'package:general/src/core/index.dart';

/// A small state chip (active, frozen, pending, accepted, rejected, "you", "user") of the kit's [AppMiniLabel], in its tones ([AppMiniLabelTone]: accent,
/// warning, danger, neutral...): the same fill and the same ink ([ColorManager.inkOnOwnWash]), so a state is the same everywhere. As wide as its text.
/// A label with no Arabic word in it ("+12%", "PNG") reads left to right in either direction. [onAccent] is for a chip on the accent fill of [AppBalanceCard].
class AppStatusChip extends StatelessWidget {
  const AppStatusChip({super.key, required this.label, this.tone = AppMiniLabelTone.neutral, this.translate = false, this.onAccent = false});

  final String label;
  final AppMiniLabelTone tone;
  final bool translate;
  final bool onAccent;

  @override
  Widget build(BuildContext context) {
    final String text = translate ? label.tr() : label;
    return AppMiniLabel(label: text, tone: tone, onAccent: onAccent, textDirection: AppBidi.hasArabic(text) ? null : TextDirection.ltr);
  }
}

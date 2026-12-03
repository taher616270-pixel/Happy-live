part of 'package:general/src/features/setting/presentation/languages/view/language_screen.dart';

/// One row of the language list.
///
/// A language is a choice out of a set, not a switch: a tap means "this one",
/// always, even when it is the one already selected (the device's language is
/// preselected, and the user must be able to confirm it).
class LanguageScreenItem extends StatelessWidget {
  final String title;
  final bool currentValue;
  final VoidCallback onSelected;

  const LanguageScreenItem({
    super.key,
    required this.title,
    required this.currentValue,
    required this.onSelected,
  });

  @override
  Widget build(BuildContext context) {
    return AppRadioRow(
      label: title,
      selected: currentValue,
      onTap: onSelected,
    );
  }
}

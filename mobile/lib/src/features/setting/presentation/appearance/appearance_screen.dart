import 'package:general/src/core/index.dart';

/// The words for one look, as the appearance screen lists it and the account settings row shows the current one.
String themeChoiceLabel(ThemeChoice c) {
  switch (c) {
    case ThemeChoice.system:
      return StringManager.followDevice.tr();
    case ThemeChoice.light:
      return StringManager.lightMode.tr();
    case ThemeChoice.dark:
      return StringManager.darkMode.tr();
  }
}

/// Appearance: follow the device (the default), light, or dark. The pick is kept in
/// Hive by [AppThemeMode] and the app repaints in it.
class AppearanceScreen extends StatefulWidget {
  const AppearanceScreen({super.key, this.onApplied});

  /// What happens after a pick lands. Default: restart from the splash so every
  /// screen already on the stack is drawn again in the new look.
  final VoidCallback? onApplied;

  @override
  State<AppearanceScreen> createState() => _AppearanceScreenState();
}

class _AppearanceScreenState extends State<AppearanceScreen> {
  Future<void> _pick(ThemeChoice choice) async {
    if (choice == AppThemeMode.choice) return;
    await AppThemeMode.setChoice(choice);
    if (!mounted) return;
    setState(() {});
    final done = widget.onApplied;
    if (done != null) {
      done();
    } else {
      navKey.currentContext?.pushNamedAndRemoveUntil(Routes.splash);
    }
  }

  @override
  Widget build(BuildContext context) {
    final current = AppThemeMode.choice;
    return AppScaffold(
      title: StringManager.appearance.tr(),
      body: ListView(
        padding: context.paddingSymmetric(vertical: 10.h, horizontal: 10.w),
        children: [
          AppSection(
            children: [
              for (final choice in ThemeChoice.values)
                AppRadioRow(
                  key: ValueKey('appearance_${choice.name}'),
                  label: themeChoiceLabel(choice),
                  selected: choice == current,
                  onTap: () => _pick(choice),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

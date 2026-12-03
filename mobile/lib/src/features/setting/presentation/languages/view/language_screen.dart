import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/setting/presentation/languages/language_dispatch.dart';
import 'package:general/src/features/setting/setting.dart';

part 'widgets/language_screen_item.dart';

class LanguageScreen extends StatefulWidget {
  final bool isAfterSplash;
  const LanguageScreen({super.key, required this.isAfterSplash});

  @override
  State<LanguageScreen> createState() => _LanguageScreenState();
}

class _LanguageScreenState extends State<LanguageScreen> {
  late ValueNotifier<String> selectedLanguageNotifier;

  @override
  void initState() {
    super.initState();
    // Preselect whatever AppLanguage resolved at startup — the user's own
    // choice if they made one, otherwise the language of their device. The
    // list itself is the panel's enabled languages (LanguageCatalog), so adding
    // a language there never touches this screen.
    selectedLanguageNotifier = ValueNotifier<String>(AppLanguage.code);
  }

  void _saveLanguage() async {
    final selectedLanguage = selectedLanguageNotifier.value;
    // Picking from this screen is always an explicit choice: from now on the
    // device language is ignored. AppLanguage.change writes every storage at
    // once, so the UI, the API header and the layout direction stay in step.
    final changed = await AppLanguage.change(context, selectedLanguage);
    if (!mounted) return;
    if (!changed) {
      AppToast.error(context, StringManager.languageDownloadFailed.tr());
      return;
    }
    di<LanguageBloc>().add(ChangeLanguageEvent(selectedLanguage));
    if (widget.isAfterSplash) {
      navKey.currentContext?.pushNamedAndRemoveUntil(
          pendingFirstRunRoute() ?? Routes.welcome);
      await Methods.saveLanguageScreen();
    } else {
      context.pushReplacementNamedRoute(Routes.splash);
      dispatchLanguageChanged(selectedLanguage);
    }
  }

  @override
  Widget build(BuildContext context) {
    final languageBloc = di<LanguageBloc>();
    final languages = LanguageCatalog.available();

    return AppScaffold(
      title: StringManager.language.tr(),
      // A language is always selected — the device's on a first run, the user's
      // own afterwards — so this is never disabled and never hidden. Before it
      // existed the only way forward was tapping a row, which meant a user
      // whose language was already the right one had to pick a different one to
      // get past the screen.
      bottomNavigationBar: Padding(
        padding: context.paddingSymmetric(horizontal: 70.w, vertical: 30.h),
        child: AppButton(
          label: (widget.isAfterSplash ? StringManager.next : StringManager.save).tr(),
          onPressed: _saveLanguage,
        ),
      ),
      body: BlocBuilder<LanguageBloc, LanguageState>(
        bloc: languageBloc,
        buildWhen: (prev, curr) => false,
        builder: (context, state) {
          return ValueListenableBuilder<String>(
            valueListenable: selectedLanguageNotifier,
            builder: (context, selectedLanguage, child) {
              return ListView.builder(
                padding:
                    context.paddingSymmetric(vertical: 10.h, horizontal: 10.w),
                itemCount: languages.length,
                itemBuilder: (context, index) {
                  final language = languages[index];
                  return LanguageScreenItem(
                    // Each language is named in itself, so this label needs no
                    // translation and a new language adds no string to translate.
                    title: language.nativeName,
                    currentValue: selectedLanguage == language.code,
                    // Tapping only marks the choice. Confirming it is the
                    // button below, which is always available because a
                    // language is always selected — see the note on the
                    // bottomNavigationBar.
                    onSelected: () =>
                        selectedLanguageNotifier.value = language.code,
                  );
                },
              );
            },
          );
        },
      ),
    );
  }
}

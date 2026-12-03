import 'package:general/src/core/index.dart';

/// What the app shows while `AppBoot` holds the first screen back: the whole screen in one neutral colour with a loading circle in
/// the middle, no logo. The circle says the app is working and not stuck: an empty screen reads as a crash.
///
/// When the boot has stopped asking ([failed] turns true) the circle gives way to a retry icon on the same screen:
/// the texts of a language are one of the two things the boot is waiting for. Beside the icon, one sentence says why it is there.
///
/// That sentence is the one text of the app written in the code (owner decision 2026-11-05): when this screen shows, the phone has no
/// translations from the server yet, so there is nothing to ask for them. It is in the language of the phone where the server has
/// that language (today Arabic) and in English everywhere else. `i18n_coverage_test` allows exactly these two sentences, in this file.
///
/// It paints before any colour has reached the phone, so it reads no role, no theme and no brand: white on a phone in light
/// mode, black on a phone in dark mode, and the circle and the icon in the other one of the two. These two lines are the only
/// colours the app names itself (owner decision 2026-11-04); `core_no_fixed_colors_test` allows exactly them, in this file.
class AppBootScreen extends StatelessWidget {
  const AppBootScreen({super.key, this.failed, this.onRetry, this.brightness});

  /// Light or dark as the caller knows it (the app's own answer, handed in: this file reads no theme); null follows the phone.
  final Brightness? brightness;

  /// True once the boot has stopped asking: the retry icon shows instead of the circle. Null: the circle, always.
  final ValueListenable<bool>? failed;

  /// What a tap on the retry icon does: the boot asks again.
  final VoidCallback? onRetry;

  /// The sentence by language code of the phone; any other language gets [offlineSentenceFallback].
  @visibleForTesting
  static const Map<String, String> offlineSentences = {'ar': 'الإنترنت واقف أو ضعيف'}; // i18n-ok: the boot sentence, see above
  @visibleForTesting
  static const String offlineSentenceFallback = 'Internet is off or weak'; // i18n-ok: the boot sentence, see above

  /// The sentence and its reading direction for a phone language.
  @visibleForTesting
  static (String, TextDirection) offlineFor(String languageCode) {
    final sentence = offlineSentences[languageCode];
    if (sentence == null) return (offlineSentenceFallback, TextDirection.ltr);
    return (sentence, languageCode == 'ar' ? TextDirection.rtl : TextDirection.ltr);
  }

  static const Color _light = Colors.white;
  static const Color _dark = Colors.black;

  /// The circle's colour, worked out from the ground it sits on: whichever of the two screen colours stands apart from it.
  @visibleForTesting
  static Color circleOn(Color ground) => ground.computeLuminance() > 0.5 ? _dark : _light;

  @override
  Widget build(BuildContext context) {
    final dark = (brightness ?? MediaQuery.platformBrightnessOf(context)) == Brightness.dark;
    final ground = dark ? _dark : _light;
    final ink = circleOn(ground);
    final failed = this.failed;
    final (sentence, direction) = offlineFor(WidgetsBinding.instance.platformDispatcher.locale.languageCode);
    return Directionality(
      textDirection: direction,
      child: ColoredBox(
        color: ground,
        child: Center(
          child: failed == null
              ? _Circle(ink)
              : ValueListenableBuilder<bool>(
                  valueListenable: failed,
                  builder: (context, stopped, _) => stopped ? _Retry(ink, onRetry, sentence) : _Circle(ink),
                ),
        ),
      ),
    );
  }
}

class _Circle extends StatelessWidget {
  const _Circle(this.color);

  final Color color;

  @override
  Widget build(BuildContext context) => SizedBox.square(
        dimension: 32,
        // The kit's AppLoading takes its colour from a role and its size from ScreenUtil; nothing of either exists yet.
        child: CircularProgressIndicator(color: color, strokeWidth: 3), // ui-kit-ok: see above
      );
}

class _Retry extends StatelessWidget {
  const _Retry(this.color, this.onTap, this.sentence);

  final Color color;
  final VoidCallback? onTap;
  final String sentence;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.symmetric(horizontal: 24), // ui-kit-ok: no ScreenUtil before the boot
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Semantics(
              button: true,
              child: GestureDetector(
                behavior: HitTestBehavior.opaque,
                onTap: onTap,
                // A target of 56 around an icon of the circle's size, and no label of its own: the sentence below says it.
                child: SizedBox.square(
                  dimension: 56,
                  child: Center(child: Icon(Icons.refresh_rounded, size: 32, color: color)),
                ),
              ),
            ),
            const SizedBox(height: 8), // ui-kit-ok: no ScreenUtil before the boot
            Text(
              sentence,
              textAlign: TextAlign.center,
              style: TextStyle(color: color, fontSize: 16, fontWeight: FontWeight.w400, decoration: TextDecoration.none),
            ),
          ],
        ),
      );
}

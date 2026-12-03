import 'dart:async';

import 'package:general/src/core/index.dart';

/// The first start of the app. The app ships neither a translation file nor a colour, so before the first real screen the phone
/// needs two things: the panel's colours and the texts of one language. Every later start finds both stored (the last panel
/// answer, the language bundle) and goes straight in.
///
/// A phone that lacks one of them, or whose colour cache is damaged, asks the server behind [AppBootScreen]: [tries] times, a few
/// seconds apart. If it has not been answered by then it stops asking and the same screen offers a retry button (an icon, no
/// words: no language is on the phone yet). So a server that cannot give the colours, or no network, is never a loop of requests
/// and never a circle that turns for good.
///
/// A kept answer that lacks a role the app has since learnt does not stop the boot: [PanelColors.restoreCached] completes it from
/// its nearest roles, the app opens, and the panel is asked once, in the background, for the real value.
class AppBoot {
  AppBoot._();

  /// How many times the boot asks for what is missing, one try after the other, before it stops and offers the retry button.
  static const int tries = 3;

  /// Where a report of the boot goes (the log and the crash reports). A test replaces it.
  @visibleForTesting
  static void Function(Object error, StackTrace stack, {String? reason}) reportTo = Methods.recordNonFatal;

  /// True when what the first screen paints with and reads is already on the phone.
  static Future<bool> isReady() async => PanelColors.isLoaded && await LanguageBoot.isReady();

  /// Holds the first real screen back until [isReady]: puts [AppBootScreen] on screen through [show] and returns once the boot is
  /// done (it only returns when the colours and the texts are on the phone; the person's retry is the way out of a stopped boot).
  /// Returns false, showing nothing, when everything was already on the phone.
  ///
  /// [fetchColors] asks the panel for its colours and applies the answer. It says whether the panel replied at all (true even
  /// when the reply held no usable colours, which the boot reports once) or could not be reached (false).
  static Future<bool> gate({
    required void Function(Widget screen) show,
    required Future<bool> Function() fetchColors,
    DioFactory? dio,
    Duration retryEvery = const Duration(seconds: 3),
  }) async {
    final ready = await isReady();
    if (!ready) await _Boot(fetchColors, dio, retryEvery).run(show);
    if (PanelColors.keptAnswerWasShort) unawaited(_refresh(fetchColors));
    return !ready;
  }

  /// One ask of the panel, in the background, for the colours the phone completed itself from a short kept answer. A panel that
  /// cannot be reached leaves the completed colours as they are, and the next start asks again. Never throws.
  static Future<void> _refresh(Future<bool> Function() fetchColors) async {
    try {
      await fetchColors();
    } catch (error, stack) {
      reportTo(error, stack, reason: 'boot: the panel colours could not be refreshed');
    }
  }
}

/// One run of the boot: the tries, the retry button of the screen, and the one report of a reply with no colours in it.
class _Boot {
  _Boot(this._fetchColors, this._dio, this._retryEvery);

  final Future<bool> Function() _fetchColors;
  final DioFactory? _dio;
  final Duration _retryEvery;

  /// True while the boot has stopped asking and waits for the person: the screen shows the retry button instead of the circle.
  final ValueNotifier<bool> _failed = ValueNotifier<bool>(false);
  Completer<void>? _retry;
  bool _reportedNoColours = false;

  Future<void> run(void Function(Widget screen) show) async {
    show(AppBootScreen(failed: _failed, onRetry: _onRetry, brightness: AppThemeMode.brightness));
    while (true) {
      for (var n = 1; n <= AppBoot.tries; n++) {
        if (await _attempt()) return;
        if (n < AppBoot.tries) await Future<void>.delayed(_retryEvery);
      }
      _retry = Completer<void>();
      _failed.value = true;
      await _retry!.future;
      _failed.value = false;
    }
  }

  void _onRetry() {
    final retry = _retry;
    if (retry != null && !retry.isCompleted) retry.complete();
  }

  /// One try at whatever is still missing, the colours and the texts side by side. False when any of it could not be read.
  Future<bool> _attempt() async {
    final done = await Future.wait([_colors(), _texts()]);
    return done.every((ok) => ok);
  }

  /// A fetch that throws is a try that failed, not the end of the boot, and it is reported. A panel that replied with no usable
  /// colours (an older backend) is a try that failed too, reported once however many tries follow; one that could not be reached
  /// is not reported (the network is away, nothing is wrong with the panel).
  Future<bool> _colors() async {
    if (PanelColors.isLoaded) return true;
    var replied = false;
    try {
      replied = await _fetchColors();
    } catch (error, stack) {
      AppBoot.reportTo(error, stack, reason: 'boot: the panel colours could not be applied');
    }
    if (PanelColors.isLoaded) return true;
    if (replied && !_reportedNoColours) {
      _reportedNoColours = true;
      AppBoot.reportTo(
        StateError('The panel answered the colours request with no usable colours (no surface or no text colour in either look)'),
        StackTrace.current,
        reason: 'boot: the panel answered without colours',
      );
    }
    return false;
  }

  Future<bool> _texts() async => await LanguageBoot.isReady() || await LanguageBoot.attempt(dio: _dio);
}

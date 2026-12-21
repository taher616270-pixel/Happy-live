import 'package:general/src/features/games/games.dart';
import 'package:general/src/features/games_utd/games_utd_strings.dart';
import 'package:general/src/features/games_utd/web_view/game_loading_screen.dart';
import 'package:wakelock_plus/wakelock_plus.dart';
import 'package:webview_flutter/webview_flutter.dart';

/// What the player sees of the game: the loading screen, the game itself, or the error with a retry.
enum _GameStage { loading, ready, failed }

/// The provider's game in a web view, filling the space it is given. The controller is made once, so the game keeps
/// its state while the sheet around it is rebuilt or resized.
///
/// The error screen carries a close button, because the game's own back button never came: on a phone without a back
/// key the mini sheet closes in no other way.
class LeaderCCGameWebViewScreen extends StatefulWidget {
  final String gameUrl;

  const LeaderCCGameWebViewScreen({
    super.key,
    required this.gameUrl,
  });

  @override
  State<LeaderCCGameWebViewScreen> createState() =>
      _LeaderCCGameWebViewScreenState();
}

class _LeaderCCGameWebViewScreenState extends State<LeaderCCGameWebViewScreen> {
  /// iOS reports a load replaced by another one (a redirect) as an error of this code. It is not a failure.
  static const int _replacedLoad = -999;

  WebViewController? _controller;
  final ValueNotifier<_GameStage> _stage = ValueNotifier(_GameStage.loading);

  @override
  void initState() {
    super.initState();
    _open();
  }

  @override
  void dispose() {
    _stage.dispose();
    di<ExploreBloc>().add(const StopGameEvent());

    // The web cache is kept on purpose: the provider serves a game's files as immutable and changes the url for a new
    // version, so the second opening loads from the device. Clearing it would also empty the cache of every other web
    // view of the app.
    if (!ActiveSessions.any) WakelockPlus.disable();
    super.dispose();
  }

  void _show(_GameStage stage) {
    if (mounted) _stage.value = stage;
  }

  /// Starts the game, and starts it again after a failure.
  void _open() {
    _show(_GameStage.loading);
    try {
      (_controller ??= _newController()).loadRequest(Uri.parse(widget.gameUrl));
      WakelockPlus.enable();
    } catch (e) {
      Methods.printLog('The game could not start: ${e.runtimeType}');
      _show(_GameStage.failed);
    }
  }

  WebViewController _newController() {
    final controller = WebViewController();
    return controller
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(ColorManager.transparent)
      // The game calls it when the player asks for coins; the app has no answer to it yet.
      ..addJavaScriptChannel('pay', onMessageReceived: (_) {})
      ..addJavaScriptChannel('closeGame', onMessageReceived: (_) => _close())
      ..addJavaScriptChannel('loadComplete', onMessageReceived: (_) => _show(_GameStage.ready))
      ..setNavigationDelegate(
        NavigationDelegate(
          onPageFinished: (_) {
            // The web view also finishes the empty page it draws for a failed load.
            if (!mounted || _stage.value == _GameStage.failed) return;
            _show(_GameStage.ready);
            controller.runJavaScript('console.log = console.error = console.warn = function(){};');
          },
          onWebResourceError: (error) {
            if (error.isForMainFrame == false || error.errorCode == _replacedLoad) return;
            Methods.printLog('The game page failed to load: ${error.errorCode}');
            _show(_GameStage.failed);
          },
        ),
      );
  }

  void _close() {
    if (mounted) Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    return AppScaffold(
      showAppBar: false,
      backgroundColor: ColorManager.transparent,
      body: ValueListenableBuilder<_GameStage>(
        valueListenable: _stage,
        builder: (_, stage, __) {
          final controller = _controller;
          return Stack(
            children: [
              if (controller != null) WebViewWidget(controller: controller),
              if (stage == _GameStage.loading) const GameLoadingScreen(),
              if (stage == _GameStage.failed) ...[
                AppScaffold(
                  showAppBar: false,
                  body: AppErrorView(message: GamesUtdStrings.gameFailed, onRetry: _open),
                ),
                PositionedDirectional(
                  top: AppSpace.sm,
                  end: AppSpace.sm,
                  child: SafeArea(
                    child: AppIconButton(icon: Icons.close_rounded, semanticLabel: StringManager.close.tr(), onPressed: _close),
                  ),
                ),
              ],
            ],
          );
        },
      ),
    );
  }
}

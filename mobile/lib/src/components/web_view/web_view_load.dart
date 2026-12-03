import 'package:general/src/core/index.dart';

/// Where a page load is: shown at the first content, not at the end. No timer; the page the web view reports decides.
class WebViewLoadState extends ChangeNotifier {
  WebViewLoadState({bool loaded = false}) : _shown = loaded, _progress = loaded ? 100 : 0;

  /// The progress (0..100) at which the page already has its first content and the loading layer goes.
  static const int shownAtProgress = 60;

  bool _shown;
  bool _failed = false;
  int _progress;

  bool get shown => _shown;
  bool get failed => _failed;
  int get progress => _progress;

  void started() => _set(shown: false, failed: false, progress: 0);

  void onProgress(int percent) {
    if (_failed) return;
    _set(shown: _shown || percent >= shownAtProgress, failed: false, progress: percent);
  }

  void finished() {
    if (_failed) return;
    _set(shown: true, failed: false, progress: 100);
  }

  void fail() => _set(shown: false, failed: true, progress: _progress);

  bool _disposed = false;

  @override
  void dispose() {
    _disposed = true;
    super.dispose();
  }

  void _set({required bool shown, required bool failed, required int progress}) {
    if (_disposed) return;
    if (shown == _shown && failed == _failed && progress == _progress) return;
    _shown = shown;
    _failed = failed;
    _progress = progress;
    notifyListeners();
  }
}

/// Over the web view: the kit loader until the first content, a thin bar at the top while the page loads, a message and a retry when it failed.
class WebViewLoadOverlay extends StatelessWidget {
  const WebViewLoadOverlay({super.key, required this.state, required this.onRetry});

  final WebViewLoadState state;
  final VoidCallback onRetry;

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: state,
      builder: (context, _) {
        if (state.failed) {
          return Positioned.fill(
            child: ColoredBox(
              color: ColorManager.scaffoldBgAlt,
              child: Center(
                child: Padding(
                  padding: EdgeInsets.all(AppSpace.xxl.w),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      TextWidget(StringManager.couldNotLoad, textAlign: TextAlign.center, style: context.bodyMedium.colorExt(AppRole.textSecondary)),
                      SizedBox(height: AppSpace.lg.h),
                      AppButton(label: StringManager.tryAgain, onPressed: onRetry, expand: false, size: AppButtonSize.sm),
                    ],
                  ),
                ),
              ),
            ),
          );
        }
        return Positioned.fill(
          child: Stack(
            children: [
              if (!state.shown) Positioned.fill(child: ColoredBox(color: ColorManager.scaffoldBgAlt, child: const AppLoading())),
              if (state.progress < 100)
                Positioned(
                  top: 0,
                  left: 0,
                  right: 0,
                  child: IgnorePointer(
                    child: AppProgress.linear(
                      key: const ValueKey('web_view_progress'),
                      value: state.progress / 100,
                      height: 2,
                      backgroundColor: Colors.transparent,
                    ),
                  ),
                ),
            ],
          ),
        );
      },
    );
  }
}

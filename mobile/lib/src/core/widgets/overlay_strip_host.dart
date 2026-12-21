import 'package:general/src/core/base/app_window.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/base/strip_queue.dart';
import 'package:general/src/core/index.dart';

/// The app-wide strip place: draws [child] and, over it, the item the
/// [StripQueue] is showing, through the [StripRenderer] registered for its
/// kind. It names no feature: whoever owns a kind registers its renderer and
/// sends the content (over the `ticker` channel or into the queue).
class OverlayStripHost extends StatelessWidget {
  const OverlayStripHost({super.key, this.child});

  final Widget? child;

  /// Screens that keep gated strips away by themselves; a screen of a feature adds its own through [stripGates].
  static const Set<String> _quietRoutes = {Routes.languageScreen, Routes.firstInfo};

  /// Whether the visible screen lets gated strips through. A tab that sets
  /// [NavTab.hidesOverlayStrips] keeps its full-screen feed clear, but only
  /// while the layout itself is the visible route: a screen pushed on top of
  /// that tab shows strips.
  static bool screenAllowsStrips(
      bool tabHidesStrips, String? route, bool floating) {
    final tabSuppressed = tabHidesStrips && route == Routes.layout;
    return !tabSuppressed &&
        !_quietRoutes.contains(route) &&
        !stripGates.visible().any((g) => g.blocks(route)) &&
        route != '/' &&
        !floating;
  }

  @override
  Widget build(BuildContext context) {
    return Stack(
      children: [
        child ?? const SizedBox.shrink(),
        // Re-evaluated on every route change and window-mode flip, not only on tab
        // changes: a frozen first evaluation (splash on top at cold start)
        // once suppressed every strip for the whole session.
        ListenableBuilder(
          listenable: Listenable.merge([NavObserver.currentRoute, AppWindow.floating]),
          builder: (context, _) => BlocBuilder<LayoutBloc, LayoutState>(
            bloc: di<LayoutBloc>(),
            buildWhen: (prev, curr) => prev.tabId != curr.tabId,
            builder: (context, layout) {
              final open = screenAllowsStrips(
                  navTabById(layout.tabId)?.hidesOverlayStrips ?? false,
                  NavObserver.currentRoute.value,
                  AppWindow.floating.value);
              return ValueListenableBuilder<StripItem?>(
                valueListenable: StripQueue.current,
                builder: (context, item, _) {
                  if (item == null) return const SizedBox.shrink();
                  StripRenderer? renderer;
                  for (final r in stripRenderers.visible()) {
                    if (r.id == item.kind) {
                      renderer = r;
                      break;
                    }
                  }
                  if (renderer == null) {
                    // Nobody draws this kind (its feature is not installed or
                    // is closed): skip it so the line keeps moving.
                    WidgetsBinding.instance.addPostFrameCallback((_) {
                      if (identical(StripQueue.current.value, item)) {
                        StripQueue.dismissCurrent();
                      }
                    });
                    return const SizedBox.shrink();
                  }
                  if (!open && renderer.gated) return const SizedBox.shrink();
                  // Its own element: a renderer that throws while building
                  // shows Flutter's error box in its place.
                  return Builder(
                    key: ValueKey('strip_${item.id}'),
                    builder: (context) => renderer!
                        .builder(context, item, StripQueue.dismissCurrent),
                  );
                },
              );
            },
          ),
        ),
      ],
    );
  }
}

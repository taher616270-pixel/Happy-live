import 'package:general/src/core/base/app_window.dart';
import 'package:general/src/core/base/nav_tab.dart';
import 'package:general/src/core/base/slots.dart';
import 'package:general/src/core/base/strip_queue.dart';
import 'package:general/src/core/index.dart';

/// The app-wide strip place: draws [child] and, over it, every visible
/// [StripRenderer] in order. A renderer draws its own banners (its feature
/// feeds it); the [StripQueue]'s current item is handed to the renderer of its
/// kind only. It names no feature.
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
                  final renderers = stripRenderers.visible();
                  if (item != null && !renderers.any((r) => r.id == item.kind)) {
                    // Nobody draws this kind (its feature is not installed or
                    // is closed): skip it so the line keeps moving.
                    WidgetsBinding.instance.addPostFrameCallback((_) {
                      if (identical(StripQueue.current.value, item)) {
                        StripQueue.dismissCurrent();
                      }
                    });
                  }
                  // The layer covers the screen and takes no room of its own: a
                  // renderer's Positioned is placed against the whole screen even
                  // while another one draws an empty box, and where nothing is
                  // drawn a touch reaches the screen below.
                  return Positioned.fill(
                    child: Stack(
                      children: [
                        for (final r in renderers)
                          if (open || !r.gated)
                            // Its own element (a fresh one per queue item): a
                            // renderer that throws while building shows Flutter's
                            // error box in its place, the others keep drawing.
                            Builder(
                              key: ValueKey(item != null && item.kind == r.id
                                  ? 'strip_${r.id}_${item.id}'
                                  : 'strip_${r.id}'),
                              builder: (context) => r.builder(
                                  context,
                                  item != null && item.kind == r.id ? item : null,
                                  StripQueue.dismissCurrent),
                            ),
                      ],
                    ),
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

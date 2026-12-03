import 'dart:async';

import 'package:general/src/core/index.dart';
import 'package:general/src/core/services/connectivity_service.dart';

/// The app-wide "No internet connection" strip. It sits ABOVE the app in layout, so it pushes the screens down
/// instead of covering their header. A screen that draws its own connection state (a "reconnecting" bar)
/// claims the port with [ConnectionBarPort.claim] / [OwnsConnectionBar] and the app-wide strip stays out of its way.
class ConnectionBarPort {
  ConnectionBarPort._();

  static final ValueNotifier<int> _owners = ValueNotifier<int>(0);

  /// True while at least one visible screen draws its own connection bar.
  static ValueListenable<int> get owners => _owners;

  /// Returns the release callback. The change is published on a microtask: a screen claims in initState and
  /// releases in dispose, both inside the framework's build/finalize phases where listeners may not rebuild.
  static VoidCallback claim() {
    var released = false;
    _bump(1);
    return () {
      if (released) return;
      released = true;
      _bump(-1);
    };
  }

  static void _bump(int by) {
    scheduleMicrotask(() => _owners.value = (_owners.value + by).clamp(0, 1 << 20));
  }
}

/// Wrap a screen that has its own connection bar: while it is mounted the app-wide strip is hidden.
class OwnsConnectionBar extends StatefulWidget {
  const OwnsConnectionBar({super.key, required this.child});

  final Widget child;

  @override
  State<OwnsConnectionBar> createState() => _OwnsConnectionBarState();
}

class _OwnsConnectionBarState extends State<OwnsConnectionBar> {
  late final VoidCallback _release;

  @override
  void initState() {
    super.initState();
    _release = ConnectionBarPort.claim();
  }

  @override
  void dispose() {
    _release();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.child;
}

/// Lays [child] out below the strip. The child keeps the same place in the tree whether the strip is shown or not,
/// so no screen loses its state when the connection drops.
class ConnectionBarShell extends StatelessWidget {
  const ConnectionBarShell({super.key, required this.child, this.connection, this.initiallyConnected});

  final Widget child;

  /// Test seam; the app uses [ConnectivityService].
  final Stream<bool>? connection;
  final bool? initiallyConnected;

  @override
  Widget build(BuildContext context) {
    return StreamBuilder<bool>(
      stream: connection ?? ConnectivityService().connectionStream,
      initialData: initiallyConnected ?? ConnectivityService().isConnected,
      builder: (context, snapshot) {
        final offline = snapshot.data == false;
        return ValueListenableBuilder<int>(
          valueListenable: ConnectionBarPort.owners,
          builder: (context, owners, _) {
            final show = offline && owners == 0;
            return Column(
              children: [
                if (show) const _NoConnectionStrip() else const SizedBox.shrink(),
                Expanded(
                  // The strip already took the status-bar inset, so the screen below must not add it again.
                  child: MediaQuery.removePadding(context: context, removeTop: show, child: child),
                ),
              ],
            );
          },
        );
      },
    );
  }
}

class _NoConnectionStrip extends StatelessWidget {
  const _NoConnectionStrip();

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      color: AppRole.alertStrip,
      padding: EdgeInsets.only(top: MediaQuery.paddingOf(context).top),
      child: Padding(
        padding: EdgeInsets.symmetric(horizontal: AppSpace.md.w, vertical: AppSpace.sm.h),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(Icons.wifi_off, size: 16.w, color: AppRole.onDark),
            8.horizontalSpace,
            Flexible(
              child: Text(
                StringManager.noInternetConnection.tr(),
                textAlign: TextAlign.center,
                style: context.bodyMedium.copyWith(
                  fontSize: 13.sp,
                  color: AppRole.onDark,
                  fontWeight: FontWeight.w600,
                  decoration: TextDecoration.none,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

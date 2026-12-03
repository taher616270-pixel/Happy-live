import 'package:flutter/foundation.dart' show ValueListenable;
import 'package:flutter/widgets.dart';
import 'package:general/src/core/utils/app_lifecycle_signal.dart';
import 'package:general/src/features/room/presentation/home_rooms/room_list_warmer.dart';

/// Whether the rooms tab is the one in front on the bottom bar. A shell that keeps its pages alive (an IndexedStack) leaves the rooms page mounted
/// and ticking behind another tab, so the page cannot tell by itself; the tab's own enter/leave hooks say it. True until told otherwise: a shell
/// that drops the page when the tab goes needs no signal (the page is gone and the warm-up with it).
abstract final class RoomTabInFront {
  const RoomTabInFront._();

  static final ValueNotifier<bool> value = ValueNotifier<bool>(true);
}

/// Keeps the connection warm only while the rooms list is in front of the user: the app is in the foreground, the rooms tab is the one in front
/// ([RoomTabInFront]), and no screen covers the page (a covered route is not ticking: [TickerMode] is off for it). Each of the three stops the
/// warm-up and starts it again by itself.
class RoomListWarmGate extends StatefulWidget {
  const RoomListWarmGate({super.key, required this.child, this.enabled = true, this.warmer, this.lifecycle, this.tabInFront});

  /// False when the home carries no rooms tab: there is no list to warm for.
  final bool enabled;

  final Widget child;

  /// Null = the app's own [roomListWarmer].
  final RoomListWarmer? warmer;

  /// Null = [AppLifecycleSignal.state].
  final ValueListenable<AppLifecycleState>? lifecycle;

  /// Null = [RoomTabInFront.value].
  final ValueListenable<bool>? tabInFront;

  @override
  State<RoomListWarmGate> createState() => _RoomListWarmGateState();
}

class _RoomListWarmGateState extends State<RoomListWarmGate> {
  ValueListenable<TickerModeData>? _inFront;
  late ValueListenable<AppLifecycleState> _lifecycle;
  late ValueListenable<bool> _tab;
  bool _warming = false;

  RoomListWarmer get _warmer => widget.warmer ?? roomListWarmer;

  @override
  void initState() {
    super.initState();
    _lifecycle = widget.lifecycle ?? AppLifecycleSignal.state;
    _lifecycle.addListener(_sync);
    _tab = widget.tabInFront ?? RoomTabInFront.value;
    _tab.addListener(_sync);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final next = TickerMode.getValuesNotifier(context);
    if (!identical(next, _inFront)) {
      _inFront?.removeListener(_sync);
      _inFront = next..addListener(_sync);
    }
    _sync();
  }

  /// The user can see this list and the app is not in the background (a transient `inactive` is not the background).
  bool get _wanted =>
      widget.enabled && _tab.value && (_inFront?.value.enabled ?? false) && _lifecycle.value != AppLifecycleState.paused && _lifecycle.value != AppLifecycleState.hidden && _lifecycle.value != AppLifecycleState.detached;

  void _sync() {
    final want = _wanted;
    if (want == _warming) return;
    _warming = want;
    want ? _warmer.shown() : _warmer.left();
  }

  @override
  void didUpdateWidget(covariant RoomListWarmGate old) {
    super.didUpdateWidget(old);
    _sync();
  }

  @override
  void dispose() {
    _inFront?.removeListener(_sync);
    _lifecycle.removeListener(_sync);
    _tab.removeListener(_sync);
    if (_warming) _warmer.left();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.child;
}

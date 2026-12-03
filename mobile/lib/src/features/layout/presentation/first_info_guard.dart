import 'dart:async';

import 'package:general/src/core/base/first_info_gate.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/core/user_data/user_data_bloc.dart';

/// Holds the app back from its first frame until the server has said whether the person must give details first
/// ([FirstInfoGate]): a loading screen while the first my-data answer is awaited, so the app never flashes before the
/// details screen. With no feature in [firstInfoPlace], or an account the server already cleared, [builder] draws at once.
/// If no answer comes in [wait] (offline) the app opens; a later answer still judges.
class FirstInfoGuard extends StatefulWidget {
  const FirstInfoGuard({super.key, required this.builder, this.wait = const Duration(seconds: 10)});

  final WidgetBuilder builder;
  final Duration wait;

  @override
  State<FirstInfoGuard> createState() => _FirstInfoGuardState();
}

class _FirstInfoGuardState extends State<FirstInfoGuard> {
  late bool _ready;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _ready = !FirstInfoGate.mustWaitForAnswer(MyDataModel.getInstance().id);
    if (_ready) return;
    FirstInfoGate.waiting = true;
    FirstInfoGate.answers.addListener(_answered);
    _timer = Timer(widget.wait, _timedOut);
    di<FetchUserDataBloc>().add(const FetchMyDataEvent(isLoading: false));
  }

  void _answered() {
    if (!FirstInfoGate.lastNeedsInfo) _open();
  }

  /// No answer in time: the app opens, and the question is asked again until the server answers.
  void _timedOut() {
    FirstInfoGate.failed();
    _open();
    FirstInfoGate.openedWithoutAnswer();
  }

  void _open() {
    _timer?.cancel();
    FirstInfoGate.waiting = false;
    FirstInfoGate.answers.removeListener(_answered);
    if (mounted && !_ready) setState(() => _ready = true);
  }

  @override
  void dispose() {
    _timer?.cancel();
    FirstInfoGate.waiting = false;
    FirstInfoGate.answers.removeListener(_answered);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) =>
      _ready ? widget.builder(context) : const Scaffold(body: Center(child: AppLoading()));
}

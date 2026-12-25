import 'dart:async';

import 'package:general/src/core/base/place_actions.dart';
import 'package:general/src/core/index.dart';

/// Stands where the countries of the `country.picker` place will be while the list is empty. The place says only what came, not that the request
/// failed: after [patience] the list is told as not loaded, with a retry that asks for it again.
class CountriesWait extends StatefulWidget {
  const CountriesWait({super.key});

  static const Duration patience = Duration(seconds: 8);

  @override
  State<CountriesWait> createState() => _CountriesWaitState();
}

class _CountriesWaitState extends State<CountriesWait> {
  Timer? _patience;
  bool _gaveUp = false;

  @override
  void initState() {
    super.initState();
    _wait();
  }

  void _wait() {
    _patience?.cancel();
    _patience = Timer(CountriesWait.patience, () {
      if (mounted) setState(() => _gaveUp = true);
    });
  }

  void _retry() {
    PlaceActions.fire('country.picker', {'op': 'reload'});
    setState(() => _gaveUp = false);
    _wait();
  }

  @override
  void dispose() {
    _patience?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => _gaveUp ? AppErrorView(onRetry: _retry) : const Center(child: AppLoading.inline());
}

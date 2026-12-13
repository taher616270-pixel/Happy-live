import 'dart:async';

import 'package:flutter/foundation.dart' show ValueListenable, ValueNotifier;

import 'package:general/src/features/agency/charge_rates.dart';
import 'package:general/src/core/index.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_bloc.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_event.dart';
import 'package:general/src/features/agency/presentation/host_agency/bloc/charge_rates/charge_rates_state.dart';

/// The agency side of [ChargeRatesSource]: the screens outside the agency feature read the send rates through
/// the port. The bloc is looked up when asked, not when built, so a container rebuild (logout) is followed.
class ChargeRatesBlocSource implements ChargeRatesSource {
  final ValueNotifier<ChargeRatesSnapshot?> _latest =
      ValueNotifier<ChargeRatesSnapshot?>(null);

  ChargeRatesBloc? _attached;
  StreamSubscription<ChargeRatesState>? _subscription;

  ChargeRatesBloc _bloc() {
    final bloc = di<ChargeRatesBloc>();
    if (!identical(bloc, _attached)) {
      _subscription?.cancel();
      _attached = bloc;
      _latest.value = bloc.state.data;
      _subscription = bloc.stream.listen((s) => _latest.value = s.data);
    }
    return bloc;
  }

  @override
  ValueListenable<ChargeRatesSnapshot?> get latest {
    _bloc();
    return _latest;
  }

  @override
  Future<ChargeRatesSnapshot?> refresh() async {
    final bloc = _bloc();
    final done = bloc.stream
        .firstWhere((s) => s.reqState.isLoaded || s.reqState.isError);
    bloc.add(const GetChargeRatesEvent());
    await done;
    return bloc.state.data;
  }
}

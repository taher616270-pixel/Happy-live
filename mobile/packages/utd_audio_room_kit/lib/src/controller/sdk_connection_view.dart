import 'package:flutter/foundation.dart';
import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../core/connection_state.dart';

/// The kit's connection state, as the SDK's (the gate of a seat action reads it).
class SdkConnectionView extends ValueNotifier<sdk.UTDConnectionState> {
  SdkConnectionView(this._source) : super(_map(_source.value)) {
    _source.addListener(_sync);
  }
  final ValueListenable<UTDConnectionState> _source;

  void _sync() => value = _map(_source.value);

  static sdk.UTDConnectionState _map(UTDConnectionState s) {
    switch (s) {
      case UTDConnectionState.connected:
        return sdk.UTDConnectionState.connected;
      case UTDConnectionState.connecting:
        return sdk.UTDConnectionState.connecting;
      case UTDConnectionState.reconnecting:
        return sdk.UTDConnectionState.reconnecting;
      default:
        return sdk.UTDConnectionState.disconnected;
    }
  }

  @override
  void dispose() {
    _source.removeListener(_sync);
    super.dispose();
  }
}

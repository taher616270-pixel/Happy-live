import 'package:flutter_webrtc/flutter_webrtc.dart' as rtc;

/// Round-trip time, in milliseconds, read from a peer connection's WebRTC
/// stats — or null when the connection has not measured one yet.
///
/// This is the only RTT a LISTENER can produce. Sender stats carry
/// `roundTripTime`, so a speaker's reports always had a latency figure while
/// everyone else's carried none: on the Demo project 3,711 quality reports a
/// day arrived with `latency_ms` empty, which is the single number an
/// integrator looks for when a room "feels slow". The transport measures RTT
/// on the selected ICE candidate pair whether or not anything is being
/// published, so reading it there gives every report the same field.
///
/// Resolution order follows the spec's own chain:
/// 1. `transport.selectedCandidatePairId` — the authoritative pointer.
/// 2. a candidate pair flagged `selected` (what Android reports instead).
/// 3. the only succeeded pair, when there is exactly one.
///
/// WebRTC reports `currentRoundTripTime` in SECONDS; the engine stores
/// milliseconds.
double? utdRttMsFromStats(List<rtc.StatsReport> reports) {
  String? selectedPairId;
  final candidatePairs = <String, Map<dynamic, dynamic>>{};

  for (final report in reports) {
    switch (report.type) {
      case 'transport':
        final id = report.values['selectedCandidatePairId'];
        if (id is String && id.isNotEmpty) selectedPairId = id;
      case 'candidate-pair':
        candidatePairs[report.id] = report.values;
      default:
        break;
    }
  }

  if (candidatePairs.isEmpty) return _remoteReportedRttMs(reports);

  var pair = selectedPairId == null ? null : candidatePairs[selectedPairId];

  pair ??= candidatePairs.values
      .where((v) => v['selected'] == true || v['nominated'] == true)
      .firstOrNull;

  if (pair == null) {
    final succeeded = candidatePairs.values
        .where((v) => v['state'] == 'succeeded')
        .toList(growable: false);
    if (succeeded.length == 1) pair = succeeded.first;
  }

  if (pair == null) return _remoteReportedRttMs(reports);

  final rttSeconds = _asNum(pair['currentRoundTripTime']);
  if (rttSeconds == null || rttSeconds < 0) return _remoteReportedRttMs(reports);
  return rttSeconds * 1000;
}

/// RTT as the far end reported it in an RTCP sender report
/// (`remote-outbound-rtp.roundTripTime`, also seconds).
///
/// The candidate pair is the better measurement — it is the path itself — but
/// a stats report filtered to one receiver does not always carry it, and a
/// listener with no candidate pair still has this. Between this and nothing,
/// this is a real number from the same round trip.
double? _remoteReportedRttMs(List<rtc.StatsReport> reports) {
  for (final report in reports) {
    if (report.type != 'remote-outbound-rtp' &&
        report.type != 'remote-inbound-rtp') {
      continue;
    }
    final rttSeconds = _asNum(report.values['roundTripTime']);
    if (rttSeconds != null && rttSeconds >= 0) return rttSeconds * 1000;
  }
  return null;
}

/// Stats values cross a platform channel and arrive as num on one platform and
/// as a string on another; a latency that silently becomes null because of that
/// is the bug this whole file exists to fix.
double? _asNum(Object? value) {
  if (value is num) return value.toDouble();
  if (value is String) return double.tryParse(value);
  return null;
}

extension _FirstOrNull<T> on Iterable<T> {
  T? get firstOrNull {
    final it = iterator;
    return it.moveNext() ? it.current : null;
  }
}

import 'dart:math' as math;
import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:utd_media_client/utd_media_client.dart';

import '../api/quality_api.dart';
import 'audio_mode.dart';
import 'device_identity.dart';
import 'log.dart';

/// Periodic WebRTC audio-quality telemetry: samples `getStats()` on the local
/// and remote audio tracks every [interval] and posts one snapshot to the
/// engine's `POST /api/v1/quality`. This is the ONLY source the engine has for
/// packet loss / jitter / RTT — the server side sees signaling, not media, so
/// without these reports its quality dashboard stays empty.
///
/// While the local user publishes, the report reflects the UPLINK (sender
/// stats: remote-perceived jitter/loss) — that is what everyone else hears.
/// Listeners report their aggregated DOWNLINK (receiver stats across all remote
/// audio tracks). Loss is a fraction (0..1) over the sample window, matching
/// the engine's SLA/MOS math.
///
/// EVERY report carries `latency_ms`, uplink and downlink alike. Latency used
/// to come from sender stats only, so a listener — most of the room — reported
/// none: 3,711 reports a day on one project with the field empty, which is the
/// first number anyone asks for when a room feels slow. RTT is now read from
/// the transport's selected ICE candidate pair, which exists whether or not the
/// user publishes; the sender's own RTT stays as the fallback.
///
/// Entirely best-effort: sampling and posting never throw, a failed POST is
/// dropped (a stale quality sample is worthless to retry), and the interval
/// stays above the server's 1-per-10s rate limit.
///
/// And best-effort must mean QUIET when it is not working. A report that keeps
/// failing keeps failing for a reason that another attempt 15 seconds later
/// will not change — a dead user token, most often, which no amount of
/// telemetry repairs. Production, three days: 17,506 expiry refusals on this
/// one endpoint, 2,879 of them from a single identity over 44 hours. That is
/// this timer, at full cadence, against a session that had already ended:
/// the user's battery and data spent on reports nobody could store, and — worse
/// — every one of those refusals kicking the token refresher's backoff back to
/// zero, so the renewal that might have fixed it never got to run.
///
/// So consecutive failures double the wait, up to [maxBackoff]. One success
/// clears it. Telemetry is never the loudest client in the room.
class UTDQualityReporter {
  UTDQualityReporter({
    required UTDQualityApi api,
    required String roomName,
    required String identity,
    required LocalParticipant? Function() localParticipant,
    required List<RemoteParticipant> Function() remoteParticipants,
    required bool Function() isConnected,
    Future<double?> Function()? transportRttMs,
    this.interval = const Duration(seconds: 15),
    this.maxBackoff = const Duration(minutes: 5),
  })  : _api = api,
        _transportRttMs = transportRttMs,
        _roomName = roomName,
        _identity = identity,
        _localParticipant = localParticipant,
        _remoteParticipants = remoteParticipants,
        _isConnected = isConnected;

  final UTDQualityApi _api;
  final String _roomName;
  final String _identity;
  final LocalParticipant? Function() _localParticipant;
  final List<RemoteParticipant> Function() _remoteParticipants;
  final bool Function() _isConnected;

  /// Reads RTT from the live session's transport. Null when the caller did not
  /// wire one (the reporter then falls back to sender RTT, as before).
  final Future<double?> Function()? _transportRttMs;

  final Duration interval;

  /// Ceiling on the wait after repeated failures. Five minutes is far enough
  /// out that a dead session costs ~12 refusals an hour instead of 240, and
  /// near enough that a room which recovers is sampled again within one song.
  final Duration maxBackoff;

  Timer? _timer;
  bool _sampling = false;

  /// Consecutive failed reports. Exposed for tests and for an integrator that
  /// wants to show "quality unavailable".
  int get consecutiveFailures => _consecutiveFailures;
  int _consecutiveFailures = 0;

  /// Wall-clock ms before which ticks are skipped. 0 = report normally.
  int _resumeAtMs = 0;

  /// Whether reporting is currently standing down after repeated failures.
  bool get isBackingOff => nextAttemptIn > Duration.zero;

  /// How long until reporting resumes; zero while reporting normally. Exposed
  /// so an integrator can show "quality unavailable, retrying in Ns" — and so
  /// the widening gap is assertable without sleeping through it.
  Duration get nextAttemptIn {
    final ms = _resumeAtMs - DateTime.now().millisecondsSinceEpoch;
    return ms <= 0 ? Duration.zero : Duration(milliseconds: ms);
  }

  /// Ends a stand-down immediately, without clearing the failure count.
  /// Visible so a test can step through the widening gaps without sleeping
  /// through them — sleeping on real milliseconds is how a timing test starts
  /// failing on a loaded machine.
  @visibleForTesting
  void clearBackoff() => _resumeAtMs = 0;

  /// Cumulative counters from the previous tick, keyed by stream id, used to
  /// turn WebRTC's monotonic totals into per-window deltas.
  final Map<String, _PrevCounters> _prev = {};

  void start() {
    _timer ??= Timer.periodic(interval, (_) => runTick());
  }

  void stop() {
    _timer?.cancel();
    _timer = null;
    _prev.clear();
    _consecutiveFailures = 0;
    _resumeAtMs = 0;
  }

  /// One timer tick: sample, post, and keep the failure state. Visible so a
  /// test can drive the cadence without a timer, an SFU or a network — the
  /// same seam [reportSample] already opens one level down.
  @visibleForTesting
  Future<void> runTick() async {
    if (_sampling || !_isConnected()) return;
    if (isBackingOff) return;
    _sampling = true;
    try {
      await sampleAndReport();
      // Any success means the far end is answering again; report at full
      // cadence from here.
      _consecutiveFailures = 0;
      _resumeAtMs = 0;
    } catch (e) {
      _backOff(e);
    } finally {
      _sampling = false;
    }
  }

  /// Widens the gap after a failed report: interval x 2^n, capped at
  /// [maxBackoff]. The counter is what makes this a backoff and not a retry —
  /// it survives across ticks and is cleared only by a report that lands.
  void _backOff(Object error) {
    _consecutiveFailures++;
    final shift = _consecutiveFailures.clamp(1, 20);
    final ms = interval.inMilliseconds * (1 << shift);
    final wait = ms >= maxBackoff.inMilliseconds || ms <= 0
        ? maxBackoff.inMilliseconds
        : ms;
    _resumeAtMs = DateTime.now().millisecondsSinceEpoch + wait;
    utdLog(() => '[UTDQualityReporter] report failed (non-fatal, '
        '$_consecutiveFailures in a row; next in ${wait ~/ 1000}s): $error');
  }

  /// Reads the WebRTC stats and posts one snapshot. Visible (and overridable)
  /// so a test can make a tick succeed or fail on demand; nothing in the kit
  /// calls it but [runTick].
  @visibleForTesting
  Future<void> sampleAndReport() async {
    final nowMs = DateTime.now().millisecondsSinceEpoch;

    // Video first, so BOTH audio branches below can carry it. It was missing
    // entirely: the engine has had video columns since the table was created
    // and every one of 76,000 rows was empty, on every project. A host
    // reporting "the picture is frozen, the face does not move" could not be
    // answered with a single number.
    final video = await _sampleVideo(nowMs);

    // --- Uplink: local mic sender stats (remote-perceived quality + RTT). ---
    // The stats result types are deliberately never named: utd_media_client
    // does not export them from its barrel, so they are used via inference.
    LocalAudioTrack? localTrack;
    final local = _localParticipant();
    if (local != null) {
      for (final pub in local.audioTrackPublications) {
        final track = pub.track;
        if (track is LocalAudioTrack && !pub.muted) {
          localTrack = track;
          break;
        }
      }
    }
    final sender = localTrack == null
        ? null
        : await localTrack.getSenderStats().catchError((Object _) => null);

    if (sender != null) {
      final key = 'tx:${sender.streamId}';
      final prev = _prev[key];
      // The echo canceller's own numbers, available only while publishing —
      // they describe the local microphone, so only an on-mic user has them.
      final source = sender.audioSourceStats;
      _prev[key] = _PrevCounters(
        packets: sender.packetsSent ?? 0,
        lost: sender.packetsLost ?? 0,
        bytes: sender.bytesSent ?? 0,
        energy: source?.totalAudioEnergy,
        samples: source?.totalSamplesDuration,
        atMs: nowMs,
      );
      if (prev == null) return; // first sample = baseline only
      final sent = (sender.packetsSent ?? 0) - prev.packets;
      final lost = (sender.packetsLost ?? 0) - prev.lost;
      // A republished track can reuse the stream id with reset counters —
      // a negative delta means the baseline is stale, so re-baseline instead
      // of reporting garbage.
      if (sent < 0 || lost < 0) return;
      // Loss is only KNOWN once the remote end has reported back. Until then
      // the counter is null, and reporting the resulting 0 would claim a
      // perfect uplink on no evidence — which is exactly how every speaker
      // came to look flawless. Send null: the dashboard can distinguish "no
      // loss" from "not known yet", and a real problem stops hiding behind a
      // fabricated zero.
      final lossKnown = sender.packetsLost != null;
      await reportSample(
        audioBitrate: _bitrate(sender.bytesSent, prev, nowMs),
        audioPacketLoss: lossKnown ? _lossFraction(lost, sent) : null,
        audioJitterMs: _toMs(sender.jitter),
        senderRttMs: _toMs(sender.roundTripTime),
        audioErlDb: source?.echoReturnLoss?.toDouble(),
        audioErleDb: source?.echoReturnLossEnhancement?.toDouble(),
        // From the SAME report as the two above, which is the point: with an audio level and no ERLE
        // the canceller is reporting nothing; with neither, the report itself never arrived and
        // the echo figures were measuring our own plumbing. The first real handset gave exactly
        // that ambiguity — publishing, profile applied, both echo fields null.
        audioLevel: source?.audioLevel?.toDouble(),
        audioRoute: audioRouteFrom(Hardware.instance.selectedAudioOutput?.deviceId),
        audioMicRms: micRmsFromEnergy(
          source?.totalAudioEnergy, source?.totalSamplesDuration, prev.energy, prev.samples),
        video: video,
      );
      return;
    }

    // --- Downlink: aggregate receiver stats over all remote audio tracks. ---
    num deltaPackets = 0, deltaLost = 0, deltaBytes = 0;
    num jitterSum = 0;
    var jitterSamples = 0;
    int? prevTickAtMs; // all rx baselines come from the same previous tick
    final seen = <String>{};
    for (final participant in _remoteParticipants()) {
      for (final pub in participant.audioTrackPublications) {
        final track = pub.track;
        if (track is! RemoteAudioTrack) continue;
        final stats =
            await track.getReceiverStats().catchError((Object _) => null);
        if (stats == null) continue;
        final key = 'rx:${stats.streamId}';
        seen.add(key);
        final prev = _prev[key];
        _prev[key] = _PrevCounters(
          packets: stats.packetsReceived ?? 0,
          lost: stats.packetsLost ?? 0,
          bytes: stats.bytesReceived ?? 0,
          atMs: nowMs,
        );
        if (prev == null) continue; // baseline for this stream
        prevTickAtMs = prev.atMs;
        deltaPackets += (stats.packetsReceived ?? 0) - prev.packets;
        deltaLost += (stats.packetsLost ?? 0) - prev.lost;
        deltaBytes += (stats.bytesReceived ?? 0) - prev.bytes;
        if (stats.jitter != null) {
          jitterSum += stats.jitter!;
          jitterSamples++;
        }
      }
    }
    // Drop counters for streams that disappeared (speaker left) so a stream id
    // reused later can't produce a negative delta.
    _prev.removeWhere((k, _) => k.startsWith('rx:') && !seen.contains(k));
    if (prevTickAtMs == null) return;

    final elapsedMs = nowMs - prevTickAtMs;
    await reportSample(
      audioBitrate: elapsedMs > 0 && deltaBytes >= 0
          ? (deltaBytes * 8 * 1000 / elapsedMs).round()
          : null,
      audioPacketLoss: _lossFraction(deltaLost, deltaPackets),
      audioJitterMs:
          jitterSamples > 0 ? _toMs(jitterSum / jitterSamples) : null,
      video: video,
    );
  }

  /// One video snapshot: what this device is SENDING if it publishes, and what
  /// it is RECEIVING if it does not.
  ///
  /// The two answer different complaints and must not be mixed. A broadcaster
  /// whose encoder is choking is a different fault from a viewer whose picture
  /// has stopped, and until now we had neither number. `quality_limit` is the
  /// one that separates them for a publisher: the encoder itself says whether
  /// it is short of CPU or of bandwidth, which is the difference between "this
  /// phone cannot encode this" and "this network cannot carry it".
  ///
  /// Returns null when there is no video at all — an audio room, or a viewer
  /// with nothing subscribed — so the report simply carries no video fields
  /// rather than a row of fabricated zeros. Zeros are what made this blind
  /// spot survive: an admin page rendered the empty columns as "0% loss, 0
  /// frozen frames", and unmeasured read as perfect.
  Future<UTDQualityVideoSample?> _sampleVideo(int nowMs) async {
    final local = _localParticipant();
    if (local != null) {
      for (final pub in local.videoTrackPublications) {
        final track = pub.track;
        if (track is! LocalVideoTrack || pub.muted) continue;
        // The stats types are deliberately never named here: utd_media_client
        // does not export them from its barrel, so they are used by inference.
        final List<dynamic> stats;
        try {
          stats = await track.getSenderStats();
        } catch (_) {
          continue;
        }
        if (stats.isEmpty) continue;
        // Simulcast sends several layers; the one that matters for "what is
        // going out" is the sum of the bytes and the best layer's shape.
        final key = 'txv:${stats.first.streamId}';
        final prev = _prev[key];
        num bytes = 0, packets = 0, lost = 0;
        num? fps;
        int? width, height;
        String? limit;
        var lossKnown = false;
        for (final layer in stats) {
          bytes += layer.bytesSent ?? 0;
          packets += layer.packetsSent ?? 0;
          if (layer.packetsLost != null) {
            lost += layer.packetsLost!;
            lossKnown = true;
          }
          final w = layer.frameWidth?.toInt();
          if (w != null && (width == null || w > width)) {
            width = w;
            height = layer.frameHeight?.toInt();
            fps = layer.framesPerSecond;
          }
          // `none` is a real answer — the encoder is not limited — and it is
          // worth storing as such, so a limited device stands out against it
          // instead of against silence.
          limit ??= layer.qualityLimitationReason;
        }
        _prev[key] = _PrevCounters(
          packets: packets, lost: lost, bytes: bytes, atMs: nowMs);
        if (prev == null) return null; // baseline only
        final sent = packets - prev.packets;
        final lostDelta = lost - prev.lost;
        if (sent < 0 || lostDelta < 0) return null; // republished, re-baseline
        return UTDQualityVideoSample(
          bitrate: _bitrate(bytes, prev, nowMs),
          fps: fps?.toDouble(),
          packetLoss: lossKnown ? _lossFraction(lostDelta, sent) : null,
          width: width,
          height: height,
          qualityLimit: limit,
        );
      }
      return null;
    }

    // Viewer: the picture as it ARRIVES. `framesDropped` is the closest thing
    // WebRTC gives us to "it froze", and frames-per-second near zero while
    // bytes keep arriving is exactly the complaint — a stream that is still
    // being paid for and no longer moving.
    num deltaBytes = 0, deltaPackets = 0, deltaLost = 0, deltaDropped = 0;
    num fpsSum = 0;
    var fpsSamples = 0;
    int? width, height, prevTickAtMs;
    final seen = <String>{};
    for (final participant in _remoteParticipants()) {
      for (final pub in participant.videoTrackPublications) {
        final track = pub.track;
        if (track is! RemoteVideoTrack) continue;
        final stats =
            await track.getReceiverStats().catchError((Object _) => null);
        if (stats == null) continue;
        final key = 'rxv:${stats.streamId}';
        seen.add(key);
        final prev = _prev[key];
        _prev[key] = _PrevCounters(
          packets: stats.packetsReceived ?? 0,
          lost: stats.packetsLost ?? 0,
          bytes: stats.bytesReceived ?? 0,
          atMs: nowMs,
          extra: stats.framesDropped ?? 0,
        );
        if (prev == null) continue;
        prevTickAtMs = prev.atMs;
        deltaPackets += (stats.packetsReceived ?? 0) - prev.packets;
        deltaLost += (stats.packetsLost ?? 0) - prev.lost;
        deltaBytes += (stats.bytesReceived ?? 0) - prev.bytes;
        deltaDropped += (stats.framesDropped ?? 0) - prev.extra;
        if (stats.framesPerSecond != null) {
          fpsSum += stats.framesPerSecond!;
          fpsSamples++;
        }
        final w = stats.frameWidth?.toInt();
        if (w != null && (width == null || w > width)) {
          width = w;
          height = stats.frameHeight?.toInt();
        }
      }
    }
    _prev.removeWhere((k, _) => k.startsWith('rxv:') && !seen.contains(k));
    if (prevTickAtMs == null) return null;
    final elapsedMs = nowMs - prevTickAtMs;
    return UTDQualityVideoSample(
      bitrate: elapsedMs > 0 && deltaBytes >= 0
          ? (deltaBytes * 8 * 1000 / elapsedMs).round()
          : null,
      fps: fpsSamples > 0 ? fpsSum / fpsSamples : null,
      packetLoss: _lossFraction(deltaLost, deltaPackets),
      frozenFrames: deltaDropped < 0 ? null : deltaDropped.toInt(),
      width: width,
      height: height,
    );
  }

  /// The single exit of this class: both the uplink and the downlink branch
  /// post through here, so `latency_ms` cannot be present on one and missing
  /// on the other. Transport RTT wins; [senderRttMs] is the fallback for an
  /// engine or platform that reports no candidate-pair RTT.
  @visibleForTesting
  Future<void> reportSample({
    int? audioBitrate,
    double? audioPacketLoss,
    double? audioJitterMs,
    double? senderRttMs,
    double? audioErlDb,
    double? audioErleDb,
    double? audioLevel,
    double? audioMicRms,
    String? audioRoute,
    UTDQualityVideoSample? video,
  }) async {
    double? transportRtt;
    try {
      transportRtt = await _transportRttMs?.call();
    } catch (e) {
      utdLog(() => '[UTDQualityReporter] transport RTT read failed: $e');
    }
    await _api.report(
      roomName: _roomName,
      identity: _identity,
      audioBitrate: audioBitrate,
      audioPacketLoss: audioPacketLoss,
      audioJitterMs: audioJitterMs,
      latencyMs: transportRtt ?? senderRttMs,
      // Sent on EVERY report, uplink and downlink alike: a listener's handset
      // can drop the profile exactly as a speaker's can, and a census that only
      // counts people on the mic would miss most of the room.
      audioProfileIsMedia: _audioProfileIsMedia(),
      audioErlDb: audioErlDb,
      audioErleDb: audioErleDb,
      audioLevel: audioLevel,
      audioMicRms: audioMicRms,
      audioRoute: audioRoute,
      // Which handset these numbers came from. Resolved once per process and
      // cached; null until that first lookup returns, which costs one report.
      deviceModel: UTDDeviceIdentity.model,
      osName: UTDDeviceIdentity.osName,
      osVersion: UTDDeviceIdentity.osVersion,
      // Which canceller this process is on. Without it, "no cancellation
      // figures" is ambiguous: expected on the platform path, and a broken
      // handset on ours.
      aecPath: UTDAudioMode.aecPath,
      videoBitrate: video?.bitrate,
      videoFps: video?.fps,
      videoPacketLoss: video?.packetLoss,
      videoFrozenFrames: video?.frozenFrames,
      videoWidth: video?.width,
      videoHeight: video?.height,
      videoQualityLimit: video?.qualityLimit,
    );
  }

  /// Whether the media audio profile actually reached the native engine.
  ///
  /// Read straight from [UTDAudioMode] rather than injected, deliberately. This
  /// is a fleet census: a kit that forgot to wire it would report `null` for
  /// every one of its users and the gap would look like "not measured yet"
  /// rather than "nobody asked". The reporter is byte-identical across the
  /// kits and so is [UTDAudioMode], so neither can drift out of it.
  ///
  /// `null` before the engine's initialization resolves, and on desktop/web,
  /// where there is no profile to apply.
  bool? _audioProfileIsMedia() {
    try {
      return UTDAudioMode.engineAudioProfileIsMedia;
    } catch (e) {
      // Never let a diagnostic field cost a report.
      utdLog(() => '[UTDQualityReporter] audio profile read failed: $e');
      return null;
    }
  }

  int? _bitrate(num? bytesNow, _PrevCounters prev, int nowMs) {
    if (bytesNow == null || bytesNow < prev.bytes) return null;
    final elapsedMs = nowMs - prev.atMs;
    if (elapsedMs <= 0) return null;
    return ((bytesNow - prev.bytes) * 8 * 1000 / elapsedMs).round();
  }

  /// WebRTC reports jitter/RTT in seconds; the engine stores milliseconds.
  double? _toMs(num? seconds) =>
      seconds == null ? null : (seconds * 1000).toDouble();

  double? _lossFraction(num lost, num delivered) {
    final total = lost + delivered;
    if (total <= 0 || lost < 0) return null;
    return (lost / total).clamp(0.0, 1.0).toDouble();
  }
}

/// One video snapshot, from whichever side this device is on.
///
/// Public only because [UTDQualityReporter.reportSample] is visible for tests
/// and takes one; nothing outside the kit needs to build it.
class UTDQualityVideoSample {
  final int? bitrate;
  final double? fps;
  final double? packetLoss;
  final int? frozenFrames;
  final int? width;
  final int? height;
  final String? qualityLimit;

  const UTDQualityVideoSample({
    this.bitrate,
    this.fps,
    this.packetLoss,
    this.frozenFrames,
    this.width,
    this.height,
    this.qualityLimit,
  });
}

class _PrevCounters {
  _PrevCounters({
    required this.packets,
    required this.lost,
    required this.bytes,
    required this.atMs,
    this.extra = 0,
    this.energy,
    this.samples,
  });

  final num packets;
  final num lost;
  final num bytes;
  final int atMs;

  /// One more counter for the callers that need a second delta — video uses it
  /// for dropped frames. Zero for everyone else.
  final num extra;

  /// Cumulative microphone energy and the audio duration it covers, for the
  /// window RMS in [_micRms].
  final num? energy;
  final num? samples;
}

/// Mean microphone amplitude across the WHOLE window since the last report —
/// the only echo/noise evidence that survives on the platform branch.
///
/// 🔴 Why it exists. When a handset is on the platform's voice processing,
/// WebRTC's own canceller stands down and `echoReturnLoss`/
/// `echoReturnLossEnhancement` arrive null on every sample. Measured across two
/// hours of live traffic: the software branch reported echo figures on 186 of
/// 242 samples, the platform branch on **0 of 161**. So the branch where we hand
/// the work to the device is exactly the branch with no instrument on it — a
/// handset whose built-in processing is doing nothing looks identical to one
/// where it works perfectly, and the first sign either way is a user complaining.
///
/// `audioLevel` alone cannot fill the gap: it is the sound level at the instant the
/// report was taken, so it says "talking" or "not talking" and nothing about the
/// fifteen seconds in between. Energy is cumulative, so the delta between two
/// reports divided by the audio duration it covers is the MEAN square amplitude
/// over the entire window, silences included. Its square root is an RMS in the
/// same 0..1 units as `audioLevel`.
///
/// Read it as a noise floor: a microphone whose suppressor is working goes quiet
/// between words and lands low; one with nothing running carries the room — the
/// fan, the street, the wind — into every sample and never goes quiet on the
/// wire. That is the signature this number is here to expose, and it works on
/// both branches, so the two are finally comparable.
/// The audio route the sample was captured on — `bluetooth`, `wired-headset`,
/// `speaker`, `earpiece`, or `other` for a value this build does not know.
///
/// 🔴 Why it is reported. On 2026-09-22 a live room produced **0.020 and 0.181**
/// mic floors on the SAME handset within minutes of each other, and the only way
/// to tell the two regimes apart afterwards was the jitter figure — an accident,
/// not a measurement. The route was a Bluetooth headset the whole time, so
/// "Bluetooth is noisy" was wrong: the same route gave the cleanest floor of the
/// session (cleaner than the handset mic) and the worst, and something other than
/// the headset was deciding which. Without the route on the row, that question
/// cannot even be asked of the data.
///
/// The native side already classifies this into a fixed vocabulary and puts it in
/// `deviceId` (AudioDeviceKind.typeName), so this is a whitelist, not a guess.
///
/// 🔒 The device LABEL is deliberately not sent: headset names carry people's
/// names ("Ahmed's Buds"). The category answers the question; the name does not.
@visibleForTesting
String? audioRouteFrom(String? deviceId) {
  switch (deviceId) {
    case 'bluetooth':
    case 'wired-headset':
    case 'speaker':
    case 'earpiece':
      return deviceId;
    case null:
    case '':
      return null; // not known yet — must stay distinct from a known route
    default:
      return 'other'; // a route this build has no name for, never invented into one
  }
}

@visibleForTesting
double? micRmsFromEnergy(num? energy, num? samples, num? prevEnergy, num? prevSamples) {
  if (energy == null || samples == null) return null;
  if (prevEnergy == null || prevSamples == null) return null;
  final dEnergy = energy - prevEnergy;
  final dSamples = samples - prevSamples;
  // A republished track resets the counters; a negative delta means the baseline
  // belongs to a previous track, not to this window.
  if (dEnergy < 0 || dSamples <= 0) return null;
  return math.sqrt(dEnergy / dSamples);
}

import 'package:utd_media_client/utd_media_client.dart' show UtdmAudioProcessing;
import 'package:utd_stream_sdk/utd_stream_sdk.dart' as sdk;

import '../api/quality_api.dart';
import 'audio_mode.dart';
import 'device_identity.dart';

// Test seams of the SDK reporter, re-exported so the kit's own tests keep their import.
export 'package:utd_stream_sdk/src/quality/quality_reporter.dart' show audioRouteFrom, micRmsFromEnergy;

/// The facts only the kit knows (the handset, the canceller path, the audio profile), handed to the reporter.
/// Read at report time, never cached here: they resolve after the first frames.
int? _aiNsState;
int? _aiNsCpuUs;
int? _aiNsCpuRawUs;
int? _aiNsClockPercent;
int? _aiResCpuUs;
int? _aiResState;
int? _aiResCpuRawUs;
int? _aiResClockPercent;

/// The AiRes state of the report: the library's number, except that a library that says 0 (or nothing) while the server kill switch
/// `UTD-AiRes/Disabled/` is in the engine trials reports 4 (switched off by the server).
int? _aiResStateOut() {
  final off = (UTDAudioMode.fieldTrials ?? '').contains('UTD-AiRes/Disabled/');
  if (off && (_aiResState == null || _aiResState == 0)) return 4;
  final v = _aiResState;
  // the engine records 0 to 4 only: a number outside it (a newer library) is left out rather than sent
  return v != null && v >= 0 && v <= 4 ? v : null;
}

final sdk.UTDQualityEnvironment _kitEnvironment = sdk.UTDQualityEnvironment(
  deviceModel: () => UTDDeviceIdentity.model,
  osName: () => UTDDeviceIdentity.osName,
  osVersion: () => UTDDeviceIdentity.osVersion,
  aecPath: () => UTDAudioMode.aecPath,
  audioProfileIsMedia: () => UTDAudioMode.engineAudioProfileIsMedia,
  // The device audio profile (A-17) the engine chose for this handset, and the state and processor time of the AI noise suppression
  // (read from the audio library before each sample). A library without the stage answers nothing and the keys are left out.
  prepare: () async {
    _aiNsState = await UtdmAudioProcessing.aiNsState();
    _aiNsCpuUs = await UtdmAudioProcessing.aiNsCpuUs();
    _aiNsCpuRawUs = await UtdmAudioProcessing.aiNsCpuRawUs();
    _aiNsClockPercent = await UtdmAudioProcessing.aiNsClockPercent();
    _aiResCpuUs = await UtdmAudioProcessing.aiResCpuUs();
    // AiRes: its state can change in the middle of a call (closed by the CPU guard, paused for the music player), so it is read for every sample.
    _aiResState = await UtdmAudioProcessing.aiResState();
    _aiResCpuRawUs = await UtdmAudioProcessing.aiResCpuRawUs();
    _aiResClockPercent = await UtdmAudioProcessing.aiResClockPercent();
  },
  extraAudio: () => <String, Object?>{
    if (UTDAudioMode.appliedDeviceProfileId != null) 'profile_id': UTDAudioMode.appliedDeviceProfileId,
    if (_aiNsState != null) 'ai_ns_state': _aiNsState,
    if (_aiNsCpuUs != null) 'ns_cpu_us_per_10ms': _aiNsCpuUs,
    // The raw processor time at the clock the cores really ran at, and that clock as a percentage of the maximum: with the number above
    // they tell a slow clock from a slow model. The residual-echo layer (AiRes) numbers follow below.
    if (_aiNsCpuRawUs != null) 'ns_cpu_raw_us_per_10ms': _aiNsCpuRawUs,
    if (_aiNsClockPercent != null) 'ns_clock_percent': _aiNsClockPercent,
    // The residual-echo layer (AiRes): its state (0 not running, 1 running, 2 closed by the CPU guard, 3 paused for the music player, 4 switched
    // off by the server), its time at the maximum clock (`norm`) and at the clock it ran at (`raw`), and that clock. -1 (not measured yet) is left
    // out; 0 is a state.
    if (_aiResStateOut() != null) 'ai_res_state': _aiResStateOut(),
    if (_aiResCpuUs != null && _aiResCpuUs! >= 0) 'ai_res_cpu_norm_us_per_10ms': _aiResCpuUs,
    if (_aiResCpuRawUs != null && _aiResCpuRawUs! >= 0) 'ai_res_cpu_raw_us_per_10ms': _aiResCpuRawUs,
    if (_aiResClockPercent != null && _aiResClockPercent! >= 0 && _aiResClockPercent! <= 100) 'ai_res_clock_percent': _aiResClockPercent,
  },
);

/// The quality reporter of the SDK (S-11), wired to the kit's own facts. All the logic (sampling, deltas,
/// backoff, the wire body) lives in `utd_stream_sdk`: this class only supplies [UTDQualityEnvironment].
class UTDQualityReporter extends sdk.UTDQualityReporter {
  UTDQualityReporter({
    required UTDQualityApi api,
    required super.roomName,
    required super.identity,
    required super.localParticipant,
    required super.remoteParticipants,
    required super.isConnected,
    super.transportRttMs,
    super.interval,
    super.maxBackoff,
  }) : super(api: api, environment: _kitEnvironment);
}

import 'dart:async';

import 'package:audio_waveforms/audio_waveforms.dart';
import 'package:general/src/core/utils/methods.dart';

const int kMinVoiceSeconds = 1;

/// The recorder goes live a few hundred milliseconds after the finger lands (permission read, temp folder, native prepare), so the
/// counter, which starts at that moment, would drop a short sentence held for a second and a half. A hold that really recorded
/// this long is a voice note even if the one-second tick has not fired.
const Duration kMinVoiceRecorded = Duration(milliseconds: 500);

/// The native recorder answers in well under a second; a start that never answers (the plugin swallows an IllegalStateException
/// without replying) must end in a visible failure instead of a frozen composer.
const Duration kRecorderStartTimeout = Duration(seconds: 5);

/// Stop, pause and resume swallow the same exception; without a limit the composer stays "recording" for ever.
const Duration kRecorderStopTimeout = Duration(seconds: 5);

/// The length of a voice note to send: the counter when it has ticked, one second when the recorder really ran [kMinVoiceRecorded],
/// otherwise 0 (too short to send).
int voiceSecondsOf({required int counter, required Duration recorded}) {
  if (counter >= kMinVoiceSeconds) return counter;
  return recorded >= kMinVoiceRecorded ? kMinVoiceSeconds : 0;
}

/// Stops [recorder]; false when it threw or never answered (the caller must replace it and drop the recording).
Future<bool> stopRecorderSafely(RecorderController recorder, [Duration timeout = kRecorderStopTimeout]) async {
  try {
    await recorder.stop().timeout(timeout);
    return true;
  } catch (error, stack) {
    Methods.recordNonFatal(error, stack, reason: 'Voice recorder failed to stop');
    return false;
  }
}

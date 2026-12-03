import 'dart:async';
import 'dart:io';
import 'package:audio_waveforms/audio_waveforms.dart';
import 'package:path_provider/path_provider.dart';
import 'package:general/src/core/utils/permission_request.dart';
import 'package:general/src/features/chats/common/voice_capture.dart';
import 'package:general/src/core/index.dart';
import 'package:uuid/uuid.dart';

export 'package:general/src/features/chats/common/voice_capture.dart' show kMinVoiceSeconds, kMinVoiceRecorded, kRecorderStartTimeout, kRecorderStopTimeout;

part 'text_field__event.dart';
part 'text_field_state.dart';

const int kMaxVoiceDurationSeconds = 120;

RecorderController newVoiceRecorder() => RecorderController()
  ..sampleRate = 22050
  ..bitRate = 32000;

class RecordedVoice {
  const RecordedVoice(this.file, this.seconds);

  final File file;
  final int seconds;
}

class TextFieldBloc extends Bloc<TextFieldEvents, TextFieldStates> {
  TextFieldBloc({
    RecorderController Function()? recorderFactory,
    Future<PermissionStatus> Function()? micStatus,
    Future<PermissionStatus> Function()? micAsk,
    Future<Directory> Function()? tempDir,
    Duration startTimeout = kRecorderStartTimeout,
    Duration stopTimeout = kRecorderStopTimeout,
    DateTime Function()? now,
    void Function()? onRecordingStarted,
  })  : _startTimeout = startTimeout,
        _stopTimeout = stopTimeout,
        _now = now ?? DateTime.now,
        _onRecordingStarted = onRecordingStarted,
         _recorderFactory = recorderFactory ?? newVoiceRecorder,
        _micStatus = micStatus ?? (() => Permission.microphone.status),
        _micAsk = micAsk ?? (() => PermissionRequest.ask(Permission.microphone)),
        _tempDir = tempDir ?? getTemporaryDirectory,
        super(
          TextFieldStates(
            recordController:
                (recorderFactory ?? newVoiceRecorder).call(),
          ),
        ) {
    on<_EmitState>((event, emit) {
      if (emit.isDone) return;
      emit(event.apply(state));
    });
    on<TickCounter>((event, emit) {
      if (emit.isDone) return;
      final next = state.counter + 1;
      emit(state.copyWith(counter: next));
      if (next >= kMaxVoiceDurationSeconds) {
        add(const StopRecord());
      }
    });
    on<StartRecord>((event, emit) => _startRecord());
    on<StopRecord>((event, emit) => _stopRecord());
    on<CancelRecord>((event, emit) => _cancelRecord());
    on<LockRecord>((event, emit) {
      if (emit.isDone || state.isLocked) return;
      if (!state.isRecording) {
        if (_starting) _lockWhenLive = true;
        return;
      }
      emit(state.copyWith(isLocked: true));
    });
    on<PauseResumeRecord>((event, emit) => _pauseOrResumeRecorder());
  }

  final RecorderController Function() _recorderFactory;
  final Future<PermissionStatus> Function() _micStatus;
  final Future<PermissionStatus> Function() _micAsk;
  final Future<Directory> Function() _tempDir;
  final Duration _startTimeout;
  final Duration _stopTimeout;
  final DateTime Function() _now;

  /// Whether the native recorder is running, known the moment it starts or stops (the state follows one event later).
  bool _live = false;
  DateTime? _liveSince;
  Future<bool>? _stopping;

  final void Function()? _onRecordingStarted;

  bool _starting = false;

  bool _releasedWhileStarting = false;

  bool _lockWhenLive = false;

  int _noticeSeq = 0;

  /// Emit a fully-built next state from outside a handler safely (routed through
  /// the `_EmitState` handler so it always lands inside an Emitter scope).
  /// The change is a function of the state at the moment it is applied, so
  /// two changes queued back to back never overwrite each other with a stale copy.
  void _emit(TextFieldStates Function(TextFieldStates s) change) {
    if (isClosed) return;
    add(_EmitState(change));
  }

  void _notify(RecordNotice notice) {
    final seq = ++_noticeSeq;
    _emit((s) => s.copyWith(notice: notice, noticeSeq: seq));
  }


  void startRecord() => add(const StartRecord());

  void cancelRecord() => add(const CancelRecord());

  void lockRecord() => add(const LockRecord());

  void pauseOrResumeRecorder() => add(const PauseResumeRecord());

  Future<RecordedVoice?> finishRecord() async {
    if (!_live) {
      if (_starting) _releasedWhileStarting = true;
      return null;
    }
    final file = state.voice;
    final recorded = _now().difference(_liveSince ?? _now());
    final seconds = voiceSecondsOf(counter: state.counter, recorded: recorded);
    final stopped = await _stopNative();
    _resetUi();
    if (!stopped) {
      await _delete(file);
      _notify(RecordNotice.startFailed);
      return null;
    }
    final length = file != null && await file.exists() ? await file.length() : 0;
    if (file == null || length <= 0 || seconds < kMinVoiceSeconds) {
      await _delete(file);
      _notify(RecordNotice.tooShort);
      return null;
    }
    return RecordedVoice(file, seconds);
  }


  Future<void> _startRecord() async {
    final pending = _stopping;
    if (pending != null) await pending;
    if (_live || _starting) return;
    _starting = true;
    _releasedWhileStarting = false;
    _lockWhenLive = false;
    File? voiceFile;
    try {
      var status = await _micStatus();
      if (!status.isGranted) {
        status = await _micAsk();
        if (!status.isGranted) {
          _notify(status.isPermanentlyDenied
              ? RecordNotice.micDeniedForever
              : RecordNotice.micDenied);
          return;
        }
        _notify(RecordNotice.micEnabled);
        return;
      }
      final String uniqueKey = '${const Uuid().v4()}-${DateTime.now().microsecondsSinceEpoch}';
      final tempDir = await _tempDir();
      voiceFile = File("${tempDir.path}/$uniqueKey.m4a");
      await state.recordController
          .record(path: voiceFile.path)
          .timeout(_startTimeout);
      if (isClosed) return;
      if (_releasedWhileStarting) {
        await _stopNative();
        await _delete(voiceFile);
        _resetUi();
        _notify(RecordNotice.tooShort);
        return;
      }
      state.timer?.cancel();
      _live = true;
      _liveSince = _now();
      final ticker = Timer.periodic(
          const Duration(seconds: 1), (Timer timer) => add(const TickCounter()));
      _emit((s) => s.copyWith(
            voice: voiceFile,
            isRecording: true,
            isLocked: _lockWhenLive,
            isPaused: false,
            counter: 0,
            timer: ticker,
          ));
      _onRecordingStarted?.call();
    } catch (error, stack) {
      Methods.recordNonFatal(error, stack, reason: 'Voice recorder failed to start');
      await _delete(voiceFile);
      await _replaceRecorder();
      _notify(RecordNotice.startFailed);
    } finally {
      _starting = false;
    }
  }

  Future<void> _stopRecord() async {
    await _stopNative();
    _resetUi();
  }

  Future<void> _cancelRecord() async {
    final file = state.voice;
    if (!_live) {
      if (_starting) _releasedWhileStarting = true;
      return;
    }
    await _stopNative();
    _resetUi();
    await _delete(file);
  }

  Future<bool> _stopNative() {
    state.timer?.cancel();
    _live = false;
    final done = _stopOnce();
    _stopping = done;
    return done.whenComplete(() {
      if (identical(_stopping, done)) _stopping = null;
    });
  }

  Future<bool> _stopOnce() async {
    if (await stopRecorderSafely(state.recordController, _stopTimeout)) return true;
    await _replaceRecorder();
    return false;
  }

  void _resetUi() {
    state.timer?.cancel();
    _emit((s) => s.copyWith(
          isRecording: false,
          isPaused: false,
          isLocked: false,
          isVoiceNull: true,
          counter: 0,
        ));
  }

  Future<void> _delete(File? file) async {
    try {
      if (file != null && await file.exists()) await file.delete();
    } catch (_) {}
  }

  Future<void> _replaceRecorder() async {
    final old = state.recordController;
    state.timer?.cancel();
    _live = false;
    final fresh = _recorderFactory();
    _emit((s) => s.copyWith(
          recordController: fresh,
          isRecording: false,
          isPaused: false,
          isLocked: false,
          isVoiceNull: true,
        ));
    try {
      old.dispose();
    } catch (_) {}
  }

  Future<void> _pauseOrResumeRecorder() async {
    final resuming = state.isPaused;
    try {
      if (resuming) {
        await state.recordController.record(path: state.voice?.path).timeout(_stopTimeout);
        final ticker = Timer.periodic(const Duration(seconds: 1), (Timer timer) => add(const TickCounter()));
        _emit((s) => s.copyWith(timer: ticker, isPaused: false));
      } else {
        await state.recordController.pause().timeout(_stopTimeout);
        state.timer?.cancel();
        _emit((s) => s.copyWith(isPaused: true));
      }
    } catch (error, stack) {
      Methods.recordNonFatal(error, stack, reason: 'Voice recorder failed to pause or resume');
      final file = state.voice;
      await _replaceRecorder();
      await _delete(file);
      _notify(RecordNotice.startFailed);
    }
  }

  @override
  Future<void> close() {
    state.timer?.cancel();
    state.recordController.dispose();
    return super.close();
  }
}

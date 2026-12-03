part of 'text_field__bloc.dart';

enum RecordNotice { micDenied, micDeniedForever, micEnabled, startFailed, tooShort }

class TextFieldStates extends Equatable {
  final RecorderController recordController;
  final File? voice;
  final bool isRecording;
  final Timer? timer;
  final int counter;
  final bool isPaused;
  final bool isLocked;
  final RecordNotice? notice;
  final int noticeSeq;

  const TextFieldStates({
    required this.recordController,
    this.voice,
    this.isRecording = false,
    this.timer,
    this.counter = 0,
    this.isPaused = false,
    this.isLocked = false,
    this.notice,
    this.noticeSeq = 0,
  });

  TextFieldStates copyWith({
    RecorderController? recordController,
    File? voice,
    bool isVoiceNull = false,
    bool? isRecording,
    Timer? timer,
    int? counter,
    bool? isPaused,
    bool? isLocked,
    RecordNotice? notice,
    int? noticeSeq,
  }) {
    return TextFieldStates(
      recordController: recordController ?? this.recordController,
      voice: isVoiceNull ? null : voice ?? this.voice,
      isRecording: isRecording ?? this.isRecording,
      timer: timer ?? this.timer,
      counter: counter ?? this.counter,
      isPaused: isPaused ?? this.isPaused,
      isLocked: isLocked ?? this.isLocked,
      notice: notice ?? this.notice,
      noticeSeq: noticeSeq ?? this.noticeSeq,
    );
  }

  @override
  List<Object?> get props => [
        recordController,
        voice,
        isRecording,
        counter,
        isPaused,
        isLocked,
        noticeSeq,
      ];
}

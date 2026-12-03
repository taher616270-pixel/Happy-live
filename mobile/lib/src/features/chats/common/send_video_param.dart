import 'dart:io';
import 'package:general/src/core/index.dart';

class SendVideoParam extends Equatable {
  final File? video;
  final String? preSignedUrl;

  final void Function(int sent, int total)? onProgress;

  final CancelToken? cancelToken;

  const SendVideoParam({
    this.video,
    this.preSignedUrl,
    this.onProgress,
    this.cancelToken,
  });

  @override
  List<Object?> get props => [
        video,
        preSignedUrl,
      ];
}

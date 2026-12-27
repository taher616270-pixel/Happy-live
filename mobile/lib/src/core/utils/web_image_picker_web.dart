import 'dart:async';
import 'dart:js_interop';

import 'package:image_picker/image_picker.dart';
import 'package:web/web.dart' as web;

/// Picks one image with a real file input kept in the page.
///
/// The image_picker web plugin builds its input on the fly and clicks it
/// after the options sheet has closed; in this app that click lands outside
/// the tap that asked for it, the browser drops it, and the sheet closes
/// with nothing chosen and no preview. An input that already sits in the
/// document, clicked synchronously from the tap, opens the chooser every
/// time and stays attachable while it is open.
Future<XFile?> pickWebImage({required bool camera}) {
  final input = web.HTMLInputElement()
    ..type = 'file'
    ..accept = 'image/*'
    // Not display:none: iOS Safari drops a programmatic click on an input
    // that is not rendered, so the chooser never opens. Keep it rendered
    // but invisible and untappable instead.
    ..style.position = 'fixed'
    ..style.left = '0'
    ..style.top = '0'
    ..style.width = '1px'
    ..style.height = '1px'
    ..style.opacity = '0'
    ..style.pointerEvents = 'none';
  if (camera) input.setAttribute('capture', 'environment');
  web.document.body?.append(input);

  final done = Completer<XFile?>();
  late final JSFunction onFocus;
  void finish(XFile? file) {
    if (done.isCompleted) return;
    web.window.removeEventListener('focus', onFocus);
    input.remove();
    done.complete(file);
  }

  // Older Safari fires neither change nor cancel when the chooser is
  // dismissed, which left this future (and the picker's active guard)
  // pending forever: every later tap returned null and no chooser opened.
  // The window regaining focus is the dismissal signal there; wait a beat
  // so a real pick's change event lands first.
  onFocus = ((web.Event _) {
    Future<void>.delayed(const Duration(milliseconds: 400), () {
      final files = input.files;
      if (files == null || files.length == 0) finish(null);
    });
  }).toJS;
  web.window.addEventListener('focus', onFocus);

  input.addEventListener(
    'change',
    (web.Event _) {
      final files = input.files;
      if (files == null || files.length == 0) {
        finish(null);
        return;
      }
      final file = files.item(0)!;
      // The blob URL is the path the preview shows and the upload reads back.
      finish(XFile(
        web.URL.createObjectURL(file),
        name: file.name,
        mimeType: file.type.isEmpty ? null : file.type,
        length: file.size,
        lastModified: DateTime.fromMillisecondsSinceEpoch(file.lastModified),
      ));
    }.toJS,
  );
  input.addEventListener('cancel', ((web.Event _) => finish(null)).toJS);
  input.click();
  return done.future;
}

import 'dart:async';
import 'dart:js_interop';
import 'dart:js_interop_unsafe';

import 'package:image_picker/image_picker.dart';
import 'package:web/web.dart' as web;

/// Picks one image with a real file input kept in the page.
///
/// The image_picker web plugin builds its input on the fly and clicks it
/// after the options sheet has closed; in this app that click lands outside
/// the tap that asked for it, the browser drops it, and the sheet closes
/// with nothing chosen and no preview. An input that already sits in the
/// document, clicked synchronously from the tap, opens the chooser and
/// stays attachable while it is open.
///
/// A click can still be dropped (no chooser, no change, no cancel, no
/// focus change), which used to leave the future pending and every later
/// tap silently refused by the caller's active guard, so the cover image
/// looked dead. A repeat call while a pick is pending therefore re-clicks
/// the same input instead of being turned away: the user's second tap is
/// a fresh user activation and opens the chooser the first one missed.
web.HTMLInputElement? _pendingInput;
Completer<XFile?>? _pendingDone;

void _openChooser(web.HTMLInputElement input) {
  // Clearing the value lets picking the same file again fire change.
  input.value = '';
  // showPicker() is the explicit chooser API where the browser has it;
  // older Safari only has the programmatic click.
  try {
    if (input.hasProperty('showPicker'.toJS).toDart) {
      input.callMethod('showPicker'.toJS);
      return;
    }
  } catch (_) {
    // No user activation or an already-open chooser: fall through to the
    // click, which the browser may still honour.
  }
  input.click();
}

Future<XFile?> pickWebImage({required bool camera}) {
  final pending = _pendingDone;
  final pendingInput = _pendingInput;
  if (pending != null && !pending.isCompleted && pendingInput != null) {
    _openChooser(pendingInput);
    return pending.future;
  }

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
  _pendingInput = input;
  _pendingDone = done;
  late final JSFunction onFocus;
  void finish(XFile? file) {
    if (done.isCompleted) return;
    web.window.removeEventListener('focus', onFocus);
    input.remove();
    if (identical(_pendingDone, done)) {
      _pendingInput = null;
      _pendingDone = null;
    }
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
  _openChooser(input);
  return done.future;
}

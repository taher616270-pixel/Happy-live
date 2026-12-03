import 'package:flutter/widgets.dart';
import 'package:general/src/core/widgets/identity/identity_directory.dart';
import 'package:general/src/core/widgets/identity/identity_slots.dart';

/// Draws [builder] with the subject the directory has read for the user ([IdentitySubject.loaded]), rebuilding when the answer lands.
/// With [listens] false (a parent already listens and hands the loaded subject down) or no user / no source, [builder] gets [subject] as it is.
/// Every part of the identity that reads `subject.loaded` (the row, the tags, the strip) listens through this, so one placed alone still draws.
Widget identityLoaded({required IdentitySubject subject, required bool listens, required Widget Function(IdentitySubject subject) builder}) {
  final id = subject.userId;
  if (!listens || id == null || id.isEmpty || identityDataSources.visible().isEmpty) return builder(subject);
  return ValueListenableBuilder<Map<String, Map<String, Object?>>>(
    valueListenable: IdentityDirectory.instance.watch(id),
    builder: (context, loaded, _) => builder(loaded.isEmpty ? subject : subject.withLoaded(loaded)),
  );
}

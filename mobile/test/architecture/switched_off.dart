import 'dart:io';

/// The files of a feature that is off stay in `lib`: `tools/feature.sh remove` takes its module, its packages and its pictures out of the app, not its
/// folder. A guard that asks whether the app serves or carries what a feature uses must not ask it for those files.
///
/// Returns whether a path (`lib/src/...`) belongs to a feature that is off in its `feature.yaml`, or that hangs under one that is not here (`of:`, the
/// part tools/apply_features.py leaves off). The longest path owns a file, so a feature that is on, or a folder of the base, inside the folder of one that is off is on.
bool Function(String path) switchedOff({String root = 'lib/src', String catalog = 'tools/features.yaml'}) {
  final features = Directory('$root/features');
  if (!features.existsSync()) return (_) => false;
  String field(String yaml, String key) => RegExp('^$key:[ \\t]*([^#\\n]*)', multiLine: true).firstMatch(yaml)?.group(1)?.trim() ?? '';
  final yamls = [
    for (final f in features.listSync(recursive: true).whereType<File>())
      if (f.uri.pathSegments.last == 'feature.yaml') f.readAsStringSync().replaceAll('\r\n', '\n'),
  ];
  final ids = {for (final y in yamls) field(y, 'id')};
  List<String> paths(String list) => list.replaceAll(RegExp(r'[\[\]]'), '').split(',').map((p) => p.trim()).where((p) => p.isNotEmpty).toList();
  final base = File(catalog);
  final src = root.replaceAll(r'\', '/');
  final off = {
    if (base.existsSync())
      for (final p in paths(field(base.readAsStringSync().replaceAll('\r\n', '\n'), 'base'))) '$src/$p': false,
  };
  for (final y in yamls) {
    final of = field(y, 'of');
    final isOff = RegExp(r'^enabled:\s*false\s*$', multiLine: true).hasMatch(y) || (of.isNotEmpty && !ids.contains(of));
    for (final p in paths(field(y, 'paths'))) {
      off['$src/$p'] = isOff;
    }
  }
  return (path) {
    final file = path.replaceAll(r'\', '/');
    var owner = '';
    for (final p in off.keys) {
      if ((file == p || file.startsWith('$p/')) && p.length > owner.length) owner = p;
    }
    return off[owner] ?? false;
  };
}

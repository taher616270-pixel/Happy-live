import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

import '../support/feature_catalog.dart';

// A file of a feature may import an outside package only when the package is declared where the build keeps it: in the feature's deps.yaml, in the
// component.yaml of a component the feature declares in its feature.yaml (or a component that one requires), or in the base pubspec (the lines outside
// the generated blocks). `component_declared_test` catches the opposite (a declared component nobody uses). Inside the repository an undeclared package
// still builds, because the full pubspec holds all of them; the copy that keeps only what is declared leaves it out and the build breaks.
final _importRe = RegExp(r'''^\s*(?:import|export)\s+['"]package:([a-z0-9_]+)/''', multiLine: true);
final _blockHead = RegExp(r'^(pubspec_dependencies|pubspec_overrides|pubspec_dev_dependencies):\s*\|\s*$');
final _generated = RegExp(r'^\s*# (>>>|<<<) ');

// The package names at the top level of a block of lines (a nested `sdk:`, `git:`, `url:` sits deeper).
Set<String> _names(List<String> lines) {
  final body = lines.where((l) => l.trim().isNotEmpty && !l.trim().startsWith('#')).toList();
  if (body.isEmpty) return {};
  int indent(String l) => l.length - l.trimLeft().length;
  final top = body.map(indent).reduce((a, b) => a < b ? a : b);
  return {
    for (final l in body)
      if (indent(l) == top && RegExp(r'^\s*([a-z0-9_]+):').hasMatch(l)) RegExp(r'^\s*([a-z0-9_]+):').firstMatch(l)!.group(1)!,
  };
}

// A yaml file with `key: |` blocks: the package names of the three dependency blocks.
Set<String> _blockPackages(File f) {
  final out = <String>{};
  final lines = f.readAsLinesSync();
  for (var i = 0; i < lines.length; i++) {
    if (!_blockHead.hasMatch(lines[i])) continue;
    final block = <String>[];
    for (var j = i + 1; j < lines.length && (lines[j].trim().isEmpty || lines[j].startsWith(' ')); j++) {
      block.add(lines[j]);
    }
    out.addAll(_names(block));
  }
  return out;
}

// The base pubspec: the `dependencies:` and `dependency_overrides:` lines outside the blocks the tool generates.
Set<String> _basePackages() {
  final out = <String>{};
  var section = '';
  var generated = false;
  final block = <String>[];
  void flush() {
    if (section == 'dependencies' || section == 'dependency_overrides') out.addAll(_names(block));
    block.clear();
  }

  for (final l in File('pubspec.yaml').readAsLinesSync()) {
    if (_generated.hasMatch(l)) {
      generated = l.contains('>>>');
      continue;
    }
    if (RegExp(r'^[a-z_]+:').hasMatch(l)) {
      flush();
      section = l.split(':').first;
      continue;
    }
    if (!generated) block.add(l);
  }
  flush();
  return out;
}

// Packages a file may import without declaring: the Flutter SDK carries `collection` and `meta`. The others arrive through a declared package, so
// the file is fine while that package is kept for the feature and breaks when it is not.
const _sdkCarried = {'collection', 'meta'};
const _arrivesThrough = {
  'sqlite3': ['drift', 'sqlite3_flutter_libs'],
  'syncfusion_flutter_core': ['syncfusion_flutter_datagrid'],
  'utd_media_client': ['utd_audio_room_kit', 'utd_live_room_kit'],
};

String _dir(String path) => path.replaceAll(r'\', '/');

void main() {
  test('a feature imports only packages it declares, its components declare, or the base keeps', () {
    final base = _basePackages();
    final decls = featureDecls();
    final byId = {for (final d in decls) d.id: d};

    final componentPackages = <String, Set<String>>{};
    final componentRequires = <String, List<String>>{};
    // A copy with no feature has no `components` folder: no component declares anything, and no feature asks for one.
    final componentsDir = Directory('lib/src/components');
    for (final c in (componentsDir.existsSync() ? componentsDir.listSync() : <FileSystemEntity>[]).whereType<Directory>()) {
      final name = _dir(c.path).split('/').last;
      final yaml = File('${c.path}/component.yaml');
      if (!yaml.existsSync()) continue;
      componentPackages[name] = _blockPackages(yaml);
      final m = RegExp(r'^requires:\s*(\[.*\])\s*$', multiLine: true).firstMatch(yaml.readAsStringSync());
      componentRequires[name] = m == null
          ? []
          : m.group(1)!.replaceAll(RegExp(r'[\[\]]'), '').split(',').map((e) => e.trim()).where((e) => e.isNotEmpty).toList();
    }
    Set<String> componentClosure(Iterable<String> names) {
      final seen = <String>{};
      final todo = [...names];
      while (todo.isNotEmpty) {
        final n = todo.removeLast();
        if (seen.add(n)) todo.addAll(componentRequires[n] ?? const []);
      }
      return seen;
    }

    // What one feature allows: its own deps.yaml and declared components, and those of the feature it is an addon of.
    final featureDir = <String, String>{};
    for (final e in Directory('lib/src/features').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_'))) {
      final path = _dir(e.path);
      if (!path.endsWith('/feature.yaml')) continue;
      final id = RegExp(r'^id:\s*(\w+)\s*$', multiLine: true).firstMatch(e.readAsStringSync())?.group(1);
      if (id != null) featureDir[id] = path.substring(0, path.length - '/feature.yaml'.length);
    }
    Set<String> allowedFor(String id) {
      final out = <String>{};
      String? cur = id;
      final seen = <String>{};
      while (cur != null && seen.add(cur)) {
        final d = byId[cur];
        if (d == null) break;
        final dir = featureDir[cur];
        if (dir != null && File('$dir/deps.yaml').existsSync()) out.addAll(_blockPackages(File('$dir/deps.yaml')));
        for (final c in componentClosure(d.components)) {
          out.addAll(componentPackages[c] ?? const {});
        }
        cur = d.of;
      }
      return out;
    }

    // The feature that owns a file: the longest of its paths that holds the file.
    String? ownerOf(String rel) {
      String? best;
      var len = -1;
      for (final d in decls) {
        for (final p in d.paths) {
          final path = 'lib/src/$p';
          if ((rel == path || rel.startsWith('$path/')) && path.length > len) {
            best = d.id;
            len = path.length;
          }
        }
      }
      return best;
    }

    final allowed = <String, Set<String>>{};
    final hits = <String, Set<String>>{};
    for (final f in Directory('lib/src/features').listSync(recursive: true).whereType<File>().where((f) => !f.uri.pathSegments.last.startsWith('zz_')).where((f) => f.path.endsWith('.dart'))) {
      final rel = _dir(f.path);
      final owner = ownerOf(rel);
      if (owner == null) continue;
      final ok = allowed.putIfAbsent(owner, () => allowedFor(owner));
      for (final m in _importRe.allMatches(f.readAsStringSync())) {
        final pkg = m.group(1)!;
        if (pkg == 'general' || pkg == 'flutter' || _sdkCarried.contains(pkg) || base.contains(pkg) || ok.contains(pkg)) continue;
        if ((_arrivesThrough[pkg] ?? const []).any(ok.contains)) continue;
        hits.putIfAbsent('$owner: $pkg', () => {}).add(rel);
      }
    }
    expect(
      ArchScope.fromEnvironment().mine([for (final e in hits.entries) '${e.key}  <-  ${(e.value.toList()..sort()).join(', ')}'], subject: (s) => 'feature:${s.split(':').first}'),
      isEmpty,
      reason: 'declare the package in the feature deps.yaml, or declare the component that carries it in the feature.yaml',
    );
  });
}

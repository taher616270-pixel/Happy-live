import 'dart:io';

/// What a feature declares in lib/src/features/<folder>/feature.yaml. Nothing
/// lists the features: they are found by scanning, so a base-only copy finds none.
class FeatureDecl {
  FeatureDecl(this.id, this.enabled, this.paths, this.components, this.of);

  final String id;
  final bool enabled;
  final List<String> paths;
  final List<String> components;
  final String? of;

  /// `guard: <name> ~ <regex>`: the words that name this feature.
  final Map<String, String> guards = {};

  /// `guard_ok: <fragment>`: text that looks like the feature's name and is not.
  final List<String> guardOk = [];

  /// `guard_skip: <file suffix>, ...`: files where the guards do not apply.
  final List<String> guardSkip = [];
}

List<String> _flow(String s) => s
    .replaceAll(RegExp(r'^\s*\[|\]\s*$'), '')
    .split(',')
    .map((e) => e.trim())
    .where((e) => e.isNotEmpty)
    .toList();

List<FeatureDecl> featureDecls() {
  final root = Directory('lib/src/features');
  final out = <FeatureDecl>[];
  if (!root.existsSync()) return out;
  for (final e in root.listSync(recursive: true)) {
    if (e is! File || !e.path.replaceAll(r'\', '/').endsWith('/feature.yaml')) continue;
    String? id, of;
    var enabled = true;
    var paths = <String>[], components = <String>[];
    final guards = <String, String>{};
    final ok = <String>[], skip = <String>[];
    for (final line in e.readAsLinesSync()) {
      Match? m;
      if ((m = RegExp(r'^id:\s*(\w+)\s*$').firstMatch(line)) != null) {
        id = m!.group(1);
      } else if ((m = RegExp(r'^of:\s*(\w+)\s*$').firstMatch(line)) != null) {
        of = m!.group(1);
      } else if ((m = RegExp(r'^enabled:\s*(true|false)\s*$').firstMatch(line)) != null) {
        enabled = m!.group(1) == 'true';
      } else if ((m = RegExp(r'^paths:\s*(\[.*\])\s*$').firstMatch(line)) != null) {
        paths = _flow(m!.group(1)!);
      } else if ((m = RegExp(r'^components:\s*(\[.*\])\s*$').firstMatch(line)) != null) {
        components = _flow(m!.group(1)!);
      } else if ((m = RegExp(r'^guard:\s*(.+?) ~ (.*)$').firstMatch(line)) != null) {
        guards[m!.group(1)!] = m.group(2)!;
      } else if (line.startsWith('guard_ok: ')) {
        ok.add(line.substring('guard_ok: '.length));
      } else if (line.startsWith('guard_skip: ')) {
        skip.addAll(_flow(line.substring('guard_skip: '.length)));
      }
    }
    if (id == null) continue;
    out.add(FeatureDecl(id, enabled, paths, components, of)
      ..guards.addAll(guards)
      ..guardOk.addAll(ok)
      ..guardSkip.addAll(skip));
  }
  out.sort((a, b) => a.id.compareTo(b.id));
  return out;
}

/// The base lines of tools/features.yaml plus one `  <id>: {enabled, paths, components[, of]}` line
/// per feature found, the shape the tests of the tool's tables parse.
List<String> featureCatalogLines() {
  final lines = File('tools/features.yaml').readAsLinesSync();
  for (final f in featureDecls()) {
    lines.add('  ${f.id}: {enabled: ${f.enabled}, paths: [${f.paths.join(', ')}], '
        'components: [${f.components.join(', ')}]${f.of == null ? '' : ', of: ${f.of}'}}');
  }
  return lines;
}

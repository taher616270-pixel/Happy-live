// The scan behind the retired-provider-name guards (test/architecture and test/integration).

import 'dart:io';

const _roots = ['lib', 'test', 'android', 'ios'];
const _files = ['pubspec.yaml'];
const _skipDirs = {'build', '.gradle', 'Pods', '.dart_tool', '.idea', '.symlinks'};
const _binary = {
  'png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'svga', 'mp3', 'mp4', 'ttf', 'otf', 'jar', 'aar', 'so', 'zip', 'gz',
  'pag', 'webm', 'ogg', 'wav', 'pdf', 'keystore', 'jks', 'bin', 'a', 'framework',
};

final RegExp retiredName = RegExp('ze' 'go|zi' 'go', caseSensitive: false);

/// Whether the file belongs to a feature (its code, its tests) or to the whole-set tests, as opposed to the base.
/// A buyer's copy has only the features they installed, so the base guard cannot judge these files.
bool featureOwned(String path) =>
    path.startsWith('lib/src/features/') || path.startsWith('test/features/') || path.startsWith('test/integration/');

/// The places under the app root that [retiredName] appears in, as `path:line` entries (relative, forward slashes).
List<String> findHits(Directory root) {
  final hits = <String>[];
  final rootPath = root.absolute.path.replaceAll('\\', '/');

  void scan(File f) {
    final rel = f.absolute.path.replaceAll('\\', '/').substring(rootPath.length + 1);
    final ext = rel.contains('.') ? rel.split('.').last.toLowerCase() : '';
    if (_binary.contains(ext)) return;
    final String text;
    try {
      text = f.readAsStringSync();
    } catch (_) {
      return; // not text
    }
    final lines = text.split('\n');
    for (var i = 0; i < lines.length; i++) {
      if (retiredName.hasMatch(lines[i])) hits.add('$rel:${i + 1}');
    }
    if (retiredName.hasMatch(rel)) hits.add('$rel:(file name)');
  }

  for (final r in _roots) {
    final dir = Directory('${root.path}/$r');
    if (!dir.existsSync()) continue;
    for (final e in dir.listSync(recursive: true, followLinks: false)) {
      if (e is! File) continue;
      final rel = e.absolute.path.replaceAll('\\', '/').substring(rootPath.length + 1);
      if (rel.split('/').any(_skipDirs.contains)) continue;
      scan(e);
    }
  }
  for (final f in _files) {
    final file = File('${root.path}/$f');
    if (file.existsSync()) scan(file);
  }
  return hits;
}

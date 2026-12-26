import 'dart:io';

/// Whose finding is it? The acceptance run of a feature X installs other features next to it (its dependencies, the extras of the app job) and runs the
/// architecture guards on the whole tree. A finding that sits in the file of another feature is that feature's card, not X's: it must not sign X.
///
/// `CI_SELF_APP_ID` (exported by ci-app.sh from `app_feature_id` of repo.json) names the feature under test.
///  - a list of folders is allowed: `chats,messages` (comma, no spaces needed; spaces around a name and empty items are ignored, so `chats,` and `chats, messages` read as `chats` and `chats,messages`).
///    A feature whose files sit in more than one folder of lib/src/features is judged as the union of them; every name must be a folder of the tree.
///  - empty or not set: the scope is everything (the base run and a developer's machine): every finding counts, nothing changes.
///  - set: a finding counts only when it sits in `lib/src/features/<self>/`, in a component that feature carries, or in the base (any path that is not
///    under another feature or component). The rest is printed as `DEPENDENCY FINDING (not <self>): <feature>: <message>` and does not fail the test.
///
/// Only the guards that name an offender by the path or the name of a feature use it. The guards that protect the base itself do not.
class ArchScope {
  ArchScope(String? selfId, {Set<String>? ownedComponents})
      : folders = _parse(selfId),
        _ownedComponents = ownedComponents;

  static List<String> _parse(String? raw) => [
        for (final n in {...(raw ?? '').split(',').map((n) => n.trim()).where((n) => n.isNotEmpty)}) n,
      ];

  factory ArchScope.fromEnvironment() => ArchScope(Platform.environment['CI_SELF_APP_ID']);

  /// Where the lines of a dependency finding go (a test replaces it to read them).
  static void Function(String line) log = (line) => print(line); // ignore: avoid_print

  /// The folders of lib/src/features of the feature under test (one in most cases); empty when the scope is everything.
  final List<String> folders;

  /// The feature under test as one text (`a` or `a,b`); empty when the scope is everything.
  String get self => folders.join(',');
  final Set<String>? _ownedComponents;

  bool get isAll => self.isEmpty;

  /// Red when an id is given and the tree has no folder for it: a wrong id would treat the real feature's files as another feature's and never judge them.
  String? orphanProblem({bool Function(String id)? exists}) {
    final bool Function(String id) has = exists ?? (String id) => Directory('lib/src/features/$id').existsSync();
    for (final id in folders) {
      if (has(id)) continue;
      return 'CI_SELF_APP_ID=$id but there is no lib/src/features/$id/ in this tree: the id is wrong, and the files of the feature would count as files of another feature';
    }
    return null;
  }

  /// The folders of `lib/src/features` that belong to the base (the base_names guard lists the same ones as its roots).
  static const baseFeatureDirs = {'layout', 'ui_theme', 'user_search', 'auth', 'setting'};

  static final _patterns = [
    RegExp(r'(?<![\w])features/(\w+)'),
    RegExp(r'(?<![\w])feature:(\w+)'),
    RegExp(r'(?<![\w])components/(\w+)'),
    RegExp(r'(?<![\w])component:(\w+)'),
  ];

  Set<String> get _components {
    final given = _ownedComponents;
    if (given != null) return given;
    final out = <String>{};
    for (final id in folders) {
      final f = File('lib/src/features/$id/feature.yaml');
      if (!f.existsSync()) continue;
      final m = RegExp(r'^components:\s*\[(.*)\]', multiLine: true).firstMatch(f.readAsStringSync());
      out.addAll((m?.group(1) ?? '').split(',').map((c) => c.trim()).where((c) => c.isNotEmpty));
    }
    return out;
  }

  /// The feature (or `component:<name>`) a finding belongs to, from the first path or group name in it; null when it is the base's.
  String? ownerOf(String finding) {
    final text = finding.replaceAll(r'\', '/');
    Match? first;
    var isComponent = false;
    for (var i = 0; i < _patterns.length; i++) {
      final m = _patterns[i].firstMatch(text);
      if (m != null && (first == null || m.start < first.start)) {
        first = m;
        isComponent = i >= 2;
      }
    }
    if (first == null) return null;
    final name = first.group(1)!;
    if (isComponent) return 'component:$name';
    return baseFeatureDirs.contains(name) ? null : name;
  }

  /// True when [subject] (a path, a zone, a group name or a whole finding) counts for the feature under test.
  bool inScope(String subject) {
    if (isAll) return true;
    final owner = ownerOf(subject);
    if (owner == null || folders.contains(owner)) return true;
    if (owner.startsWith('component:')) {
      final c = owner.substring('component:'.length);
      return folders.contains(c) || _components.contains(c);
    }
    return false;
  }

  /// The rows of a record kept in the BASE repository that allow more than the tree has now. In the base run they all count: the row is lowered in the
  /// same commit. A feature cannot edit that file from its own repository, so cleaning itself must not turn its run red: the row is printed, and the base
  /// lowers it after the merge. A count that GREW is not given here: it fails everywhere ([mine]). A row of the base itself counts everywhere.
  List<String> paidOff(Iterable<String> rows) {
    final out = <String>[];
    for (final row in mine(rows)) {
      if (isAll || ownerOf(row) == null) {
        out.add(row);
      } else {
        log('RECORD TO LOWER IN THE BASE (not a failure here): ${row.trim().replaceAll(RegExp(r'\s*\n\s*'), ' | ')}');
      }
    }
    return out;
  }

  /// The findings that count; the others are printed as dependency findings. [subject] says what to read the owner from (default: the finding itself).
  List<String> mine(Iterable<String> findings, {String Function(String finding)? subject}) {
    final out = <String>[];
    for (final f in findings) {
      if (inScope(subject == null ? f : subject(f))) {
        out.add(f);
      } else {
        log('DEPENDENCY FINDING (not $self): ${ownerOf(subject == null ? f : subject(f))}: ${f.trim().replaceAll(RegExp(r'\s*\n\s*'), ' | ')}');
      }
    }
    return out;
  }
}

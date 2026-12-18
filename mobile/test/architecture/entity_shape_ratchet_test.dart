import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'arch_scope.dart';

/// The picture of a room, a host agency, a charge agency or a family is a rounded square; only a person's is a circle (`AvatarShape`,
/// `EntityImage` in core/widgets/user_image.dart). In the features that show those things, every `UserImage(` must say its shape
/// (`shape: AvatarShape.person` or `.entity`; a `BoxShape` in its arguments does not count), and a new `CircleAvatar(` / `ClipOval(` is not drawn. What is still unsaid or circular
/// is in the baseline with its count. KNOWN LIMIT: the guard cannot know whether a picture IS an entity, only that the screen said what it is.
/// What is still unsaid or circular
/// is in the baseline with its count: a file may only draw fewer, and a file not in it draws none. Lower it with
/// `UPDATE_ENTITY_SHAPE_BASELINE=1 flutter test <this file>` (it only goes down).
const _baselinePath = 'test/architecture/entity_shape_baseline.json';
const _folders = [
  'lib/src/features/room/',
  'lib/src/features/live/',
  'lib/src/features/agency/',
  'lib/src/features/payment_gateways/',
  'lib/src/features/family/',
];
final _circle = RegExp(r'\b(CircleAvatar|ClipOval)(?:\.new)?\s*\(');
final _userImage = RegExp(r'\bUserImage(?:\.new)?\s*\(');

/// The text of the call that opens at [open] (the `(` after the name), up to its matching `)`.
String _call(String code, int open) {
  var depth = 0;
  for (var i = open; i < code.length; i++) {
    final c = code[i];
    if (c == '(') depth++;
    if (c == ')' && --depth == 0) return code.substring(open, i + 1);
  }
  return code.substring(open);
}

Map<String, int> _count() {
  final out = <String, int>{};
  for (final file in Directory('lib').listSync(recursive: true).whereType<File>()) {
    final path = file.path.replaceAll('\\', '/');
    if (!path.endsWith('.dart') || !_folders.any(path.contains)) continue;
    final code = file.readAsLinesSync().where((l) => !l.trimLeft().startsWith('//')).join('\n');
    var n = _circle.allMatches(code).length;
    for (final m in _userImage.allMatches(code)) {
      final args = _call(code, m.end - 1);
      if (!args.contains('AvatarShape')) n++;
    }
    if (n > 0) out[path] = n;
  }
  return out;
}

void main() {
  test('a picture of a thing is not a circle, and a UserImage in these features says its shape (only the baseline, and only fewer)', tags: 'monorepo-only', () {
    final now = _count();
    final file = File(_baselinePath);
    final base = file.existsSync()
        ? (jsonDecode(file.readAsStringSync()) as Map<String, dynamic>).map((k, v) => MapEntry(k, v as int))
        : <String, int>{};

    if (Platform.environment['UPDATE_ENTITY_SHAPE_BASELINE'] == '1') {
      final next = <String, int>{
        for (final e in now.entries)
          if (base.isEmpty || base[e.key] != null) e.key: base.isEmpty ? e.value : (e.value < base[e.key]! ? e.value : base[e.key]!),
      };
      file.writeAsStringSync('${const JsonEncoder.withIndent('  ').convert(Map.fromEntries(next.entries.toList()..sort((a, b) => a.key.compareTo(b.key))))}\n');
      return;
    }

    final grew = [
      for (final e in now.entries)
        if (e.value > (base[e.key] ?? 0)) '${e.key}: ${e.value} (baseline ${base[e.key] ?? 0})',
    ];
    expect(ArchScope.fromEnvironment().mine(grew), isEmpty, reason: 'a room / agency / family picture: EntityImage (rounded square); a person: UserImage(shape: AvatarShape.person)');
  });
}
